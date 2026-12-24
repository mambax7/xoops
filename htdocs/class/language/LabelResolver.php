<?php

declare(strict_types=1);

/**
 * Resolve database-backed XOOPS language keys at display boundaries.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   class
 * @since     2.8.0
 */
final class XoopsLabelResolver
{
    /** @return bool true when the value has the supported XOOPS constant-key shape */
    public static function isToken(string $label, string $dirname = ''): bool
    {
        return 1 === preg_match('/^_[A-Z][A-Z0-9_]*\z/', $label)
            || (1 === preg_match('/^[A-Z][A-Z0-9]*_[A-Z0-9_]+\z/', $label)
                && isset(self::moduleConstants($dirname)[$label]));
    }

    /**
     * Read declared module constants without executing define() files; limits legacy lookups
     * to the owning catalog, never arbitrary application/environment constants.
     * @return array<string,string>
     */
    public static function moduleConstants(string $dirname): array
    {
        static $catalogs = [];
        if (preg_match('/^[A-Za-z0-9_-]+\z/', $dirname) !== 1) {
            return [];
        }
        if (isset($catalogs[$dirname])) {
            return $catalogs[$dirname];
        }
        require_once __DIR__ . '/LanguageCatalogs.php';
        $texts = \XoopsLanguageCatalogs::texts(XOOPS_ROOT_PATH . '/modules/' . $dirname . '/language/english/modinfo.php', 'english');
        $catalogs[$dirname] = $texts;
        try {
            $path = \Xmf\I18n\Security\PathGuard::resolve(
                XOOPS_ROOT_PATH,
                'modules/' . $dirname . '/language/english/modinfo.php',
            );
            if (!is_file($path) || !is_readable($path) || filesize($path) > 1024 * 1024) {
                return $texts;
            }
            $constants = [];
            foreach ((new \Xmf\I18n\Parser\LegacyDefineParser())->parseFile($path) as $entry) {
                if (isset($constants[$entry->key])) {
                    return $texts;
                }
                $constants[$entry->key] = $entry->value;
            }
            $catalogs[$dirname] = $texts + $constants;
        } catch (\Throwable) {
            // Unreadable or unsupported catalogs cannot authorize legacy lookup.
        }
        return $catalogs[$dirname];
    }

    /**
     * Resolve a key in the active request language, lazy-loading its owning catalog.
     *
     * @param string $label   Language key or administrator-authored literal
     * @param string $dirname Owning module dirname when the key belongs to a module
     */
    public static function resolve(string $label, string $dirname = ''): string
    {
        if (!self::isToken($label, $dirname)) {
            return $label;
        }

        [$catalog, $catalogDirname] = self::catalogFor($label, $dirname);
        if ('' !== $catalog && function_exists('xoops_loadLanguage')) {
            xoops_loadLanguage($catalog, $catalogDirname);
        }

        if (class_exists(\Xmf\I18n\Translator::class)) {
            $translated = \Xmf\I18n\Translator::t($label);
            if ($translated !== $label) {
                return $translated;
            }
        }

        if (defined($label)) {
            $value = constant($label);
            if (is_string($value) || is_numeric($value)) {
                return (string) $value;
            }
        }

        // Newly prepared module keys may not exist in older active language packs.
        // Reuse the request engine's per-key English fallback without changing
        // the precedence of existing legacy translations.
        $translated = class_exists(\Xmf\I18n\Translation::class)
            ? \Xmf\I18n\Translation::translate($catalogDirname, $label, [], $catalog)
            : $label;
        if ($translated === $label && !str_starts_with($label, '_')) {
            return self::moduleConstants($dirname)[$label] ?? $label;
        }
        return $translated;
    }

    /**
     * True for the `_DEFAULT_*` keys the installer stores in place of translated text
     * (group names, core site preferences). Values edited by administrators resolve
     * only these, never arbitrary constants.
     */
    public static function isInstallDefault(string $value): bool
    {
        return !self::$held && str_starts_with($value, '_DEFAULT_') && self::isToken($value);
    }

    /** True from holdUntilLanguageKnown() until languageKnown(). */
    private static bool $held = false;

    /**
     * include/common.php reads site preferences before the request language is negotiated.
     * Resolving a key then would load its catalog, and define its constants, in the wrong
     * language for the rest of the request, so install-default keys stay unresolved until
     * languageKnown().
     */
    public static function holdUntilLanguageKnown(): void
    {
        self::$held = true;
    }

    public static function languageKnown(): void
    {
        self::$held = false;
    }

    /** An install-default key in the request language; any other value unchanged. */
    public static function resolveInstallDefault(string $value): string
    {
        return self::isInstallDefault($value) ? self::resolve($value) : $value;
    }

    /**
     * Value to store after an edit form round trip: when the submitted text is the stored
     * key's translation (the field was not changed), keep the key so the value stays
     * translatable; anything else is the administrator's own text.
     */
    public static function keepKey(string $stored, string $submitted): string
    {
        // Browsers submit textarea line breaks as CRLF; that alone is not an edit.
        $lines = static fn (string $text): string => str_replace(["\r\n", "\r"], "\n", $text);

        return self::isToken($stored) && $lines($submitted) === $lines(self::resolve($stored)) ? $stored : $submitted;
    }

    /**
     * Resolve first and then apply the legacy TXTBOX display format exactly once.
     */
    public static function resolveFormatted(string $label, string $dirname = '', ?string $format = null): string
    {
        $resolved = self::resolve($label, $dirname);
        $format = strtolower(null === $format ? 's' : $format);
        if (!in_array($format, ['s', 'show', 'e', 'edit', 'p', 'preview', 'f', 'formpreview'], true)) {
            return $resolved;
        }

        if (class_exists(MyTextSanitizer::class)) {
            return MyTextSanitizer::getInstance()->htmlSpecialChars($resolved);
        }

        return htmlspecialchars($resolved, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Determine the legacy language file and module domain that own a key.
     *
     * @return array{0:string,1:string} [catalog filename without .php, module dirname]
     */
    public static function catalogFor(string $label, string $dirname = ''): array
    {
        $dirname = 1 === preg_match('/^[A-Za-z0-9_-]+\z/', $dirname) ? $dirname : '';

        if (str_starts_with($label, '_DEFAULT_')) {
            return ['defaults', ''];
        }
        if (str_starts_with($label, '_US_')) {
            return ['user', ''];
        }
        if (str_starts_with($label, '_NOT_')) {
            return ['notification', ''];
        }
        if (in_array($label, ['_NESTED', '_FLAT', '_THREADED', '_OLDESTFIRST', '_NEWESTFIRST'], true)) {
            return ['global', ''];
        }
        if (str_starts_with($label, '_PROFILE_MI_')) {
            return ['modinfo', 'profile'];
        }
        if (str_starts_with($label, '_PROFILE_MA_')) {
            return ['main', 'profile'];
        }
        if (str_starts_with($label, '_PROFILE_AM_')) {
            return ['admin', 'profile'];
        }
        if (str_starts_with($label, '_MD_AM_')) {
            return ['admin/preferences', 'system'];
        }
        if (str_starts_with($label, '_MB_')) {
            return ['blocks', $dirname];
        }
        if (str_starts_with($label, '_AM_')) {
            return ['admin', $dirname];
        }
        if (str_starts_with($label, '_MD_')) {
            return ['main', $dirname];
        }

        return ['modinfo', $dirname];
    }
}
