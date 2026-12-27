<?php
/**
 * LanguagePackValidator — validates a language pack against the canonical
 * constants contract before installation or update.
 *
 * The contract (required-constants.json) is generated automatically from the
 * English reference during the release build. This class compares constants
 * found in a downloaded/extracted pack against that contract and blocks
 * installation if required constants are missing.
 *
 * @category  Language
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once __DIR__ . '/LanguageCatalogs.php';

/**
 * Validates language packs against the required-constants contract.
 */
class LanguagePackValidator
{
    private string $contractRoot;

    public function __construct(string $contractRoot = '')
    {
        $this->contractRoot = '' !== $contractRoot
            ? rtrim($contractRoot, '/\\')
            : __DIR__ . '/contracts';
    }

    // ── Public API ─────────────────────────────────────────────────────────

    /**
     * Validate an extracted language pack directory against the contract
     * for the given core version.
     *
     * @param string $extractedDir Absolute path to extracted zip root
     * @param string $coreVersion  e.g. '2.7.0'
     * @return ValidationResult
     */
    public function validate(string $extractedDir, string $coreVersion): ValidationResult
    {
        if (1 !== preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/D', $coreVersion)) {
            return ValidationResult::fail('The requested core-version contract is invalid.');
        }
        if (!is_dir($extractedDir)) {
            return ValidationResult::fail('The extracted language-pack directory is unavailable.');
        }

        $contractPath = $this->contractPath($coreVersion);
        if (!is_file($contractPath)) {
            return ValidationResult::fail(
                "No required-constants contract found for core {$coreVersion}; the pack cannot be validated."
            );
        }

        $contract = $this->loadContract($contractPath);
        if ($contract === null) {
            return ValidationResult::fail(
                "Required-constants contract for core {$coreVersion} is unreadable or malformed."
            );
        }

        $requiredConstants = array_keys($contract['constants'] ?? []);
        if ($requiredConstants === []) {
            return ValidationResult::fail(
                "Required-constants contract for core {$coreVersion} is empty; the pack cannot be validated."
            );
        }

        try {
            $providedConstants = $this->extractConstants($extractedDir);
        } catch (Throwable $exception) {
            return ValidationResult::fail('Language catalog parsing failed: ' . $exception->getMessage());
        }
        $missing           = array_values(array_diff($requiredConstants, $providedConstants));

        if (100 * (count($requiredConstants) - count($missing)) >= LanguagePackInfo::USABLE_PERCENT * count($requiredConstants)) {
            return ValidationResult::pass(missing: $missing);
        }

        if ($missing !== []) {
            return ValidationResult::fail(
                sprintf(
                    'Language pack is missing %d required constants for core %s.',
                    count($missing),
                    $coreVersion
                ),
                $missing
            );
        }

        return ValidationResult::pass();
    }

    /**
     * Quick coverage check without full install — used by the Language Manager
     * admin UI to show percentage badges without downloading packs.
     *
     * @param string[] $providedConstants Array of constant names in the pack
     * @param string   $coreVersion       e.g. '2.7.0'
     * @return float   Coverage percentage 0–100
     */
    public function computeCoverage(array $providedConstants, string $coreVersion): float
    {
        if (1 !== preg_match('/^[0-9]+\.[0-9]+\.[0-9]+(?:[-.][A-Za-z0-9]+)*$/D', $coreVersion)) {
            return 0.0;
        }
        $contractPath = $this->contractPath($coreVersion);
        if (!is_file($contractPath)) {
            return 0.0;
        }
        $contract = $this->loadContract($contractPath);
        if ($contract === null) {
            return 0.0;
        }
        $required = array_keys($contract['constants'] ?? []);
        if ($required === []) {
            return 0.0;
        }
        $hit = count(array_intersect($required, $providedConstants));
        return round(($hit / count($required)) * 100, 1);
    }

    /**
     * Check staged content before activation, independently of the completeness override.
     * PHP catalogs are parsed, never included. Missing mail translations may use English fallback.
     */
    public function validateQuality(string $stage, string $liveRoot, LanguagePackInfo $pack): ValidationResult
    {
        $warnings = [];
        $payload = $stage . '/htdocs/';
        try {
            if ($pack->getType() === 'core' && $pack->isRtl() !== \Xmf\I18n\Direction::isRtl($pack->getCode())) {
                // Locale heuristics are advisory; explicit catalog/manifest disagreement below is fatal.
                $warnings[] = 'Language-pack direction metadata differs from the locale heuristic. Review the manifest RTL setting.';
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($payload, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->isLink() || !in_array($file->getExtension(), ['php', 'tpl'], true)) {
                    continue;
                }
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($payload)));
                $bytes = file_get_contents($file->getPathname());
                if ($bytes === false || preg_match('//u', $bytes) !== 1) {
                    return ValidationResult::fail($relative . ' is unreadable or is not valid UTF-8.');
                }
                if (trim($bytes) === '') {
                    $warnings[] = $relative . ' is empty.';
                }
                if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
                    $warnings[] = $relative . ' starts with a UTF-8 BOM.';
                }
                if ($pack->getType() !== 'core' || !in_array($relative, [
                    'language/' . $pack->getLanguage() . '/global.php', 'locale/' . $pack->getCode() . '/global.php',
                ], true)) {
                    continue;
                }
                $values = str_starts_with($relative, 'locale/')
                    ? (new \Xmf\I18n\Parser\ArrayCatalogParser())->parseFile($file->getPathname())
                    : array_column((new \Xmf\I18n\Parser\LegacyDefineParser())->parseFile($file->getPathname()), 'value', 'key');
                if (isset($values['_CHARSET']) && strtoupper($values['_CHARSET']) !== 'UTF-8') {
                    return ValidationResult::fail($relative . ': _CHARSET must declare UTF-8.');
                }
                if (isset($values['_TEXT_DIRECTION']) && $values['_TEXT_DIRECTION'] !== ($pack->isRtl() ? 'rtl' : 'ltr')) {
                    return ValidationResult::fail($relative . ': _TEXT_DIRECTION conflicts with the language-pack direction.');
                }
                if ($pack->isRtl() && !isset($values['_TEXT_DIRECTION'])) {
                    $warnings[] = $relative . ': missing _TEXT_DIRECTION; review RTL rendering.';
                }
            }
            $components = $pack->getType() === 'module' ? ['modules/' . $pack->getComponent() . '/']
                : ['', 'modules/system/', 'modules/profile/', 'modules/pm/', 'modules/protector/', 'modules/debugbar/'];
            foreach ($components as $component) {
                $references = [];
                foreach (['language/english', 'locale/en', 'locale/en_US'] as $layout) {
                    foreach (glob($liveRoot . '/' . $component . $layout . '/mail_template/*.tpl') ?: [] as $reference) {
                        if (!is_link($reference)) {
                            $references[basename($reference)] ??= $reference;
                        }
                    }
                }
                foreach ($references as $name => $reference) {
                    $translated = null;
                    foreach (['locale/' . $pack->getCode(), 'language/' . $pack->getLanguage()] as $layout) {
                        $candidate = $payload . $component . $layout . '/mail_template/' . $name;
                        if (is_file($candidate) && !is_link($candidate)) {
                            $translated = $candidate;
                            break;
                        }
                    }
                    $label = $component . 'mail_template/' . $name;
                    if ($translated === null) {
                        $warnings[] = $label . ' is missing from the pack; the existing translation or English fallback will be used.';
                    } else {
                        $tokens = static function (string $text): array {
                            preg_match_all('/\{[A-Z][A-Z0-9_]*\}/', $text, $matches);
                            $names = array_unique($matches[0]);
                            sort($names);
                            return $names;
                        };
                        if ($tokens((string) file_get_contents($reference)) !== $tokens((string) file_get_contents($translated))) {
                            $warnings[] = $label . ' has different placeholders from the English reference; review before sending mail.';
                        }
                    }
                }
            }
        } catch (Throwable $error) {
            return ValidationResult::fail('Language-pack quality checks failed: ' . $error->getMessage());
        }
        return ValidationResult::pass(warnings: $warnings);
    }

    // ── Internals ──────────────────────────────────────────────────────────

    private function contractPath(string $coreVersion): string
    {
        // Local, release-maintained aliases describe identical reference catalogs, not package compatibility.
        $aliasPath = $this->contractRoot . '/versions.json';
        $aliases = is_file($aliasPath) ? $this->loadContract($aliasPath) : [];
        $referenceVersion = $aliases[$coreVersion] ?? LanguagePackInfo::finalVersion($coreVersion);
        if (is_string($referenceVersion) && preg_match('/^\d+\.\d+\.\d+(?:[-.][A-Za-z0-9]+)*$/D', $referenceVersion) === 1) {
            $coreVersion = $referenceVersion;
        }
        // Older development snapshots kept contracts in docs (excluded from releases).
        if ($this->contractRoot === __DIR__ . '/contracts' && !is_file($this->contractRoot . '/' . $coreVersion . '/required-constants.json')) {
            return XOOPS_ROOT_PATH . '/../docs/00/language-contracts/' . $coreVersion . '/required-constants.json';
        }
        return $this->contractRoot . '/' . $coreVersion . '/required-constants.json';
    }

    /**
     * @return array<string,mixed>|null
     */
    private function loadContract(string $path): ?array
    {
        $content = file_get_contents($path);
        if ($content === false) {
            return null;
        }
        try {
            return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    /** Validate module catalogs against that installed module, never the core contract. */
    public function validateModule(string $stage, string $liveRoot, LanguagePackInfo $pack): ValidationResult
    {
        $moduleRoot = 'modules/' . $pack->getComponent() . '/';
        // A module and its translation can use different formats: define() files or arrays.
        $references = [];
        foreach (['language/english', 'locale/en_US', 'locale/en'] as $source) {
            $english = $liveRoot . '/' . $moduleRoot . $source;
            if (is_dir($english) && !is_link($english)) {
                $references[] = $english;
            }
        }
        $targets = [$moduleRoot . 'language/' . $pack->getLanguage() . '/', $moduleRoot . 'locale/' . $pack->getCode() . '/'];
        if ($references === []) {
            return ValidationResult::fail('The installed module English reference is unavailable.');
        }
        $payload = $stage . '/htdocs/';
        try {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($payload, FilesystemIterator::SKIP_DOTS)) as $file) {
                $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($payload)));
                $allowed = false;
                foreach ($targets as $prefix) {
                    $allowed = $allowed || str_starts_with($relative, $prefix);
                }
                if (!$file->isFile() || $file->isLink() || !$allowed) {
                    return ValidationResult::fail('Module language package contains another component or unsupported catalog layout.');
                }
            }
            $required = [];
            $missing = [];
            $combined = $payload . $targets[1] . XoopsLanguageCatalogs::COMBINED;
            $combined = is_file($combined) ? (new \Xmf\I18n\Parser\ArrayCatalogParser())->parseFile($combined) : [];
            foreach ($references as $english) {
                foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($english, FilesystemIterator::SKIP_DOTS)) as $reference) {
                    if (!$reference->isFile() || $reference->isLink() || $reference->getExtension() !== 'php' || $reference->getFilename() === 'index.php') {
                        continue;
                    }
                    $keys = $this->extractConstants($reference->getPathname());
                    if ($keys === []) {
                        continue;
                    }
                    $relative = str_replace('\\', '/', substr($reference->getPathname(), strlen($english) + 1));
                    $provided = [];
                    foreach ($targets as $prefix) {
                        $translated = $payload . $prefix . $relative;
                        $provided = is_file($translated) ? array_merge($provided, $this->extractConstants($translated)) : $provided;
                    }
                    $group    = 'modinfo.php' === $relative ? [] : ($combined[substr($relative, 0, -4)] ?? []);
                    $provided = array_merge($provided, is_array($group) ? array_keys($group) : []);
                    $required = array_merge($required, $keys);
                    $missing = array_merge($missing, array_diff($keys, $provided));
                }
            }
        } catch (Throwable $exception) {
            return ValidationResult::fail('Module language catalog could not be validated: ' . $exception->getMessage());
        }
        if ($required === []) {
            return ValidationResult::fail('The installed module has no readable English reference constants.');
        }
        $missing = array_values(array_unique($missing));
        return $missing === [] ? ValidationResult::pass()
            : ValidationResult::fail('Module language pack is missing required constants.', $missing);
    }

    /**
     * Names of the language files that the one file of a module contains.
     *
     * @param string $path path of the file
     *
     * @return list<string> such as "main" or "admin/edit", without "modinfo"; empty for a file that cannot be read
     */
    public function combinedNames(string $path): array
    {
        try {
            $groups = array_filter((new \Xmf\I18n\Parser\ArrayCatalogParser())->parseFile($path), is_array(...));
            unset($groups['modinfo']); // the pages never read it from there

            return array_map(strval(...), array_keys($groups));
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Names of the texts in a file or folder, read without executing it. tools/build-language-contract.php uses it too.
     *
     * @return string[]
     */
    public function extractConstants(string $dir): array
    {
        $constants = [];
        $legacy = new \Xmf\I18n\Parser\LegacyDefineParser();
        $arrays = new \Xmf\I18n\Parser\ArrayCatalogParser();
        $files = is_file($dir) ? [new SplFileInfo($dir)]
            : new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->isLink() || 'php' !== $file->getExtension() || 'index.php' === $file->getFilename()) {
                continue;
            }
            $path = str_replace('\\', '/', $file->getPathname());
            if (str_contains($path, '/locale/')) {
                $texts = $arrays->parseFile($path);
                if (XoopsLanguageCatalogs::COMBINED === basename($path)) {
                    // The pages read it only in a module, and never for modinfo.php.
                    unset($texts['modinfo']);
                    $texts = str_contains($path, '/modules/') ? array_merge(...array_values(array_filter($texts, is_array(...)))) : [];
                }
                $constants = array_merge($constants, array_keys($texts));
            } else {
                foreach ($legacy->parseFile($path) as $entry) {
                    $constants[] = $entry->key;
                }
                foreach ($legacy->skippedDynamic() as $entry) {
                    if ('(dynamic)' !== $entry['name']) {
                        $constants[] = $entry['name'];
                    }
                }
            }
        }
        return array_values(array_unique($constants));
    }
}
