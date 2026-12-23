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

use Xmf\I18n\Locale\LegacyCodes;
use Xmf\I18n\Xoops\Catalog\DbOverrideProvider;

/**
 * Applies the text replacements of System > Languages to texts from language constants.
 *
 * A constant keeps its first value. So the replacements of a language file are defined
 * right before the file is loaded, and the "already defined" warnings that the file then
 * causes for exactly these texts are dropped. Every begin() needs one end():
 *
 *     XoopsLanguageReplacements::begin('user', '', 'german', [$file, $englishFile]);
 *     try {
 *         include_once $file;
 *     } finally {
 *         XoopsLanguageReplacements::end();
 *     }
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsLanguageReplacements
{
    /** Values for programs, not for readers. */
    private const TECHNICAL = ['_CHARSET', '_LANGCODE'];

    /** @var array<string, DbOverrideProvider> provider by locale tag */
    private static array $providers = [];

    /** @var list<bool> whether the matching begin() installed an error handler */
    private static array $open = [];

    /**
     * Defines the replacements of a language file that is about to be loaded.
     *
     * @param string       $name     name of the language file without extension, such as "user" or "admin/users"
     * @param string       $dirname  module dirname, or an empty string for the core
     * @param string       $language language folder
     * @param list<string> $files    the language file and its English original; only their keys are defined
     *
     * @return void
     */
    public static function begin(string $name, string $dirname, string $language, array $files): void
    {
        $texts = self::texts($name, $dirname, $language);
        if ([] !== $texts) {
            $source = '';
            foreach (array_unique($files) as $file) {
                $source .= is_file($file) ? (string) file_get_contents($file) : '';
            }
            $texts = array_filter(
                $texts,
                static fn (string $key): bool => 1 === preg_match('/([\'"])' . $key . '\1/', $source),
                ARRAY_FILTER_USE_KEY,
            );
        }
        foreach ($texts as $key => $text) {
            defined($key) || define($key, $text);
        }
        self::$open[] = [] !== $texts;
        if ([] === $texts) {
            return;
        }
        $previous = null;
        $previous = set_error_handler(
            static function (int $type, string $message, string $file = '', int $line = 0) use ($texts, &$previous): bool {
                if (E_WARNING === $type
                    && 1 === preg_match('/^Constant (\w+) already defined/', $message, $match)
                    && isset($texts[$match[1]])) {
                    return true;
                }

                return null !== $previous && false !== $previous($type, $message, $file, $line);
            },
        );
    }

    /**
     * Ends the last begin().
     *
     * @return void
     */
    public static function end(): void
    {
        if (true === array_pop(self::$open)) {
            restore_error_handler();
        }
    }

    /**
     * The saved replacements of one language file that can be constants.
     *
     * @param string $name     name of the language file without extension
     * @param string $dirname  module dirname, or an empty string for the core
     * @param string $language language folder
     *
     * @return array<string, string> text by key; empty without a database or replacements
     */
    public static function texts(string $name, string $dirname, string $language): array
    {
        $database = $GLOBALS['xoopsDB'] ?? null;
        // An older XMF may still be installed while the files of an update are copied.
        if (!$database instanceof \XoopsMySQLDatabase || !method_exists(DbOverrideProvider::class, 'forDomain')) {
            return [];
        }
        try {
            $tag      = LegacyCodes::toTag($language) ?? LegacyCodes::syntheticTag($language);
            $provider = self::$providers[$tag] ??= new DbOverrideProvider($database, $tag);
            $texts    = $provider->forDomain($dirname, $name);
            if ('' === $dirname && 'global' === $name) {
                $texts += $provider->forDomain('', 'core'); // the name XMF uses for the same file
            }
        } catch (\Throwable) {
            return []; // a site must work without its replacements
        }

        return array_filter(
            $texts,
            static fn (string $key): bool => 1 === preg_match('/^[A-Za-z_]\w*$/D', $key) && !in_array($key, self::TECHNICAL, true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Whether a replacement can take the values that the original text takes.
     *
     * sprintf() stops the page with an error if a text asks for more values than it gets,
     * or contains a placeholder that PHP does not know.
     *
     * @param string $original    text of the language file
     * @param string $replacement new text
     *
     * @return bool
     */
    public static function placeholdersFit(string $original, string $replacement): bool
    {
        if (1 !== preg_match('/%(?:\d+\$)?[-+]?0?\d*(?:\.\d+)?[bcdeEfFgGosuxX]/', $original)) {
            return true; // not a text for sprintf()
        }
        for ($count = 1; $count <= 20; ++$count) {
            if (self::formats($original, $count)) {
                return self::formats($replacement, $count);
            }
        }

        return true; // the percent signs of the original are no placeholders
    }

    private static function formats(string $text, int $count): bool
    {
        try {
            vsprintf($text, array_fill(0, $count, 1));

            return true;
        } catch (\ValueError) {
            return false;
        }
    }
}
