<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\I18n\Parser\LegacyDefineParser;

require_once __DIR__ . '/LanguageCatalogs.php';

/**
 * Knows where a module has its language files, and reads them without running them.
 *
 * Most modules have them in modules/<dirname>/language. A module such as Protector has only small
 * files there. Its mytrustdirname.php names the folder in the trust path (xoops_lib) with the rest:
 *
 *     modules/protector/mytrustdirname.php     $mytrustdirname = 'protector';
 *     xoops_lib/modules/protector/language
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsLanguageFolder
{
    /** @var array<string, string> folder in the trust path by folder of the module */
    private static array $trusted = [];

    /**
     * The folders of a module that can contain "language" and "locale", the most important one first.
     *
     * @param string      $dirname   module dirname, or an empty string for the core
     * @param string|null $rootPath  path of the site; null for this one
     * @param string|null $trustPath path of xoops_lib; null for the one of this site
     *
     * @return list<string> paths with a slash at the end
     */
    public static function bases(string $dirname, ?string $rootPath = null, ?string $trustPath = null): array
    {
        $root = rtrim($rootPath ?? XOOPS_ROOT_PATH, '/\\') . '/';
        if ('' === $dirname) {
            return [$root];
        }
        $trusted = self::trusted($dirname, $rootPath, $trustPath);

        return array_merge([$root . 'modules/' . $dirname . '/'], '' === $trusted ? [] : [$trusted . '/']);
    }

    /**
     * The path of a language file. A file in the folder of the module comes before the one in
     * xoops_lib: with it, a site has its own texts.
     *
     * @param string      $dirname   module dirname, or an empty string for the core
     * @param string      $language  language folder, such as "german"
     * @param string      $name      name of the language file without extension, such as "admin/users"
     * @param string|null $rootPath  path of the site; null for this one
     * @param string|null $trustPath path of xoops_lib; null for the one of this site
     *
     * @return string path; the file does not have to exist, its texts can also be in an array file
     */
    public static function file(string $dirname, string $language, string $name, ?string $rootPath = null, ?string $trustPath = null): string
    {
        $paths = array_map(static fn (string $base): string => $base . 'language/' . $language . '/' . $name . '.php', self::bases($dirname, $rootPath, $trustPath));
        if (1 === count($paths) || is_file($paths[0]) || [] !== XoopsLanguageCatalogs::texts($paths[0], $language)) {
            return $paths[0];
        }

        return $paths[1];
    }

    /**
     * The folder in the trust path that a module names in its mytrustdirname.php.
     *
     * @param string      $dirname   module dirname
     * @param string|null $rootPath  path of the site; null for this one
     * @param string|null $trustPath path of xoops_lib; null for the one of this site
     *
     * @return string path without a slash at the end; empty for every other module
     */
    public static function trusted(string $dirname, ?string $rootPath = null, ?string $trustPath = null): string
    {
        $trustPath ??= defined('XOOPS_TRUST_PATH') ? (string) XOOPS_TRUST_PATH : '';
        if ('' === $trustPath || 1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $dirname)) {
            return '';
        }
        $folder = rtrim($rootPath ?? XOOPS_ROOT_PATH, '/\\') . '/modules/' . $dirname;

        return self::$trusted[$folder . '|' . $trustPath] ??= self::find($folder, rtrim($trustPath, '/\\'));
    }

    private static function find(string $folder, string $trustPath): string
    {
        $file = $folder . '/mytrustdirname.php';
        if (!is_file($file) || 1 !== preg_match('/^\s*\$mytrustdirname\s*=\s*([\'"])([A-Za-z0-9_-]+)\1\s*;/m', (string) file_get_contents($file), $match)) {
            return '';
        }
        $trusted = $trustPath . '/modules/' . $match[2];

        return is_dir($trusted . '/language/english') || is_dir($trusted . '/locale/en_US') || is_dir($trusted . '/locale/en') ? $trusted : '';
    }

    /**
     * The code of a language file, with the names of its constants written out.
     *
     * A module that can be installed under several names builds them from its dirname:
     * $constpref = '_MI_' . strtoupper($mydirname); define($constpref . '_NAME', 'Protector');
     *
     * @param string $path    path of the language file
     * @param string $dirname module dirname, or an empty string for the core
     *
     * @return string PHP code to read, not to run; empty without a file
     */
    public static function source(string $path, string $dirname): string
    {
        $code = is_file($path) ? (string) file_get_contents($path) : '';
        if ('' === $dirname || 1 !== preg_match('/\$constpref\s*=\s*([\'"])(_[A-Z]+_)\1\s*\.\s*strtoupper\s*\(\s*\$mydirname\s*\)\s*;/', $code, $match)) {
            return $code;
        }

        return (string) preg_replace('/\$constpref\s*\.\s*([\'"])(?=\w+\1)/', '$1' . $match[2] . strtoupper($dirname), $code);
    }

    /**
     * The texts that a language file defines.
     *
     * @param string $path    path of the language file
     * @param string $dirname module dirname, or an empty string for the core
     *
     * @return array<string, string> text by name of the constant, the first one of each name
     */
    public static function texts(string $path, string $dirname): array
    {
        $texts = [];
        foreach ((new LegacyDefineParser())->parseString(self::source($path, $dirname)) as $entry) {
            $texts[$entry->key] ??= $entry->value;
        }

        return $texts;
    }
}
