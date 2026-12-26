<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once XOOPS_ROOT_PATH . '/class/language/LanguageFlags.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageCatalogs.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageFolder.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageReplacements.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageStatus.php';

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\I18n\Security\PathGuard;
use Xmf\I18n\Xoops\Catalog\OverrideRepository;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;
use Xmf\I18n\Xoops\Registry\LocaleRow;

/**
 * Application boundary for the System Languages control panel.
 *
 * The controller owns HTTP/CSRF concerns; this class owns validation and
 * coordinated registry/config mutations. It deliberately exposes plain
 * arrays so the Smarty template never receives database objects.
 */
final class SystemLanguageAdminService
{
    public function __construct(
        private readonly XoopsMySQLDatabase $db,
        private readonly LocaleRegistry $registry,
        private readonly OverrideRepository $overrides,
        private readonly LanguageManager $packs,
        private readonly string $rootPath,
        private readonly string $varPath,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function locales(): array
    {
        $installed = array_flip($this->installedFolders());
        $flags = LanguageFlags::available($this->rootPath);

        return array_map(
            static function (LocaleRow $row) use ($installed, $flags): array {
                $flag = LanguageFlags::resolve($row->tag, $row->legacyFolder, $row->flagImage, $flags);
                $automatic = LanguageFlags::resolve($row->tag, $row->legacyFolder, '', $flags);
                return [
                    'tag'           => $row->tag,
                    'folder'        => $row->legacyFolder,
                    'native_name'   => $row->nativeName,
                    'english_name'  => $row->englishName,
                    'direction'     => $row->direction,
                    'fallback_tag'  => $row->fallbackTag,
                    'is_enabled'    => $row->isEnabled,
                    'is_default'    => $row->isDefault,
                    'weight'        => $row->weight,
                    'flag_image'    => $row->flagImage !== '' ? $row->flagImage : $flag,
                    'flag_stored'   => $row->flagImage,
                    'flag_auto_url' => $automatic !== '' ? XOOPS_URL . '/images/flags/' . rawurlencode($automatic) : '',
                    'flag_url'      => $flag !== '' ? XOOPS_URL . '/images/flags/' . rawurlencode($flag) : '',
                    'pack_version'  => $row->packVersion,
                    'coverage'      => $row->coverage,
                    'is_installed'  => isset($installed[$row->legacyFolder]),
                ];
            },
            $this->registry->all(),
        );
    }

    /** @return array<string,mixed>|null */
    public function locale(string $tag): ?array
    {
        $row = $this->registry->byTag($tag);
        if (null === $row) {
            return null;
        }

        return [
            'id'           => $row->localeId,
            'tag'          => $row->tag,
            'folder'       => $row->legacyFolder,
            'native_name'  => $row->nativeName,
            'english_name' => $row->englishName,
            'direction'    => $row->direction,
            'fallback_tag' => $row->fallbackTag,
            'is_enabled'   => $row->isEnabled,
            'is_default'   => $row->isDefault,
            'weight'       => $row->weight,
            'flag_image'   => $row->flagImage,
        ];
    }

    /** Disk presence, not an installation receipt, determines the installed table. No writes on GET. */
    public function installedLocales(string $configuredFolder): array
    {
        $registered = array_column($this->locales(), null, 'folder');
        $packs = $this->installedPacks();
        $tagCounts = array_count_values(array_column($packs, 'tag'));
        $flags = LanguageFlags::available($this->rootPath);
        $rows = [];
        foreach ($packs as $pack) {
            $row = $registered[$pack['folder']] ?? ($pack + [
                'is_enabled' => $pack['folder'] === $configuredFolder,
                'is_default' => $pack['folder'] === $configuredFolder,
                'is_installed' => true, 'weight' => 100,
            ]);
            $row['is_default'] = $row['is_default'] || $pack['folder'] === $configuredFolder;
            $row['is_registered'] = isset($registered[$pack['folder']]);
            if (!$row['is_registered']) {
                $flag = LanguageFlags::resolve($pack['tag'], $pack['folder'], '', $flags);
                $row['flag_image'] = $flag;
                $row['flag_url'] = $flag !== '' ? XOOPS_URL . '/images/flags/' . rawurlencode($flag) : '';
                $row['flag_stored'] = '';
                $row['flag_auto_url'] = $row['flag_url'];
            }
            $row['is_protected'] = $row['is_default'] || $pack['folder'] === 'english';
            $owner = $this->registry->byTag($pack['tag']);
            $row['has_conflict'] = $tagCounts[$pack['tag']] > 1
                || ($owner !== null && $owner->legacyFolder !== $pack['folder']);
            $rows[] = $row;
        }
        return $rows;
    }

    /** Keep all official languages in the module selector, but only missing Core languages here. */
    public function availableCoreLanguages(array $directory): array
    {
        $folders = $tags = [];
        foreach ($this->installedPacks() as $pack) {
            $folders[$pack['folder']] = true;
            $tag = LocaleTag::normalize($pack['tag']);
            if ($tag !== null) {
                $tags[$tag] = true;
            }
        }
        // Repository aliases (e.g. brazilian/portuguesebr) may identify the same locale.
        foreach ($directory as $entry) {
            $tag = LocaleTag::normalize((string) ($entry['code'] ?? ''));
            if (isset($folders[$entry['language']]) && $tag !== null) {
                $tags[$tag] = true;
            }
        }
        $hasBrazilian = in_array('brazilian', array_column($directory, 'language'), true);
        return array_values(array_filter($directory, static fn (array $entry): bool =>
            !isset($folders[$entry['language']])
            && !isset($tags[LocaleTag::normalize((string) ($entry['code'] ?? ''))])
            && !($hasBrazilian && $entry['language'] === 'portuguesebr')
        ));
    }

    /** Register language folders already present on disk without executing their PHP files. */
    public function syncInstalled(string $configuredFolder): int
    {
        $knownFolders = [];
        $knownTags = [];
        $weight = 0;
        foreach ($this->registry->all() as $row) {
            $knownFolders[$row->legacyFolder] = true;
            $knownTags[$row->tag] = true;
            $weight = max($weight, $row->weight);
        }

        $added = 0;
        $packs = $this->installedPacks();
        foreach (InstalledLanguagePackDiscovery::rowsWithBetterNames($this->registry->all(), $packs) as $row) {
            if (!$this->registry->upsert($row)) {
                throw new RuntimeException('Could not name a registered language.');
            }
        }
        foreach ($packs as $pack) {
            if (isset($knownFolders[$pack['folder']]) || isset($knownTags[$pack['tag']])) {
                continue;
            }
            $weight += 10;
            $row = new LocaleRow(
                0,
                $pack['tag'],
                $pack['folder'],
                $pack['native_name'],
                $pack['english_name'],
                $pack['direction'],
                'UTF-8',
                $pack['fallback_tag'],
                true,
                strtolower($configuredFolder) === $pack['folder'],
                $weight,
                '',
                $pack['pack_version'],
                $pack['coverage'],
            );
            if (!$this->registry->upsert($row)) {
                throw new RuntimeException('Could not register an installed language folder.');
            }
            $knownFolders[$pack['folder']] = true;
            $knownTags[$pack['tag']] = true;
            ++$added;
        }

        $configured = $this->registry->byFolder(strtolower($configuredFolder));
        if (null !== $configured && (null === $this->registry->defaultRow()
            || !$this->registry->defaultRow()?->isEnabled)) {
            if (!$this->registry->setDefault($configured->tag)) {
                throw new RuntimeException('Could not establish the registry default locale.');
            }
        }

        return $added;
    }

    /** @param array<string,mixed> $input */
    public function saveLocale(array $input): void
    {
        $tag = $this->validatedTag((string) ($input['tag'] ?? ''));
        $folder = strtolower(trim((string) ($input['folder'] ?? '')));
        if (mb_strlen($folder, 'UTF-8') > 50 || !PathGuard::isSafeComponent($folder)) {
            throw new InvalidArgumentException('Invalid legacy language folder.');
        }

        $nativeName = $this->validatedText((string) ($input['native_name'] ?? ''), 100, 'native name');
        $englishName = $this->validatedText((string) ($input['english_name'] ?? ''), 100, 'English name');
        $direction = strtolower(trim((string) ($input['direction'] ?? 'ltr')));
        if (!in_array($direction, [Direction::LTR, Direction::RTL], true)) {
            throw new InvalidArgumentException('Invalid text direction.');
        }
        $fallback = trim((string) ($input['fallback_tag'] ?? ''));
        if ('' !== $fallback) {
            $fallback = $this->validatedTag($fallback);
            if ($fallback === $tag) {
                throw new InvalidArgumentException('A locale cannot fall back to itself.');
            }
            if (null === $this->registry->byTag($fallback)) {
                throw new InvalidArgumentException('Fallback locale is not registered.');
            }
        }

        $existing = $this->registry->byTag($tag);
        $flag = (string) ($input['flag_image'] ?? $existing?->flagImage ?? '');
        if (isset($input['flag_image'])) {
            $flag = $this->validatedFlag($flag);
        }
        $requestedEnabled = (bool) ($input['is_enabled'] ?? false);
        if (!$requestedEnabled && !($existing?->isDefault ?? false)
            && (null === $existing || $existing->isEnabled)
            && 1 >= count($this->registry->enabled())) {
            throw new InvalidArgumentException('At least one locale must remain enabled.');
        }
        $row = new LocaleRow(
            $existing?->localeId ?? 0,
            $tag,
            $folder,
            $nativeName,
            $englishName,
            $direction,
            'UTF-8',
            $fallback,
            ($existing?->isDefault ?? false) || $requestedEnabled,
            $existing?->isDefault ?? false,
            max(0, min(65535, (int) ($input['weight'] ?? 0))),
            $flag,
            $existing?->packVersion ?? '',
            $existing?->coverage ?? 0,
        );
        if (!$this->registry->upsert($row)) {
            throw new RuntimeException('Could not save the locale registry row.');
        }
    }

    /** Change only the flag association; never rename files or alter language preferences. */
    public function saveFlag(string $tag, string $flag, string $folder = ''): void
    {
        $flag = $this->validatedFlag($flag);
        $tag = $this->validatedTag($tag);
        $row = $this->registry->byTag($tag);
        if ($row !== null && $folder !== '' && $row->legacyFolder !== $folder) {
            throw new InvalidArgumentException('This locale is registered to a different language folder.');
        }
        if ($row === null) {
            $packs = $this->installedPacks();
            $pack = array_column($packs, null, 'folder')[$folder] ?? null;
            if ($pack === null || $pack['tag'] !== $tag || array_count_values(array_column($packs, 'tag'))[$tag] !== 1) {
                throw new InvalidArgumentException('Select an installed language with a unique locale before assigning a flag.');
            }
            // Explicit Save may register a disk-only language, but must not enable it.
            $row = LocaleRow::fromArray(['legacy_folder' => $folder, 'weight' => 100,
                'is_enabled' => false, 'is_default' => false] + $pack);
        }
        if (!$this->registry->upsert(LocaleRow::fromArray(['flag_image' => $flag] + $row->toArray()))) {
            throw new RuntimeException('Could not save the language flag.');
        }
    }

    private function validatedFlag(string $flag): string
    {
        if ($flag !== '' && !isset(LanguageFlags::available($this->rootPath)[$flag])) {
            throw new InvalidArgumentException('Select an available local PNG flag.');
        }
        return $flag;
    }

    public function setDefault(string $tag): void
    {
        $tag = $this->validatedTag($tag);
        $row = $this->registry->byTag($tag);
        if (null === $row || !$row->isEnabled) {
            throw new InvalidArgumentException('The default locale must be registered and enabled.');
        }

        // The legacy XOOPS config table is MyISAM, while i18n_locales is
        // InnoDB. A SQL transaction cannot make those two writes atomic, so
        // validate both sides first and compensate the MyISAM write if the
        // registry update fails.
        $previousFolder = $this->configuredLanguage();
        $this->updateConfiguredLanguage($row->legacyFolder);
        if (!$this->registry->setDefault($row->tag)) {
            if (!$this->updateConfiguredLanguage($previousFolder, false)) {
                error_log('Languages admin could not compensate the XOOPS default language after a registry failure.');
            }
            throw new RuntimeException('Could not update the locale default.');
        }
    }

    public function setEnabled(string $tag, bool $enabled, string $folder = ''): void
    {
        $tag = $this->validatedTag($tag);
        $row = $this->registry->byTag($tag);
        if ($folder !== '' && $row !== null && $row->legacyFolder !== $folder) {
            throw new InvalidArgumentException('This locale is registered to a different language folder.');
        }
        if (null === $row && $enabled) {
            foreach ($this->installedPacks() as $pack) {
                if ($pack['tag'] === $tag && ($folder === '' || $pack['folder'] === $folder)) {
                    // Downloaded packs can precede registry setup. Register their installed
                    // English fallback first, without enabling every other language on disk.
                    if ($tag !== 'en_US' && $pack['fallback_tag'] === 'en_US' && $this->registry->byTag('en_US') === null) {
                        $this->setEnabled('en_US', true, 'english');
                    }
                    $this->saveLocale($pack + ['is_enabled' => true, 'weight' => 100]);
                    return;
                }
            }
        }
        if (null === $row) {
            throw new InvalidArgumentException('Unknown locale.');
        }
        if (!$enabled && $row->isDefault) {
            throw new InvalidArgumentException('The default locale cannot be disabled.');
        }
        if (!$enabled && 1 >= count($this->registry->enabled())) {
            throw new InvalidArgumentException('At least one locale must remain enabled.');
        }
        if (!$this->registry->setEnabled($tag, $enabled)) {
            throw new RuntimeException('Could not change the locale status.');
        }
    }

    public function move(string $tag, int $direction): void
    {
        $tag = $this->validatedTag($tag);
        $rows = $this->registry->all();
        $index = null;
        foreach ($rows as $position => $row) {
            if ($row->tag === $tag) {
                $index = $position;
                break;
            }
        }
        if (null === $index) {
            throw new InvalidArgumentException('Unknown locale.');
        }
        $target = $index + ($direction < 0 ? -1 : 1);
        if (!isset($rows[$target])) {
            return;
        }
        [$rows[$index], $rows[$target]] = [$rows[$target], $rows[$index]];
        $weights = [];
        foreach ($rows as $position => $row) {
            $weights[$row->tag] = ($position + 1) * 10;
        }
        $this->transaction(function () use ($weights): void {
            if (!$this->registry->reorder($weights)) {
                throw new RuntimeException('Could not reorder locales.');
            }
        });
    }

    public function deleteLocale(string $tag): void
    {
        $tag = $this->validatedTag($tag);
        $row = $this->registry->byTag($tag);
        if (null === $row) {
            throw new InvalidArgumentException('Unknown locale.');
        }
        if ($row->isDefault || $row->isEnabled) {
            throw new InvalidArgumentException('Disable a non-default locale before removing its registry entry.');
        }
        if (in_array($row->legacyFolder, $this->installedFolders(), true)) {
            throw new InvalidArgumentException('Installed language folders can be disabled but not unregistered.');
        }
        if (!$this->registry->delete($tag)) {
            throw new RuntimeException('Could not remove the locale registry row.');
        }
    }

    /** @return list<array<string,mixed>> */
    public function overrides(): array
    {
        return array_map(
            fn (array $row): array => $row + ['original' => $this->originalText($row['locale'], $row['dirname'], $row['domain'], $row['msgKey'])],
            $this->overrides->findAll(limit: 100),
        );
    }

    /** @param array<string,mixed> $input */
    public function saveOverride(array $input, int $userId): void
    {
        $locale = $this->validatedTag((string) ($input['locale'] ?? ''));
        if (null === $this->registry->byTag($locale)) {
            throw new InvalidArgumentException('Override locale is not registered.');
        }
        $dirname = trim((string) ($input['dirname'] ?? ''));
        if ('' !== $dirname && (mb_strlen($dirname, 'UTF-8') > 50 || !PathGuard::isSafeComponent($dirname))) {
            throw new InvalidArgumentException('Invalid module dirname.');
        }
        $domain = trim((string) ($input['domain'] ?? 'main'));
        // The texts of a System section are in a subfolder, such as "admin/users".
        if (strlen($domain) > 32 || 1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*(?:\/[A-Za-z0-9_-]+)?$/D', $domain)) {
            throw new InvalidArgumentException('Invalid translation domain.');
        }
        $key = trim((string) ($input['msg_key'] ?? ''));
        if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_.:-]{0,190}$/D', $key)) {
            throw new InvalidArgumentException('Invalid translation key.');
        }
        $value = (string) ($input['value'] ?? '');
        if (!mb_check_encoding($value, 'UTF-8')
            || '' === trim($value)
            || mb_strlen($value, 'UTF-8') > 65535
            || str_contains($value, '<')
            || str_contains($value, '>')
            || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('Override value is empty or too long.');
        }
        $original = $this->originalText($locale, $dirname, $domain, $key);
        // Without an original, the key belongs to trans() or the file calculates the text.
        // Only the calculated text can go through sprintf().
        if ((null !== $original || $this->isConstant($locale, $dirname, $domain, $key))
            && !XoopsLanguageReplacements::placeholdersFit($original, XoopsLanguageReplacements::plain($value))) {
            throw new InvalidArgumentException(sprintf(_AM_SYSTEM_LANGUAGES_OVERRIDE_PLACEHOLDERS, $original ?? $key));
        }
        if (!$this->overrides->save($dirname, $domain, $key, $locale, $value, max(0, $userId))) {
            throw new RuntimeException('Could not save the translation override.');
        }
        $this->clearRenderedTranslations();
    }

    /** @var array<string,array<string,string>> texts by key of the language files read so far */
    private array $languageFiles = [];

    /**
     * The text of a language file that a replacement stands for.
     *
     * @param string $locale  tag of a registered language
     * @param string $dirname module dirname, or an empty string for the core
     * @param string $domain  name of the language file without extension
     * @param string $key     name of the constant
     *
     * @return string|null null when neither the language nor English has the text
     */
    public function originalText(string $locale, string $dirname, string $domain, string $key): ?string
    {
        foreach ($this->languagePaths($locale, $dirname, $domain) as $folder => $path) {
            $text = $this->languageFile($path, (string) $folder, $dirname)[$key] ?? null;
            if (null !== $text) {
                return $text;
            }
        }

        return null;
    }

    /** Whether the language file defines the key, also with a text that it calculates. */
    private function isConstant(string $locale, string $dirname, string $domain, string $key): bool
    {
        foreach ($this->languagePaths($locale, $dirname, $domain) as $path) {
            if (is_file($path) && !is_link($path) && XoopsLanguageReplacements::defines(XoopsLanguageFolder::source($path, $dirname), $key)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,string> by language folder: the file of the language and its English original; empty for a name that is not allowed */
    private function languagePaths(string $locale, string $dirname, string $domain): array
    {
        $row = $this->registry->byTag($locale);
        if (null === $row
            || ('' !== $dirname && !PathGuard::isSafeComponent($dirname))
            || 1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*(?:\/[A-Za-z0-9_-]+)?$/D', $domain)
            || !PathGuard::isSafeComponent($row->legacyFolder)) {
            return [];
        }
        // "core" is the name XMF uses for global.php of the core; a module can have a core.php.
        $name  = '' === $dirname && 'core' === $domain ? 'global' : $domain;
        $paths = [];
        foreach ([$row->legacyFolder, 'english'] as $folder) {
            $paths[$folder] = XoopsLanguageFolder::file($dirname, $folder, $name, $this->rootPath);
        }

        return $paths;
    }

    /**
     * The texts of a language file, from its array and its define() calls. Arrays come first, as on the pages.
     *
     * @return array<string,string>
     */
    private function languageFile(string $path, string $folder, string $dirname): array
    {
        if (!isset($this->languageFiles[$dirname . ':' . $path])) {
            $this->languageFiles[$dirname . ':' . $path] = XoopsLanguageCatalogs::texts($path, $folder);
            if (is_file($path) && !is_link($path)) {
                try {
                    $this->languageFiles[$dirname . ':' . $path] += XoopsLanguageFolder::texts($path, $dirname);
                } catch (\Throwable) {
                    // A file that cannot be read has no texts to show.
                }
            }
        }

        return $this->languageFiles[$dirname . ':' . $path];
    }

    /**
     * The core and the active modules, for the translation page.
     *
     * @return array<string, string> name by dirname; the core has an empty dirname
     *
     * @throws RuntimeException if the database does not answer
     */
    public function translationComponents(): array
    {
        $components = ['' => 'XOOPS'];
        $result = $this->db->query('SELECT dirname, name FROM ' . $this->db->prefix('modules') . ' WHERE isactive = 1 ORDER BY dirname');
        if (!$this->db->isResultSet($result)) {
            throw new RuntimeException('The active modules are unavailable.');
        }
        while (is_array($row = $this->db->fetchArray($result))) {
            $dirname = (string) $row['dirname'];
            if (PathGuard::isSafeComponent($dirname)) {
                $components[$dirname] = XoopsLabelResolver::resolve((string) $row['name'], $dirname) . ' (' . $dirname . ')';
            }
        }

        return $components;
    }

    /**
     * Progress of a language, by component.
     *
     * @param string $tag tag of a registered language
     *
     * @return list<array{dirname: string, name: string, total: int, missing: int, outdated: int, translated: int, percent: int}>
     */
    public function translationProgress(string $tag): array
    {
        $status = $this->translationStatus($tag);
        $rows   = [];
        foreach ($this->translationComponents() as $dirname => $name) {
            $counts = $status->counts((string) $dirname);
            if ($counts['total'] > 0) {
                $rows[] = ['dirname' => (string) $dirname, 'name' => $name] + $counts;
            }
        }

        return $rows;
    }

    /**
     * One page of texts next to their English originals.
     *
     * @param string $tag     tag of a registered language
     * @param string $dirname module dirname, or an empty string for the core
     * @param string $file    only this language file, or an empty string
     * @param string $filter  only this status, or an empty string
     * @param string $search  part of the constant, the English text or the translation
     * @param int    $page    page, from 1
     *
     * @return array{files: list<string>, rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function translationRows(string $tag, string $dirname, string $file, string $filter, string $search, int $page): array
    {
        $status = $this->translationStatus($tag);
        $files  = $status->files($dirname);
        $file   = in_array($file, $files, true) ? $file : ''; // the filter can come from another module
        $rows   = [];
        foreach ($files as $name) {
            if ('' !== $file && $file !== $name) {
                continue;
            }
            foreach ($status->rows($dirname, $name) as $row) {
                $text = $row['key'] . "\n" . $row['english'] . "\n" . $row['text'] . "\n" . $row['replacement'];
                if (('' === $filter || $filter === $row['status']) && ('' === $search || false !== mb_stripos($text, $search, 0, 'UTF-8'))) {
                    $rows[] = $row;
                }
            }
        }
        $pages = max(1, (int) ceil(count($rows) / 50));
        $page  = max(1, min($pages, $page));

        return ['files' => $files, 'rows' => array_slice($rows, ($page - 1) * 50, 50), 'total' => count($rows), 'page' => $page, 'pages' => $pages];
    }

    /**
     * Saves one text of the translation page. An empty text, or the text of the language pack, removes the replacement.
     *
     * @param array<string, string> $input  locale, dirname, domain, msg_key and value
     * @param int                   $userId administrator
     *
     * @return array<string, mixed> the row as it is now
     *
     * @throws InvalidArgumentException if the text does not exist or the value is not allowed
     * @throws RuntimeException         if the database refuses the change
     */
    public function saveTranslation(array $input, int $userId): array
    {
        $dirname = $input['dirname'];
        $row     = $this->translationRow($input);
        if (!isset($this->translationComponents()[$dirname]) || null === $row || !$row['editable']) {
            throw new InvalidArgumentException(_AM_SYSTEM_LANGUAGES_INVALID_INPUT);
        }
        $input['value'] = trim($input['value']);
        if (1 === preg_match('/[<>\\\\]/', $input['value'])) {
            throw new InvalidArgumentException(_AM_SYSTEM_LANGUAGES_TRANSLATE_NO_HTML);
        }
        if ('' === $input['value'] || $input['value'] === trim((string) $row['text'])) {
            // The core file "global" can have a replacement under the name "core" too.
            foreach ('' === $dirname && 'global' === $input['domain'] ? ['global', 'core'] : [$input['domain']] as $domain) {
                if (!$this->overrides->delete($dirname, $domain, $input['msg_key'], $input['locale'])) {
                    throw new RuntimeException('Could not remove the translation override.');
                }
            }
            $this->clearRenderedTranslations();
        } else {
            $this->saveOverride($input, $userId);
        }

        return $this->translationRow($input) ?? $row;
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, mixed>|null
     */
    private function translationRow(array $input): ?array
    {
        $status = $this->translationStatus($input['locale']);
        if (!in_array($input['domain'], '' === $input['dirname'] || PathGuard::isSafeComponent($input['dirname']) ? $status->files($input['dirname']) : [], true)) {
            return null;
        }
        $rows = array_column($status->rows($input['dirname'], $input['domain']), null, 'key');

        return $rows[$input['msg_key']] ?? null;
    }

    private function translationStatus(string $tag): XoopsLanguageStatus
    {
        $row = $this->registry->byTag($tag);
        if (null === $row || !PathGuard::isSafeComponent($row->legacyFolder)) {
            throw new InvalidArgumentException('Override locale is not registered.');
        }
        $replacements = [];
        foreach ($this->overrides->findAll($tag, limit: 100000) as $override) {
            $replacements[$override['dirname']][$override['domain']][$override['msgKey']] = $override['value'];
        }

        return new XoopsLanguageStatus($this->rootPath, $row->legacyFolder, $row->tag, $replacements);
    }

    /**
     * The texts of this site that differ from the language pack, to send them to XOOPS.
     *
     * @param string $tag tag of a registered language
     *
     * @return list<array{module: string, name: string, version: string, file: string, key: string, english: string, before: string|null, text: string}>
     */
    public function corrections(string $tag): array
    {
        $status      = $this->translationStatus($tag);
        $versions    = array_column($this->packageComponents(), 'version', 'component');
        $corrections = [];
        foreach ($this->translationComponents() as $dirname => $name) {
            $dirname = (string) $dirname;
            foreach ($status->files($dirname) as $file) {
                foreach ($status->rows($dirname, $file) as $row) {
                    $text = trim((string) $row['replacement']);
                    if (
                        '' === $text || !$row['editable'] || $text === trim((string) $row['text'])
                        || !XoopsLanguageReplacements::placeholdersFit($row['english'], $text)
                    ) {
                        continue;
                    }
                    $corrections[] = [
                        'module'  => $dirname,
                        'name'    => $name,
                        // The modules of the core belong to its language pack and have no version here.
                        'version' => '' === $dirname ? '' : (string) ($versions[$dirname] ?? ''),
                        'file'    => $file,
                        'key'     => $row['key'],
                        'english' => $row['english'],
                        'before'  => $row['text'],
                        'text'    => $text,
                    ];
                }
            }
        }

        return $corrections;
    }

    /**
     * Address of the repository that takes corrections of a language.
     *
     * @param string $folder language folder, such as "german"
     *
     * @return string empty if XoopsLanguages does not have this language
     */
    public function correctionsRepository(string $folder): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_-]*$/D', $folder)) {
            return '';
        }
        try {
            if (!in_array($folder, array_column($this->packs->availableLanguages(), 'language'), true)) {
                return '';
            }
        } catch (\Throwable) {
            // The directory is not available right now. The languages of the core all have a repository.
        }

        return 'https://github.com/XoopsLanguages/' . $folder;
    }

    /**
     * What a site with more than one language needs.
     *
     * @return list<array{ok: bool, label: string}>
     */
    public function checklist(): array
    {
        $installed = $this->installedFolders();
        $enabled   = array_filter($this->registry->all(), static fn (LocaleRow $row): bool => $row->isEnabled && in_array($row->legacyFolder, $installed, true));
        $result    = $this->db->query('SELECT COUNT(*) AS number FROM ' . $this->db->prefix('newblocks')
            . " WHERE show_func = 'b_system_language_show' AND visible = 1 AND isactive = 1");
        $block     = $this->db->isResultSet($result) ? $this->db->fetchArray($result) : [];

        return [
            ['ok' => count($installed) > 1, 'label' => _AM_SYSTEM_LANGUAGES_CHECK_INSTALLED],
            ['ok' => count($enabled) > 1, 'label' => _AM_SYSTEM_LANGUAGES_CHECK_ENABLED],
            ['ok' => [] !== array_filter($enabled, static fn (LocaleRow $row): bool => $row->isDefault), 'label' => _AM_SYSTEM_LANGUAGES_CHECK_DEFAULT],
            ['ok' => (int) ($block['number'] ?? 0) > 0, 'label' => _AM_SYSTEM_LANGUAGES_CHECK_BLOCK],
        ];
    }

    public function deleteOverride(int $overrideId): void
    {
        if ($overrideId < 1 || !$this->overrides->deleteById($overrideId)) {
            throw new RuntimeException('Could not delete the translation override.');
        }
        $this->clearRenderedTranslations();
    }

    /** @return list<array<string,mixed>> */
    public function availablePacks(): array
    {
        $available = [];
        $installed = $this->installedFolders();
        foreach ($this->packs->getAvailablePacks() as $pack) {
            $available[] = [
                'folder'        => $pack->getLanguage(),
                'name'          => $pack->getNativeName() ?: $pack->getName(),
                'locale'        => $pack->getCode(),
                'updated'       => $pack->getUpdated(),
                'coverage'      => $pack->getCoverage(),
                'has_checksum'  => '' !== $pack->getSha256(),
                'has_signature' => '' !== $pack->getSignature(),
                'is_installed' => in_array($pack->getLanguage(), $installed, true),
            ];
        }

        return $available;
    }

    /** Directory metadata only; opening Languages does not fetch every repository. */
    public function packageLanguages(): array
    {
        return $this->packs->availableLanguages();
    }

    /** Core table discovery is bounded to one repository per admin request. @return array<string,mixed> */
    public function coreLanguagePack(string $language): array
    {
        return $this->packs->getCoreLanguagePack($language, LanguageManager::coreVersion());
    }

    /** @return array{filename:string,body:string} */
    public function downloadCoreLanguagePack(string $language, string $version, bool $acceptOlder): array
    {
        if ($version !== LanguageManager::coreVersion()) {
            throw new InvalidArgumentException('Installed Core version changed. Refresh the language list.');
        }
        $this->packs->refreshIndex();
        return $this->packs->downloadCoreLanguagePack($language, $version, $acceptOlder);
    }

    /** Installed database versions are strings; never infer them from localized names. */
    public function packageComponents(): array
    {
        $components = ['core:xoops' => ['type' => 'core', 'component' => 'xoops', 'version' => LanguageManager::coreVersion()]];
        $result = $this->db->query('SELECT dirname, version FROM ' . $this->db->prefix('modules') . ' ORDER BY dirname');
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException('Installed module versions are unavailable.');
        }
        while ($row = $this->db->fetchArray($result)) {
            $dirname = (string) $row['dirname'];
            // Shipped module translations belong to the core pack, avoiding overlapping owners.
            if (!PathGuard::isSafeComponent($dirname) || in_array($dirname, ['system', 'profile', 'pm', 'protector'], true)) {
                continue;
            }
            $components['module:' . $dirname] = ['type' => 'module', 'component' => $dirname, 'version' => (string) $row['version']];
        }
        return $components;
    }

    public function componentPacks(string $language): array
    {
        $rows = $this->packs->getComponentPacks($language, array_values($this->packageComponents()));
        foreach ($rows as &$row) {
            $pack = $row['pack'];
            $row['id'] = $row['type'] . ':' . $row['component'];
            $row['revision'] = $pack?->getRevision() ?? 0;
            $row['target_version'] = $pack?->getCoreVersion() ?? '';
            $row['available'] = $pack !== null;
            $row['verifiable'] = $pack !== null && $pack->hasChecksum() && $pack->getSignature() !== '';
            $row['current'] = $pack !== null && $pack->matchesInstalled($row['installed']);
            unset($row['pack']);
        }
        return $rows;
    }

    /** One installed module/language pair for the post-install translation picker. No downloads. */
    public function moduleLanguagePack(string $language, string $dirname): array
    {
        $component = $this->packageComponents()['module:' . $dirname] ?? null;
        if ($component === null || !in_array($language, $this->installedFolders(), true)) {
            throw new InvalidArgumentException('Select an installed module and an installed language.');
        }
        $row = $this->packs->getComponentPacks($language, [$component])[0];
        $pack = $row['pack'];
        $current = $pack !== null && $pack->matchesInstalled($row['installed']);
        return ['version' => $component['version'], 'target_version' => $pack?->getCoreVersion() ?? '',
            'latest_version' => $pack?->getCoreVersion() ?? '', 'revision' => $pack?->getRevision() ?? '',
            'installed_revision' => $row['installed']['revision'] ?? '', 'selectable' => $pack !== null && !$current,
            'requires_override' => false, 'download_only' => false,
            'status' => $current ? 'installed' : ($pack === null ? 'missing' : 'available')];
    }

    /** One result per selection; a failed package never hides successful earlier installs. */
    public function installComponentPacks(string $language, array $ids, array $versions, bool $allowIncomplete = false): array
    {
        if ($ids === [] || count($ids) > 50 || count(array_filter($ids, 'is_string')) !== count($ids)) {
            throw new InvalidArgumentException('Select between 1 and 50 packages.');
        }
        $components = $this->packageComponents();
        foreach ($ids as $id) {
            if (!isset($components[$id]) || ($versions[$id] ?? null) !== $components[$id]['version']) {
                throw new InvalidArgumentException('Installed component versions changed. Refresh the package list.');
            }
        }
        $results = [];
        // Do not install from a stale metadata cache after an administrator requests a change.
        $this->packs->refreshIndex();
        try {
            foreach (array_unique($ids) as $id) {
                try {
                    $component = $components[$id];
                    $pack = $this->packs->getComponentPacks($language, [$component], $allowIncomplete)[0]['pack'];
                    if ($pack instanceof LanguagePackInfo) {
                        $this->assertPackageLocale($pack);
                    }
                    $manifestPath = $this->rootPath . ($component['type'] === 'core' ? '/include/version.php' : '/modules/' . $component['component'] . '/xoops_version.php');
                    $hash = is_file($manifestPath) ? hash_file('sha256', $manifestPath) : false;
                    $result = $this->packs->installComponent($language, $component, function () use ($id, $component, $manifestPath, $hash): bool {
                        return $hash !== false && is_file($manifestPath) && hash_file('sha256', $manifestPath) === $hash
                            && ($this->packageComponents()[$id] ?? null) === $component;
                    }, $allowIncomplete);
                    $results[] = ['component' => $id, 'ok' => $result->passed(), 'message' => $result->getMessage(), 'missing' => $result->getMissingConstants(), 'warnings' => $result->getWarnings()];
                } catch (Throwable $exception) {
                    $results[] = ['component' => $id, 'ok' => false, 'message' => $exception->getMessage()];
                }
            }
        } finally {
            $this->clearRenderedTranslations();
        }
        // Discovery/activation remains explicit through the existing locale controls.
        return $results;
    }

    private function assertPackageLocale(LanguagePackInfo $pack): void
    {
        $byFolder = $this->registry->byFolder($pack->getLanguage());
        $byTag = $this->registry->byTag($pack->getCode());
        if (($byFolder !== null && $byFolder->tag !== $pack->getCode())
            || ($byTag !== null && $byTag->legacyFolder !== $pack->getLanguage())) {
            throw new InvalidArgumentException('The package locale conflicts with the installed language registry. Use a matching pack or explicitly migrate the locale first.');
        }
    }

    public function refreshPackIndex(): void
    {
        $this->packs->refreshIndex();
    }

    public function canInstallPacks(): bool
    {
        return $this->packs->canInstall();
    }

    public function mutatePack(string $operation, string $folder, string $configuredFolder): void
    {
        if (!PathGuard::isSafeComponent($folder)) {
            throw new InvalidArgumentException('Invalid language folder.');
        }
        if ('pack_remove' === $operation) {
            if ('english' === $folder || $folder === $configuredFolder) {
                throw new InvalidArgumentException('The default language cannot be removed.');
            }
            foreach ($this->registry->all() as $locale) {
                if ($locale->legacyFolder === $folder && ($locale->isEnabled || $locale->isDefault)) {
                    throw new InvalidArgumentException('Disable this language before removing its pack.');
                }
            }
            if (!$this->packs->uninstall($folder)) {
                throw new RuntimeException('Pack removal refused: only unchanged journaled files can be removed.');
            }
        } elseif ('pack_install' === $operation) {
            $pack = $this->packs->getAvailablePacks()[$folder] ?? null;
            $registered = $this->registry->byFolder($folder);
            if ($pack instanceof LanguagePackInfo && null !== $registered && $registered->tag !== $pack->getCode()) {
                throw new InvalidArgumentException(sprintf(
                    'Language folder %s is registered as %s, but the selected pack declares %s. Use a matching pack or perform an explicit registry migration before installing.',
                    $folder,
                    $registered->tag,
                    $pack->getCode(),
                ));
            }
            $registered = $pack instanceof LanguagePackInfo ? $this->registry->byTag($pack->getCode()) : null;
            if (null !== $registered && $registered->legacyFolder !== $folder) {
                throw new InvalidArgumentException(sprintf(
                    'Locale tag %s is registered to language folder %s, but the selected pack declares folder %s. Use a matching pack or perform an explicit registry migration before installing.',
                    $pack->getCode(),
                    $registered->legacyFolder,
                    $folder,
                ));
            }
            $result = $this->packs->install($folder);
            if ($result->failed()) {
                throw new RuntimeException($result->getMessage());
            }
            $this->syncInstalled($configuredFolder);
        } else {
            throw new InvalidArgumentException('Invalid pack operation.');
        }
        $this->clearRenderedTranslations();
    }

    /**
     * Validate the whole selection against disk before any bulk action writes anything.
     * @return list<array<string,mixed>>
     * @throws InvalidArgumentException
     */
    public function selectedInstalledLanguages(array $folders, string $configuredFolder): array
    {
        if ($folders === [] || count($folders) > 500) {
            throw new InvalidArgumentException('Select between 1 and 500 installed languages.');
        }
        $available = array_column($this->installedLocales($configuredFolder), null, 'folder');
        $selected = [];
        foreach ($folders as $folder) {
            if (!is_string($folder) || !isset($available[$folder])) {
                throw new InvalidArgumentException('Invalid installed language selection.');
            }
            $selected[$folder] = $available[$folder];
        }
        return array_values($selected);
    }

    /**
     * Confirmed, token-checked controller actions only; return a result for every selected language.
     * @return list<array{folder:string,native_name:string,status:string,reason:string,detail:string}>
     * @throws InvalidArgumentException
     */
    public function mutateInstalledLanguages(string $action, array $folders, string $configuredFolder): array
    {
        if (!in_array($action, ['enable', 'disable', 'delete'], true)) {
            throw new InvalidArgumentException('Invalid installed language action.');
        }
        $results = [];
        foreach ($this->selectedInstalledLanguages($folders, $configuredFolder) as $row) {
            $result = ['folder' => $row['folder'], 'native_name' => $row['native_name'],
                'status' => 'skipped', 'reason' => 'protected', 'detail' => ''];
            try {
                if ($row['has_conflict']) {
                    throw new InvalidArgumentException('Another installed folder shares this locale. Resolve the alias first.');
                }
                if ($action === 'enable') {
                    $result['reason'] = 'already_enabled';
                    if (!$row['is_enabled']) {
                        $this->setEnabled($row['tag'], true, $row['folder']);
                        $result['status'] = 'success';
                        $result['reason'] = 'enabled';
                    }
                } elseif ($action === 'disable') {
                    if (!$row['is_protected']) {
                        $result['reason'] = 'already_disabled';
                        if ($row['is_enabled']) {
                            $this->setEnabled($row['tag'], false, $row['folder']);
                            $result['status'] = 'success';
                            $result['reason'] = 'disabled';
                        }
                    }
                } elseif (!$row['is_protected']) {
                    $result['detail'] = $this->deleteInstalledLanguage($row['folder'], $configuredFolder, disableFirst: true);
                    $result['status'] = 'success';
                    $result['reason'] = 'deleted';
                }
            } catch (\Throwable $exception) {
                $result['status'] = 'error';
                $result['reason'] = 'error';
                $result['detail'] = $exception->getMessage();
            }
            $results[] = $result;
        }
        return $results;
    }

    public function deleteInstalledLanguage(string $folder, string $configuredFolder, bool $disableFirst = false): string
    {
        $pack = array_column($this->installedPacks(), null, 'folder')[$folder] ?? null;
        if ($pack === null || !PathGuard::isSafeComponent($folder)
            || $folder === 'english' || $folder === $configuredFolder) {
            throw new InvalidArgumentException('This language cannot be deleted.');
        }
        $row = $this->registry->byFolder($folder);
        if ($row !== null && ($row->isDefault || ($row->isEnabled && !$disableFirst))) {
            throw new InvalidArgumentException('Disable this language before deleting its Core files.');
        }
        $owner = $this->registry->byTag($pack['tag']);
        if ($owner !== null && $owner->legacyFolder !== $folder) {
            throw new InvalidArgumentException('This locale belongs to another registered language folder.');
        }
        foreach ($this->installedPacks() as $other) {
            if ($other['folder'] !== $folder && $other['tag'] === $pack['tag']) {
                throw new InvalidArgumentException('Another installed folder shares this locale. Resolve the alias before deletion.');
            }
        }
        $wasEnabled = $row !== null && $row->isEnabled;
        if ($wasEnabled) {
            $this->setEnabled($row->tag, false, $folder);
        }
        try {
            // Keep the disabled registry entry and translation overrides for later reinstallation.
            $backup = $this->packs->archiveCoreLanguage($folder, $pack['tag'],
                PathGuard::resolve(sys_get_temp_dir(), 'xoops-language-recovery-' . hash('sha256', (string) realpath($this->rootPath))));
        } catch (\Throwable $exception) {
            if ($wasEnabled && !$this->registry->setEnabled($row->tag, true)) {
                throw new RuntimeException($exception->getMessage() . ' The language also could not be re-enabled.', 0, $exception);
            }
            throw $exception;
        }
        $this->clearRenderedTranslations();
        return $backup;
    }

    public function labelPreview(): array
    {
        require_once $this->rootPath . '/class/language/LabelResolver.php';
        require_once $this->rootPath . '/class/language/DatabaseLabelMigrator.php';
        return (new DatabaseLabelMigrator($this->db))->preview();
    }

    /** Avoid both this site's public root and WAMP's broader localhost document root. */
    public function blockSourceBackupDirectory(): string
    {
        $root = realpath($this->rootPath);
        if ($root === false) {
            throw new RuntimeException('The document root is unavailable.');
        }
        return PathGuard::resolve(sys_get_temp_dir(), 'xoops-block-source-' . hash('sha256', $root));
    }

    public function blockLabelPreview(?array $databaseCandidates = null): array
    {
        require_once $this->rootPath . '/class/language/BlockLabelSourceMigration.php';
        return (new BlockLabelSourceMigration($this->db, $this->rootPath, $this->blockSourceBackupDirectory()))
            ->literalPreview($databaseCandidates ?? $this->labelPreview());
    }

    public function prepareBlockLabels(array $ids, array $keys): array
    {
        if ($ids === [] || count($ids) > 100) {
            throw new InvalidArgumentException('Select between 1 and 100 block rows.');
        }
        $available = array_column($this->blockLabelPreview(), null, 'id');
        $selections = [];
        $manual = [];
        foreach (array_unique($ids, SORT_REGULAR) as $id) {
            if (!is_string($id) || preg_match('/^[a-f0-9]{64}$/D', $id) !== 1
                || !isset($keys[$id]) || !is_string($keys[$id])
                || !isset($available[$id])) {
                throw new InvalidArgumentException('Invalid block label selection.');
            }
            if ($available[$id]['status'] !== 'ready') {
                $manual[] = $available[$id]['dirname'] . ' #' . $available[$id]['bid'] . ' (' . $available[$id]['column'] . ')';
                continue;
            }
            foreach ($available[$id]['members'] as $member) {
                $selections[$member] = $keys[$id];
            }
        }
        if ($selections === []) {
            return ['files' => 0, 'journal' => '-', 'applied' => 0, 'skipped' => 0,
                'database_journal' => '', 'manual' => $manual];
        }
        require_once $this->rootPath . '/class/language/BlockLabelSourceMigration.php';
        try {
            $source = (new BlockLabelSourceMigration($this->db, $this->rootPath, $this->blockSourceBackupDirectory()))->apply($selections);
            try {
                require_once $this->rootPath . '/class/language/DatabaseLabelMigrator.php';
                $database = (new DatabaseLabelMigrator($this->db))->applyPreparedBlocks($source['labels'], $this->labelJournalDirectory());
            } catch (Throwable $exception) {
                throw new RuntimeException('Source files updated; source backup: ' . $source['journal']
                    . '. Database migration stopped: ' . $exception->getMessage()
                    . ' Review Database-label migration to complete pending labels.', 0, $exception);
            }
            return $source + ['applied' => $database['applied'], 'skipped' => $database['skipped'],
                'database_journal' => $database['journal'], 'manual' => $manual];
        } finally {
            $this->clearRenderedTranslations();
        }
    }

    public function mutateLabels(string $operation, array $ids, string $journal, array $keys = []): array
    {
        require_once $this->rootPath . '/class/language/LabelResolver.php';
        require_once $this->rootPath . '/class/language/DatabaseLabelMigrator.php';
        $migrator = new DatabaseLabelMigrator($this->db);
        try {
            return match ($operation) {
                'relink_apply' => $migrator->applySelected($ids, $this->labelJournalDirectory(), $keys),
                'relink_revert' => $migrator->revert($journal, $this->labelJournalDirectory()),
                default => throw new InvalidArgumentException('Invalid label operation.'),
            };
        } finally {
            // A failed batch may already have changed some rows; its journal is retained.
            $this->clearRenderedTranslations();
        }
    }

    public function labelJournals(): array
    {
        $journals = [];
        foreach (glob($this->labelJournalDirectory() . '/*.json') ?: [] as $path) {
            $id = basename($path, '.json');
            if (!is_link($path) && 1 === preg_match('/^[a-f0-9]{32}$/D', $id)) {
                $journals[] = ['id' => $id, 'created' => gmdate('Y-m-d H:i:s', (int) filemtime($path))];
            }
        }
        usort($journals, static fn (array $a, array $b): int => strcmp($b['created'], $a['created']));
        return $journals;
    }

    private function labelJournalDirectory(): string
    {
        return PathGuard::resolveTarget($this->varPath, 'language_manager/label-relinks');
    }

    /** Explicit admin maintenance after editing translations; also clears rendered Smarty output. */
    public function purgeCaches(): void
    {
        $this->clearRenderedTranslations();
    }

    private function clearRenderedTranslations(): void
    {
        $this->overrides->purgeCache();
        foreach ($this->registry->all() as $locale) {
            (new \Xmf\I18n\Xoops\FileCatalogCache($locale->tag, $this->varPath . '/caches/i18n'))->clear();
        }
        if (isset($GLOBALS['xoopsTpl']) && $GLOBALS['xoopsTpl'] instanceof \Smarty\Smarty) {
            $smarty = $GLOBALS['xoopsTpl'];
        } else {
            $smarty = new \Smarty\Smarty();
            $smarty->setCacheDir(rtrim($this->varPath, '/\\') . '/caches/smarty_cache');
        }
        $smarty->clearAllCache();
    }

    /** @return list<array{status:string,label:string,detail:string}> */
    public function health(string $configuredFolder): array
    {
        $rows = $this->registry->all();
        $enabled = array_values(array_filter($rows, static fn (LocaleRow $row): bool => $row->isEnabled));
        $defaults = array_values(array_filter($rows, static fn (LocaleRow $row): bool => $row->isDefault));
        $installed = $this->installedFolders();
        $registeredFolders = array_map(static fn (LocaleRow $row): string => $row->legacyFolder, $rows);
        $missingRegistry = array_values(array_diff($installed, $registeredFolders));
        // Deleting a language keeps its disabled row for a later reinstallation. Only an
        // enabled language without files is a fault.
        $enabledFolders = array_map(static fn (LocaleRow $row): string => $row->legacyFolder, $enabled);
        $missingDisk = array_values(array_diff($enabledFolders, $installed));
        $keptRows = count(array_diff($registeredFolders, $installed, $missingDisk));
        $defaultMatches = 1 === count($defaults)
            && strtolower($configuredFolder) === $defaults[0]->legacyFolder;
        $cacheDir = rtrim($this->varPath, '/\\') . '/caches/i18n';
        $cacheWritable = (is_dir($cacheDir) && is_writable($cacheDir))
            || (!is_dir($cacheDir) && is_writable(dirname($cacheDir)));

        return [
            $this->healthRow([] !== $rows, 'Locale registry', [] !== $rows ? count($rows) . ' locale(s) registered.' : 'No readable registry rows.'),
            $this->healthRow([] !== $enabled, 'Enabled locales', count($enabled) . ' locale(s) enabled.'),
            $this->healthRow(1 === count($defaults), 'Default uniqueness', count($defaults) . ' default row(s).'),
            $this->healthRow($defaultMatches, 'XOOPS default agreement', $defaultMatches ? 'Registry and XOOPS configuration agree.' : 'Registry and XOOPS configuration differ.'),
            $this->healthRow([] === $missingRegistry, 'Installed folder registration', [] === $missingRegistry ? 'All installed folders are registered.' : count($missingRegistry) . ' folder(s) need synchronization.'),
            $this->healthRow([] === $missingDisk, 'Registry folder availability', ([] === $missingDisk ? 'All enabled folders exist on disk.' : count($missingDisk) . ' enabled folder(s) are missing: ' . implode(', ', $missingDisk) . '.')
                . ($keptRows > 0 ? ' ' . $keptRows . ' disabled entries without files are kept for reinstallation.' : '')),
            $this->healthRow($cacheWritable, 'I18n cache', $cacheWritable ? 'Cache location is writable.' : 'Cache location is not writable.'),
        ];
    }

    /** @return list<string> */
    private function installedFolders(): array
    {
        return array_column($this->installedPacks(), 'folder');
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function installedPacks(): array
    {
        return (new InstalledLanguagePackDiscovery($this->rootPath, $this->varPath))->all();
    }

    private function validatedTag(string $tag): string
    {
        $tag = trim($tag);
        if (!mb_check_encoding($tag, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid locale tag.');
        }
        $normalized = LocaleTag::normalize($tag);
        if (null !== $normalized && mb_strlen($normalized, 'UTF-8') <= 35) {
            return $normalized;
        }
        if (mb_strlen($tag, 'UTF-8') <= 35 && 1 === preg_match('/^x-[a-z0-9](?:[a-z0-9-]{0,32})$/D', $tag)) {
            return $tag;
        }

        throw new InvalidArgumentException('Invalid locale tag.');
    }

    private function validatedText(string $value, int $length, string $field): string
    {
        $value = trim($value);
        if (!mb_check_encoding($value, 'UTF-8')
            || '' === $value
            || mb_strlen($value, 'UTF-8') > $length
            || 1 === preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            throw new InvalidArgumentException('Invalid ' . $field . '.');
        }

        return $value;
    }

    /** Read the site default before per-user locale negotiation overrides the runtime config. */
    public function configuredLanguage(): string
    {
        $table = $this->db->prefix('config');
        $result = $this->db->query(
            'SELECT conf_value FROM `' . $table . "` WHERE conf_name = 'language' AND conf_modid = 0 LIMIT 1"
        );
        if (!$this->db->isResultSet($result) || !($result instanceof mysqli_result)) {
            throw new RuntimeException('Could not read the XOOPS default language.');
        }
        $row = $this->db->fetchArray($result);
        if (!is_array($row) || !isset($row['conf_value']) || !is_string($row['conf_value'])) {
            throw new RuntimeException('The XOOPS default language configuration is missing.');
        }

        return $row['conf_value'];
    }

    /**
     * Whether new visitors start in the language of their browser.
     *
     * @return bool|null null when the setting does not exist yet: the System module needs an update
     */
    public function browserLanguage(): ?bool
    {
        return $this->setting('browser_language');
    }

    /**
     * Let new visitors start in the language of their browser, or in the default language.
     *
     * @param bool $enabled true for the language of the browser
     *
     * @return void
     * @throws RuntimeException when the setting is missing or cannot be saved
     */
    public function setBrowserLanguage(bool $enabled): void
    {
        $this->saveSetting('browser_language', $enabled);
    }

    /**
     * Whether translators may send corrections to XOOPS, and not only webmasters.
     *
     * @return bool|null null when the setting does not exist yet: the System module needs an update
     */
    public function translatorsSend(): ?bool
    {
        return $this->setting('translators_send');
    }

    /**
     * Let translators send corrections to XOOPS.
     *
     * @param bool $allowed false for webmasters only
     *
     * @return void
     * @throws RuntimeException when the setting is missing or cannot be saved
     */
    public function setTranslatorsSend(bool $allowed): void
    {
        $this->saveSetting('translators_send', $allowed);
    }

    /** A yes/no setting of the System module that is set on the page of the languages; null if it does not exist. */
    private function setting(string $name): ?bool
    {
        $result = $this->db->query(
            'SELECT conf_value FROM `' . $this->db->prefix('config') . '`' . $this->settingWhere($name) . ' LIMIT 1'
        );
        if (!$this->db->isResultSet($result) || !($result instanceof mysqli_result)) {
            return null;
        }
        $row = $this->db->fetchArray($result);

        return is_array($row) ? '1' === (string) $row['conf_value'] : null;
    }

    private function saveSetting(string $name, bool $value): void
    {
        if (null === $this->setting($name)) {
            throw new RuntimeException('The setting ' . $name . ' is missing. Update the System module.');
        }
        $sql = 'UPDATE `' . $this->db->prefix('config') . "` SET conf_value = '" . ($value ? '1' : '0') . "'" . $this->settingWhere($name);
        if (false === $this->db->exec($sql)) {
            throw new RuntimeException('Could not save the setting ' . $name . '.');
        }
    }

    /** Condition for the setting's row, which belongs to the System module. */
    private function settingWhere(string $name): string
    {
        return ' WHERE conf_name = ' . $this->db->quote($name) . ' AND conf_modid = '
            . '(SELECT mid FROM `' . $this->db->prefix('modules') . "` WHERE dirname = 'system')";
    }

    private function updateConfiguredLanguage(string $folder, bool $throw = true): bool
    {
        $table = $this->db->prefix('config');
        $sql = 'UPDATE `' . $table . '` SET conf_value = ' . $this->db->quote($folder)
             . " WHERE conf_name = 'language' AND conf_modid = 0";
        $ok = false !== $this->db->exec($sql);
        if (!$ok && $throw) {
            throw new RuntimeException('Could not update the XOOPS default language.');
        }

        return $ok;
    }

    private function transaction(callable $operation): void
    {
        if (false === $this->db->exec('START TRANSACTION')) {
            throw new RuntimeException('Could not start database transaction.');
        }
        try {
            $operation();
            if (false === $this->db->exec('COMMIT')) {
                throw new RuntimeException('Could not commit database transaction.');
            }
        } catch (Throwable $exception) {
            $this->db->exec('ROLLBACK');
            $this->registry->purgeCache();
            throw $exception;
        }
    }

    /** @return array{status:string,label:string,detail:string} */
    private function healthRow(bool $ok, string $label, string $detail): array
    {
        return ['status' => $ok ? 'ok' : 'warning', 'label' => $label, 'detail' => $detail];
    }
}
