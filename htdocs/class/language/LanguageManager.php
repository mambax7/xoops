<?php
/**
 * LanguageManager — main facade for XOOPS language pack management.
 *
 * This is the single entry point for all language management operations.
 * It coordinates LanguageManifestFetcher, LanguagePackValidator, and
 * LanguagePackInstaller into a coherent API for admin UI and CLI use.
 *
 * ── Relationship with xLanguage module ────────────────────────────────────
 *
 * LanguageManager handles INFRASTRUCTURE concerns:
 *   - Downloading and installing PHP language files (UI strings)
 *   - Tracking which language packs are installed
 *   - Detecting available updates
 *   - RTL detection for theme engine
 *
 * xLanguage module handles CONTENT concerns:
 *   - Storing the same article/post in multiple languages
 *   - Language switcher widget for site visitors
 *   - Per-content-item locale routing
 *
 * They enhance each other:
 *   - LanguageManager exposes getInstalledLocales() so xLanguage can offer
 *     only languages whose UI strings are actually installed
 *   - xLanguage reads LanguageManager::isRtl() to know whether to apply
 *     RTL layout to its frontend templates
 *   - Neither depends on the other's internals — integration is via public API
 *
 * ── Strategy: should xLanguage become part of Core? ───────────────────────
 *
 * Answer: No.
 *
 * LanguageManager belongs in Core because every XOOPS installation needs the
 * ability to install/update UI translations. This is infrastructure.
 *
 * xLanguage is a feature module — multilingual content management — that only
 * some sites need. It belongs as a module, just as WPML remains a plugin in
 * WordPress rather than being merged into core. Bundling it into Core would
 * force its database tables and complexity onto sites that have no use for it.
 *
 * @category  Language
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Main Language Manager facade.
 */
class LanguageManager
{
    /** Path to the installed-languages state file (JSON). */
    private const STATE_FILE = XOOPS_VAR_PATH . '/language_manager/installed.json';

    /** Used by the admin inventory; never drop prerelease suffixes during matching. */
    public static function coreVersion(): string
    {
        if (!defined('XOOPS_VERSION')) {
            require_once XOOPS_ROOT_PATH . '/include/version.php';
        }
        $version = preg_replace('/^XOOPS\s+/i', '', (string) XOOPS_VERSION);
        if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', $version) !== 1) {
            throw new RuntimeException('The installed XOOPS version could not be determined.');
        }
        return $version;
    }

    private LanguageManifestFetcher $fetcher;
    private LanguagePackValidator   $validator;
    private LanguagePackInstaller   $installer;

    public function __construct(
        LanguageManifestFetcher $fetcher,
        LanguagePackValidator   $validator,
        LanguagePackInstaller   $installer,
    ) {
        $this->fetcher   = $fetcher;
        $this->validator = $validator;
        $this->installer = $installer;
    }

    // ── Named constructor ──────────────────────────────────────────────────

    /**
     * Build a fully wired LanguageManager with default dependencies.
     * Use this in admin controllers — avoids exposing the constructor
     * dependency graph to call sites.
     */
    public static function create(): self
    {
        $validator = new LanguagePackValidator();
        return new self(
            fetcher:   new LanguageManifestFetcher(),
            validator: $validator,
            installer: new LanguagePackInstaller($validator),
        );
    }

    // ── Discovery ──────────────────────────────────────────────────────────

    /**
     * Return all available language packs from the remote index.
     * Results are cached for 24 h; call refreshIndex() to force an update.
     *
     * @return LanguagePackInfo[]  Keyed by language folder name
     */
    public function getAvailablePacks(): array
    {
        $packs        = [];
        foreach ($this->availableLanguages() as $entry) {
            $rows = $this->getComponentPacks($entry['language'], [['type' => 'core', 'component' => 'xoops', 'version' => self::coreVersion()]]);
            if ($rows[0]['pack'] !== null) {
                $packs[$entry['language']] = $rows[0]['pack'];
            }
        }

        return $packs;
    }

    /** Approved directory only; no per-language network fan-out for the language selector. */
    public function availableLanguages(): array
    {
        $languages = [];
        foreach ($this->fetcher->fetchIndex() as $entry) {
            if (!is_array($entry) || !is_string($entry['language'] ?? null)
                // Retired entries still present in the official index (September 2026).
                || in_array($entry['language'], ['aussie', 'chinese', 'elven', 'nederlands'], true)
                || ($entry['repo'] ?? '') !== 'XoopsLanguages/' . $entry['language']
                || !is_string($entry['manifest'] ?? null)
                || !LanguagePackSecurityPolicy::isOfficialUrl($entry['manifest'], $entry['language'], true)) {
                // Reference repositories and invalid entries are not installable languages.
                // One such entry must not discard every valid language in the official index.
                continue;
            }
            $languages[$entry['language']] = $entry;
        }
        return array_values($languages);
    }

    /** @param list<array{type:string,component:string,version:string}> $components */
    public function getComponentPacks(string $language, array $components, bool $allowOlderCore = false, bool $exactVersionOnly = false): array
    {
        $directory = array_column($this->availableLanguages(), null, 'language');
        if (!isset($directory[$language])) {
            throw new InvalidArgumentException('Language is not in the official directory.');
        }
        $manifest = $this->fetcher->fetchManifest($language, $directory[$language]['manifest']);
        if (($manifest['language'] ?? '') !== $language || !is_string($manifest['code'] ?? null)) {
            throw new RuntimeException('Language manifest identity does not match its repository.');
        }
        $rows = [];
        foreach ($components as $component) {
            $entries = match ($component['type']) {
                'core' => $manifest['core'] ?? [],
                'module' => $manifest['modules'][$component['component']] ?? [],
                default => throw new InvalidArgumentException('Unsupported language package type.'),
            };
            if (!is_array($entries)) {
                throw new RuntimeException('Invalid language package inventory.');
            }
            $pack = null;
            // version_compare() puts 2.8.0 after 2.8.0-Alpha1, but its pack is the one for the test release.
            $target = $component['version'];
            if (!isset($entries[$target]) && $component['type'] === 'core') {
                $target = LanguagePackInfo::finalVersion($target);
            }
            $exact = isset($entries[$target]);
            foreach ($entries as $version => $entry) {
                if ($exactVersionOnly && (string) $version !== $target) {
                    continue;
                }
                if ($exact && (string) $version !== $target) {
                    continue;
                }
                if (!is_array($entry)) {
                    throw new RuntimeException('Invalid language package entry.');
                }
                $candidate = LanguagePackInfo::fromManifest($language, $manifest, $entry, (string) $version, $component['type'], $component['component']);
                if (!$candidate->supportsVersion($component['version'])) {
                    continue;
                }
                if (!LanguagePackSecurityPolicy::isOfficialUrl($candidate->getDownloadUrl(), $language)) {
                    throw new RuntimeException('Package download is outside its official release assets.');
                }
                if ($pack !== null) {
                    throw new RuntimeException('Ambiguous compatible language packages; publisher must declare an exact match.');
                }
                $pack = $candidate;
            }
            if ($pack === null && $allowOlderCore && !$exactVersionOnly && $component['type'] === 'core') {
                foreach ($entries as $version => $entry) {
                    if (preg_match('/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', (string) $version) !== 1
                        || !version_compare((string) $version, $component['version'], '<')) {
                        continue;
                    }
                    $candidate = LanguagePackInfo::fromManifest($language, $manifest, $entry, (string) $version);
                    if (LanguagePackSecurityPolicy::isOfficialUrl($candidate->getDownloadUrl(), $language)
                        && ($pack === null || version_compare((string) $version, $pack->getCoreVersion(), '>'))) {
                        $pack = $candidate;
                    }
                }
            }
            $rows[] = $component + ['pack' => $pack, 'installed' => $pack === null ? null : $this->installer->installedPackage($pack)];
        }
        return $rows;
    }

    /**
     * Resolve one Core table row from its authoritative repository, without downloading a ZIP.
     * @return array<string,mixed>
     * @throws RuntimeException|InvalidArgumentException
     */
    public function getCoreLanguagePack(string $language, string $version): array
    {
        $row = $this->getComponentPacks($language, [['type' => 'core', 'component' => 'xoops', 'version' => $version]], true)[0];
        $directory = array_column($this->availableLanguages(), null, 'language');
        $manifest = $this->fetcher->fetchManifest($language, $directory[$language]['manifest']);
        $latest = '';
        foreach ($manifest['core'] ?? [] as $target => $entry) {
            if (is_array($entry) && preg_match('/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', (string) $target) === 1
                && is_string($entry['download'] ?? null) && LanguagePackSecurityPolicy::isOfficialUrl($entry['download'], $language)
                && ($latest === '' || version_compare((string) $target, $latest, '>'))) {
                $latest = (string) $target;
            }
        }
        $pack = $row['pack'];
        $installed = $row['installed'];
        $older = $pack !== null && !$pack->supportsVersion($version);
        $status = $pack === null ? ($latest === '' ? 'missing' : 'incompatible')
            : ($pack->matchesInstalled($installed) ? 'installed' : ($installed === null ? 'available' : 'update'));
        return [
            'language' => $language, 'version' => $version, 'latest_version' => $latest,
            'target_version' => $pack?->getCoreVersion() ?? '', 'revision' => $pack?->getRevision() ?? 0,
            'installed_revision' => $installed['revision'] ?? '', 'status' => $older && $status !== 'installed' ? 'older' : $status,
            'requires_override' => $older,
            'download_only' => false,
            'selectable' => $pack !== null && $status !== 'installed',
        ];
    }

    /**
     * ZIP-only downloads support manual translation work without changing live language files.
     * @return array{filename:string,body:string}
     * @throws InvalidArgumentException|RuntimeException
     */
    public function downloadCoreLanguagePack(string $language, string $version, bool $acceptOlder): array
    {
        $pack = $this->getComponentPacks($language, [['type' => 'core', 'component' => 'xoops', 'version' => $version]], true)[0]['pack'];
        if ($pack === null || (!$pack->supportsVersion($version) && !$acceptOlder)) {
            throw new InvalidArgumentException('Confirm acceptance of older/incomplete packs before downloading a different Core version.');
        }
        return ['filename' => basename((string) parse_url($pack->getDownloadUrl(), PHP_URL_PATH)),
            'body' => $this->installer->downloadArchive($pack)];
    }

    /** Re-resolve selected metadata; callers supply installed identity, never a browser URL. */
    public function installComponent(string $language, array $component, callable $beforeActivate, bool $allowIncomplete = false): ValidationResult
    {
        $pack = $this->getComponentPacks($language, [$component], $allowIncomplete)[0]['pack'];
        if ($pack === null) {
            return ValidationResult::fail('No matching official language package is available.');
        }
        $result = $this->installer->install($pack, $component['version'], $beforeActivate, $allowIncomplete);
        if ($result->passed() && $pack->getType() === 'core') {
            $this->recordInstalled($pack);
        }
        return $result;
    }

    /**
     * Return packs that have a newer `updated` date than what is installed.
     *
     * @return LanguagePackInfo[]
     */
    public function getAvailableUpdates(): array
    {
        $installed = $this->getInstalledState();
        $updates   = [];

        foreach ($this->getAvailablePacks() as $language => $pack) {
            $installedDate = $installed[$language]['updated'] ?? '';
            if ($installedDate !== '' && $pack->getUpdated() > $installedDate) {
                $updates[$language] = $pack;
            }
        }

        return $updates;
    }

    /**
     * Return the list of currently installed language folder names.
     *
     * @return string[]
     */
    public function getInstalledLanguages(): array
    {
        return array_keys($this->getInstalledState());
    }

    /**
     * Return IETF locale codes for all installed languages.
     * Used by xLanguage module to build its language picker.
     *
     * @return string[]  e.g. ['de', 'es', 'zh-CN']
     */
    public function getInstalledLocales(): array
    {
        return array_column($this->getInstalledState(), 'code');
    }

    /**
     * Return whether the given locale code uses a right-to-left script.
     * Used by the theme engine to set dir="rtl" on <html>.
     *
     * @param string $langCode  IETF code or language folder name (e.g. 'ar', 'arabic')
     */
    public function isRtl(string $langCode): bool
    {
        $installed = $this->getInstalledState();
        foreach ($installed as $entry) {
            if (($entry['code'] ?? '') === $langCode
                || ($entry['language'] ?? '') === $langCode) {
                return (bool) ($entry['rtl'] ?? false);
            }
        }
        return false;
    }

    // ── Mutations ──────────────────────────────────────────────────────────

    /**
     * Install a language pack.
     *
     * Downloads, validates against the constants contract, and copies files
     * into XOOPS_ROOT_PATH. Nothing is changed on validation failure.
     *
     * @param string $language Language folder name (e.g. 'german')
     * @return ValidationResult
     */
    public function install(string $language): ValidationResult
    {
        $version = self::coreVersion();
        $pack = $this->getComponentPacks($language, [['type' => 'core', 'component' => 'xoops', 'version' => $version]])[0]['pack'];
        if ($pack === null) {
            return ValidationResult::fail(
                "Language '{$language}' not found in the remote index."
            );
        }
        $result = $this->installer->install($pack, $version, static fn (): bool => self::coreVersion() === $version);

        if ($result->passed()) {
            $this->recordInstalled($pack);
        }

        return $result;
    }

    /**
     * Update an already-installed language pack.
     * Delegates to install() — same process, same validation gate.
     *
     * @param string $language Language folder name
     * @return ValidationResult
     */
    public function update(string $language): ValidationResult
    {
        return $this->install($language);
    }

    /**
     * Remove an installed language pack.
     *
     * @param string $language Language folder name (e.g. 'german')
     * @return bool
     */
    public function uninstall(string $language): bool
    {
        $installed = $this->getInstalledState();
        $code      = $installed[$language]['code'] ?? $language;
        $ok        = $this->installer->uninstall($language, $code);
        if ($ok) {
            $this->removeInstalled($language);
        }
        return $ok;
    }

    /** Explicit admin deletion preserves even manually installed or locally edited files. */
    public function archiveCoreLanguage(string $language, string $locale, string $backupRoot): string
    {
        $backup = $this->installer->archiveCoreLanguage($language, $locale, $backupRoot);
        $this->removeInstalled($language);
        return $backup;
    }

    /**
     * Force-refresh the remote index cache so update checks pull fresh data.
     */
    public function refreshIndex(): void
    {
        $this->fetcher->clearCache();
    }

    public function canInstall(): bool
    {
        return function_exists('curl_init') && class_exists(ZipArchive::class);
    }

    // ── State persistence ──────────────────────────────────────────────────

    /**
     * @return array<string,array<string,mixed>>  Keyed by language folder name
     */
    private function getInstalledState(): array
    {
        if (!is_file(self::STATE_FILE)) {
            return [];
        }
        $content = file_get_contents(self::STATE_FILE);
        if ($content === false) {
            return [];
        }
        try {
            return json_decode($content, true, 512, JSON_THROW_ON_ERROR) ?? [];
        } catch (\JsonException) {
            return [];
        }
    }

    private function recordInstalled(LanguagePackInfo $pack): void
    {
        $state = $this->getInstalledState();
        $state[$pack->getLanguage()] = [
            'language'    => $pack->getLanguage(),
            'code'        => $pack->getCode(),
            'name'        => $pack->getName(),
            'nativeName'  => $pack->getNativeName(),
            'rtl'         => $pack->isRtl(),
            'coverage'    => $pack->getCoverage(),
            'coreVersion' => $pack->getCoreVersion(),
            'updated'     => $pack->getUpdated(),
            'revision'    => $pack->getRevision(),
            'archiveSha256' => $this->installer->installedPackage($pack)['archiveSha256'] ?? $pack->getSha256(),
            'installedAt' => date('Y-m-d H:i:s'),
        ];
        $this->saveState($state);
    }

    private function removeInstalled(string $language): void
    {
        $state = $this->getInstalledState();
        unset($state[$language]);
        $this->saveState($state);
    }

    /**
     * @param array<string,array<string,mixed>> $state
     */
    private function saveState(array $state): void
    {
        $dir = dirname(self::STATE_FILE);
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        file_put_contents(
            self::STATE_FILE,
            json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }
}
