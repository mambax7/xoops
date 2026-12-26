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

// The first pages of the installer run before the paths of the site are known.
defined('XOOPS_ROOT_PATH') || defined('XOOPS_INSTALL') || exit('Restricted access');

use Xmf\I18n\Locale\LegacyCodes;
use Xmf\I18n\Locale\LocaleTag;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

/**
 * Language files that return an array instead of calling define().
 *
 *     modules/news/language/german/main.php    define('_MD_NEWS_TITLE', 'Titel');
 *     modules/news/locale/de/main.php          return ['_MD_NEWS_TITLE' => 'Titel'];
 *
 * The translator of XMF reads the arrays itself. This class provides the same texts for
 * code and templates that use constants. Keys that cannot be constants, such as "news.title",
 * and plural forms are only for the translator.
 *
 * A module can have all texts of a language in one file, grouped by the name of the language
 * file. Only modinfo.php stays separate, because its names are needed on every page:
 *
 *     modules/news/locale/de/texts.php         return ['main' => ['_MD_NEWS_TITLE' => 'Titel'], 'admin/edit' => [...]];
 *
 * A single file for the same name comes first. combine() makes the one file for a language pack.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsLanguageCatalogs
{
    /** The file with all texts of a module, except those of modinfo.php. */
    public const COMBINED = 'texts.php';

    /** @var array<string, array<string, array<string, string>>> texts by path of the combined file and language file */
    private static array $combined = [];

    /** @var array<string, array<string, string>> texts by path of the file */
    private static array $files = [];

    /** @var array<string, list<string>> locale folders by language folder */
    private static array $locales = [];

    /**
     * The texts of the array files that belong to a language file.
     *
     * @param string $file     path of the language file, .../language/german/admin/users.php;
     *                         it does not have to exist
     * @param string $language language folder, for example "german"
     *
     * @return array<string, string> text by name of the constant
     */
    public static function texts(string $file, string $language): array
    {
        $file   = str_replace('\\', '/', $file);
        $folder = '/language/' . $language . '/';
        $start  = strrpos($file, $folder);
        if (false === $start) {
            return [];
        }
        $base = substr($file, 0, $start) . '/locale/';
        $name = ltrim(substr($file, $start + strlen($folder)), '/'); // some callers ask for "/admin/images"
        if (!is_dir($base)) {
            return [];
        }
        $texts = [];
        foreach (self::locales($language) as $locale) {
            $texts += self::read($base, $locale . '/' . $name);
            // modinfo.php is needed on every page, so it must not load everything else. The core has single files.
            if ('modinfo.php' !== $name && 1 === preg_match('#/modules/[^/]+/locale/$#D', $base)) {
                $texts += self::combined($base, $locale)[substr($name, 0, -4)] ?? [];
            }
        }

        return $texts;
    }

    /**
     * The content of the one file for the array files of a module.
     *
     * Plural forms are not supported there yet, so a file that has them stays separate.
     *
     * @param string $folder folder with the array files of one language, such as modules/news/locale/de
     *
     * @return array{source: string, files: list<string>} PHP code, and the files that it replaces, relative to the folder
     *
     * @throws RuntimeException if a file does not return an array, or is a link out of the folder
     */
    public static function combine(string $folder): array
    {
        $texts = [];
        $files = [];
        foreach (array_merge(glob($folder . '/*.php') ?: [], glob($folder . '/*/*.php') ?: []) as $path) {
            $name = substr($path, strlen($folder) + 1);
            if (in_array(basename($name), ['index.php', 'modinfo.php', self::COMBINED], true)) {
                continue;
            }
            $real = (string) realpath($path);
            if (!str_starts_with($real, realpath($folder) . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException($name . ' is a link out of the folder.');
            }
            $data = (static fn (string $file): mixed => require $file)($real);
            if (!is_array($data)) {
                throw new RuntimeException($name . ' does not return an array.');
            }
            if ($data === array_filter($data, 'is_string')) {
                $texts[substr($name, 0, -4)] = $data;
                $files[] = $name;
            }
        }
        ksort($texts, SORT_STRING);
        $source = "<?php\n\nreturn [\n";
        foreach ($texts as $name => $data) {
            $source .= '    ' . var_export($name, true) . " => [\n";
            foreach ($data as $key => $text) {
                $source .= '        ' . var_export((string) $key, true) . ' => ' . var_export($text, true) . ",\n";
            }
            $source .= "    ],\n";
        }

        return ['source' => $source . "];\n", 'files' => $files];
    }

    /**
     * Loads one language file in both formats, for code that runs without xoops_loadLanguage(),
     * such as the installer. English supplies what the language does not have.
     *
     * @param string $folder   path of the folder "language" of the core or of a module
     * @param string $name     name of the language file without extension, such as "admin/users"
     * @param string $language language folder, for example "german"
     *
     * @return bool whether the language itself has the file, in either format
     */
    public static function load(string $folder, string $name, string $language): bool
    {
        $valid = 1 === preg_match('/^[A-Za-z0-9_-][A-Za-z0-9_.-]*$/D', $language);
        if (!$valid) {
            $language = 'english';
        }
        $file    = "{$folder}/{$language}/{$name}.php";
        $english = "{$folder}/english/{$name}.php";
        $texts   = self::texts($file, $language);
        $found   = is_file($file);
        if (!$found) {
            $texts += self::texts($english, 'english'); // before the English define() file, as on the pages
        }
        $own = [] !== self::texts($file, $language);
        self::define($texts);
        $previous = null;
        $previous = set_error_handler(
            static function (int $type, string $message, string $source = '', int $line = 0) use ($texts, &$previous): bool {
                if (
                    E_WARNING === $type
                    && 1 === preg_match('/^Constant (\w+) already defined/', $message, $match)
                    && isset($texts[$match[1]])
                ) {
                    return true;
                }

                return null !== $previous && false !== $previous($type, $message, $source, $line);
            },
        );
        try {
            if ($found) {
                include_once $file;
            } elseif (is_file($english)) {
                include_once $english;
            }
        } finally {
            restore_error_handler();
        }
        self::define(self::texts($english, 'english'));

        return $valid && ($found || $own);
    }

    /**
     * Defines the texts that do not exist as constants yet.
     *
     * @param array<string, string> $texts text by name of the constant
     *
     * @return void
     */
    public static function define(array $texts): void
    {
        foreach ($texts as $key => $text) {
            defined($key) || define($key, $text);
        }
    }

    /**
     * Folders in "locale" for a language folder, the most exact one first: pt_BR, pt.
     *
     * @param string $language language folder
     *
     * @return list<string>
     */
    private static function locales(string $language): array
    {
        if (isset(self::$locales[$language])) {
            return self::$locales[$language];
        }
        if (!class_exists(LegacyCodes::class)) {
            return []; // the installer before it knows the path of the libraries
        }
        $tag = LegacyCodes::toTag($language);
        if (null === $tag) {
            // A language that XMF does not know has its tag in the registry.
            $database = $GLOBALS['xoopsDB'] ?? null;
            if (!$database instanceof \XoopsMySQLDatabase) {
                return []; // not remembered: the database can come later in this request
            }
            try {
                $tag = (new LocaleRegistry($database))->byFolder($language)?->tag;
            } catch (\Throwable) {
                $tag = null; // a site must work without the registry
            }
        }
        $locales = null === $tag ? [] : [$tag, (string) LocaleTag::of($tag)?->baseLanguage()];

        return self::$locales[$language] = array_values(array_unique(array_filter(
            $locales,
            static fn (string $locale): bool => 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/D', $locale),
        )));
    }

    /**
     * Reads one array file. A file with an error counts as missing, so that the page falls
     * back to the next language instead of stopping. The same is true for a link that leads out
     * of the folder "locale"; the folder of the module itself can be a link.
     *
     * @param string $base folder "locale" with a slash at the end
     * @param string $name path of the file in this folder
     *
     * @return array<string, string>
     */
    private static function read(string $base, string $name): array
    {
        return self::$files[$base . $name] ??= self::constants(self::loadFile($base, $name));
    }

    /**
     * The language files whose texts are in the one file of a module.
     *
     * @param string $base   folder "locale" of the module, with a slash at the end
     * @param string $locale folder of the language, such as "en_US"
     *
     * @return list<string> names without extension, such as "main" or "admin/edit"
     */
    public static function combinedNames(string $base, string $locale): array
    {
        return array_map(strval(...), array_keys(self::combined(str_replace('\\', '/', $base), $locale)));
    }

    /**
     * Texts of the one file of a module, by language file.
     *
     * @param string $base   folder "locale" with a slash at the end
     * @param string $locale folder of the language
     *
     * @return array<string, array<string, string>>
     */
    private static function combined(string $base, string $locale): array
    {
        return self::$combined[$base . $locale] ??= array_map(
            self::constants(...),
            array_filter(self::loadFile($base, $locale . '/' . self::COMBINED), is_array(...)),
        );
    }

    /**
     * @param string $base folder "locale" with a slash at the end
     * @param string $name path of the file in this folder
     *
     * @return array<mixed>
     */
    private static function loadFile(string $base, string $name): array
    {
        $path = $base . $name;
        $data = [];
        $real = realpath($path);
        $root = realpath(dirname($base)) . DIRECTORY_SEPARATOR . 'locale' . DIRECTORY_SEPARATOR;
        if (false !== $real && is_file($real) && str_starts_with($real, $root)) {
            $level = ob_get_level();
            ob_start();
            try {
                $data = (static fn (string $file): mixed => require $file)($real);
            } catch (\Throwable $exception) {
                trigger_error('Language file ' . basename(dirname($path)) . '/' . basename($path) . ' was skipped: ' . $exception::class . ' in line ' . $exception->getLine(), E_USER_WARNING);
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        }

        return is_array($data) ? $data : [];
    }

    /**
     * The texts that can be constants.
     *
     * @param array<mixed> $data
     *
     * @return array<string, string>
     */
    private static function constants(array $data): array
    {
        return array_filter(
            $data,
            static fn (mixed $text, int|string $key): bool => is_string($text) && 1 === preg_match('/^[A-Za-z_]\w*$/D', (string) $key),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
