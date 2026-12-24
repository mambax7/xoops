<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\I18n\Security\PathGuard;
use Xmf\I18n\Xoops\Registry\LocaleRow;

/** Discover installed legacy, bundled-modern, and signed language packs without executing catalogs. */
final class InstalledLanguagePackDiscovery
{
    private readonly LanguagePackSecurityPolicy $policy;

    public function __construct(
        private readonly string $rootPath,
        private readonly string $varPath,
        ?LanguagePackSecurityPolicy $policy = null,
    ) {
        $this->policy = $policy ?? new LanguagePackSecurityPolicy();
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    public function all(): array
    {
        $packs = $this->legacyPacks();
        foreach ($this->manifestPacks() as $pack) {
            $packs[$pack['folder']] = $pack;
        }
        foreach ($this->journalPacks() as $pack) {
            $packs[$pack['folder']] = $pack;
        }
        ksort($packs, SORT_STRING);

        return array_values($packs);
    }

    /** @return array<string,array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function legacyPacks(): array
    {
        $directory = rtrim($this->rootPath, '/\\') . '/language';
        if (!is_dir($directory)) {
            return [];
        }
        $packs = [];
        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot() || !$entry->isDir() || $entry->isLink()) {
                continue;
            }
            $folder = strtolower($entry->getFilename());
            if (!PathGuard::isSafeComponent($folder)) {
                continue;
            }
            $tag = LegacyCodes::toTag($folder) ?? LegacyCodes::syntheticTag($folder);
            // The texts are in define() files or in arrays; mail templates and help stay in "language".
            if (!is_file($entry->getPathname() . '/global.php')
                && !is_file(dirname($directory) . '/locale/' . $tag . '/global.php')) {
                continue;
            }
            $packs[$folder] = $this->record($tag, $folder);
        }

        return $packs;
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function manifestPacks(): array
    {
        $packs = [];
        foreach (glob(rtrim($this->rootPath, '/\\') . '/locale/*/manifest.json') ?: [] as $path) {
            if (is_link($path) || filesize($path) > 65_536) {
                continue;
            }
            try {
                $data = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($data)) {
                continue;
            }
            $tag = basename(dirname($path));
            $folder = strtolower((string) ($data['legacy_folder'] ?? ''));
            $fallback = (string) ($data['fallback_locale'] ?? '');
            if ($tag !== ($data['locale'] ?? null)
                || LocaleTag::normalize($tag) !== $tag
                || !PathGuard::isSafeComponent($folder)
                || LegacyCodes::toTag($folder) !== $tag
                || !in_array($data['direction'] ?? null, [Direction::LTR, Direction::RTL], true)
                || ('' !== $fallback && LocaleTag::normalize($fallback) !== $fallback)
                || [] === (glob(dirname($path) . '/*.php') ?: [])) {
                continue;
            }
            $packs[] = $this->record($tag, $folder, direction: $data['direction'], fallback: $fallback);
        }

        return $packs;
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function journalPacks(): array
    {
        $packs = [];
        foreach (glob(rtrim($this->varPath, '/\\') . '/language_manager/files/*.json') ?: [] as $path) {
            if (is_link($path) || filesize($path) > 1_048_576) {
                continue;
            }
            try {
                $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                continue;
            }
            if (!is_array($data)) {
                continue;
            }
            $folder = basename($path, '.json');
            $tag = (string) ($data['locale'] ?? '');
            $files = $data['files'] ?? null;
            if ($folder !== ($data['language'] ?? null)
                || !PathGuard::isSafeComponent($folder)
                || LocaleTag::normalize($tag) !== $tag
                || !is_array($files)
                || [] === $files
                || 1 !== preg_match('/^[a-f0-9]{64}$/D', (string) ($data['archiveSha256'] ?? ''))
                || 1 !== preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/D', (string) ($data['coreVersion'] ?? ''))) {
                continue;
            }
            $hasInstalledFile = false;
            foreach ($files as $relative => $hash) {
                if (!is_string($relative)
                    || 1 !== preg_match('/^[a-f0-9]{64}$/D', (string) $hash)
                    || !$this->policy->isAllowedLivePath($relative, $folder, $tag)) {
                    continue 2;
                }
                $installedPath = rtrim($this->rootPath, '/\\') . '/' . $relative;
                $hasInstalledFile = $hasInstalledFile || (is_file($installedPath) && !is_link($installedPath));
            }
            if (!$hasInstalledFile) {
                continue;
            }
            $direction = (string) ($data['direction'] ?? Direction::dir($tag));
            if (!in_array($direction, [Direction::LTR, Direction::RTL], true)) {
                continue;
            }
            $nativeName = $this->text((string) ($data['nativeName'] ?? ''), 100);
            $englishName = $this->text((string) ($data['englishName'] ?? ''), 100);
            $packs[] = $this->record(
                $tag,
                $folder,
                $nativeName,
                $englishName,
                $direction,
                'en_US' === $tag ? '' : 'en_US',
                (string) $data['coreVersion'],
                max(0, min(100, (int) ($data['coverage'] ?? 0))),
            );
        }

        return $packs;
    }

    /** @return array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int} */
    private function record(
        string $tag,
        string $folder,
        string $nativeName = '',
        string $englishName = '',
        string $direction = '',
        string $fallback = '',
        string $packVersion = '',
        int $coverage = 0,
    ): array {
        $label = self::label($folder);
        return [
            'tag' => $tag,
            'folder' => $folder,
            'native_name' => '' !== $nativeName ? $nativeName : $label,
            'english_name' => '' !== $englishName ? $englishName : $label,
            'direction' => '' !== $direction ? $direction : Direction::dir($tag),
            'fallback_tag' => $fallback,
            'pack_version' => $packVersion,
            'coverage' => $coverage,
        ];
    }

    /**
     * Name of a language made from its folder, for when no pack supplies one.
     *
     * @param string $folder legacy language folder
     *
     * @return string English name
     */
    public static function label(string $folder): string
    {
        return match ($folder) {
            'schinese' => 'Chinese (Simplified)',
            'tchinese' => 'Chinese (Traditional)',
            default => ucwords(str_replace(['_', '-'], ' ', $folder)),
        };
    }

    /**
     * Find registry rows whose names are empty or only made from the folder, and name them.
     *
     * The upgrade to 2.8.0 Alpha 1 and 2 stored no names. Names that an administrator
     * entered are kept. A pack that is installed supplies the name in the language itself.
     *
     * @param array<LocaleRow>                                                   $rows  registry rows
     * @param array<array{folder:string,native_name:string,english_name:string}> $packs installed packs
     *
     * @return list<LocaleRow> only the rows that change
     */
    public static function rowsWithBetterNames(array $rows, array $packs): array
    {
        $packs = array_column($packs, null, 'folder');
        $changed = [];
        foreach ($rows as $row) {
            $label = self::label($row->legacyFolder);
            $pack = $packs[$row->legacyFolder] ?? ['native_name' => $label, 'english_name' => $label];
            $native = in_array($row->nativeName, ['', $label], true) ? $pack['native_name'] : $row->nativeName;
            $english = in_array($row->englishName, ['', $label], true) ? $pack['english_name'] : $row->englishName;
            if ($native === $row->nativeName && $english === $row->englishName) {
                continue;
            }
            $changed[] = new LocaleRow(
                $row->localeId,
                $row->tag,
                $row->legacyFolder,
                $native,
                $english,
                $row->direction,
                $row->charset,
                $row->fallbackTag,
                $row->isEnabled,
                $row->isDefault,
                $row->weight,
                $row->flagImage,
                $row->packVersion,
                $row->coverage,
            );
        }

        return $changed;
    }

    private function text(string $value, int $maxLength): string
    {
        $value = trim($value);
        return mb_check_encoding($value, 'UTF-8')
            && mb_strlen($value, 'UTF-8') <= $maxLength
            && 1 !== preg_match('/[\x00-\x1F\x7F]/', $value)
            ? $value
            : '';
    }
}
