<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

/**
 * Load language catalogs owned by the ModuleTools package.
 *
 * XMF's module language loader intentionally resolves files below
 * `modules/{dirname}`. ModuleTools is a Composer package, so its catalogs need
 * a small package-local loader rather than a synthetic module Helper.
 *
 * @internal
 */
final class PackageLanguage
{
    public static function load(string $catalog, string $language = 'english'): bool
    {
        if (basename($catalog) !== $catalog || 1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $catalog)) {
            return false;
        }

        if (basename($language) !== $language || 1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $language)) {
            $language = 'english';
        }

        $base = dirname(__DIR__, 2) . '/resources/language';
        $paths = [
            $base . '/' . $language . '/' . $catalog . '.php',
            $base . '/english/' . $catalog . '.php',
        ];

        foreach (array_unique($paths) as $path) {
            if (is_file($path)) {
                include_once $path;

                return true;
            }
        }

        return false;
    }

    /**
     * A label: the consumer's `_CO_<DIRNAME>_<SUFFIX>`, else the package's `_CO_MTOOLS_<SUFFIX>`
     * (its catalog is loaded on demand in the site language), else `$fallback`. Never a fatal
     * error for a constant the consumer did not define, and never the constant's name.
     */
    public static function label(string $dirnameUpper, string $suffix, string $fallback = ''): string
    {
        $consumer = '_CO_' . $dirnameUpper . '_' . $suffix;
        if ('' !== $dirnameUpper && \defined($consumer)) {
            return (string) \constant($consumer);
        }

        $package = '_CO_MTOOLS_' . $suffix;
        if (!\defined($package)) {
            self::load('common', self::siteLanguage());
        }

        return \defined($package) ? (string) \constant($package) : $fallback;
    }

    /** @legacy-global-accessor */
    private static function siteLanguage(): string
    {
        $config = $GLOBALS['xoopsConfig'] ?? [];

        return \is_array($config) ? (string) ($config['language'] ?? 'english') : 'english';
    }
}
