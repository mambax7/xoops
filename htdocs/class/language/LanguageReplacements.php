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
use Xmf\I18n\Parser\LegacyDefineParser;
use Xmf\I18n\Xoops\Catalog\DbOverrideProvider;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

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

    /** @var array<string, string> locale tag by language folder */
    private static array $tags = [];

    /** @var list<bool> whether the matching begin() installed an error handler */
    private static array $open = [];

    /**
     * Defines the replacements of a language file that is about to be loaded, and then the
     * texts of the array files that belong to it.
     *
     * @param string       $name     name of the language file without extension, such as "user" or "admin/users"
     * @param string       $dirname  module dirname, or an empty string for the core
     * @param string       $language language folder
     * @param list<string> $files    the language file and its English original; only their keys are defined.
     *                               They do not have to exist.
     *
     * @return void
     */
    public static function begin(string $name, string $dirname, string $language, array $files): void
    {
        require_once __DIR__ . '/LanguageCatalogs.php';
        $files    = array_values(array_unique($files));
        $catalog  = \XoopsLanguageCatalogs::texts($files[0] ?? '', $language);
        $arrays   = [$catalog, \XoopsLanguageCatalogs::texts($files[1] ?? '', 'english')];
        $original = $arrays[0] + $arrays[1];
        if (!is_file($files[0] ?? '')) {
            $catalog = $original; // English arrays come after a translated file, but before an English one
        }
        $texts = self::texts($name, $dirname, $language);
        if ([] !== $texts) {
            $source = '';
            foreach ($files as $file) {
                $source .= is_file($file) ? (string) file_get_contents($file) : '';
            }
            $texts = self::fitting(
                array_filter($texts, static fn (string $key): bool => isset($original[$key]) || self::defines($source, $key), ARRAY_FILTER_USE_KEY),
                $files,
                $arrays,
            );
        }
        $texts += $catalog;
        \XoopsLanguageCatalogs::define($texts);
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
        $name = ltrim($name, '/'); // some callers write "/admin/images"
        try {
            $tag      = self::tag($database, $language);
            $provider = self::$providers[$tag] ??= new DbOverrideProvider($database, $tag);
            $texts    = $provider->forDomain($dirname, $name);
            if ('' === $dirname && 'global' === $name) {
                $texts += $provider->forDomain('', 'core'); // the name XMF uses for the same file
            }
        } catch (\Throwable) {
            return []; // a site must work without its replacements
        }

        return array_map(self::plain(...), array_filter(
            $texts,
            static fn (string $key): bool => 1 === preg_match('/^[A-Za-z_]\w*$/D', $key) && !in_array($key, self::TECHNICAL, true),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * A replacement as plain text that is safe wherever a page prints the constant.
     *
     * Many pages print constants inside HTML attributes and scripts without escaping them,
     * because language files come from the site owner. A replacement comes from a form, so it
     * must not contain a character that ends such a string: straight quotes become typographic
     * ones, also when they are written as entities, a backslash becomes a similar sign, and a
     * line break becomes a space. An attribute can also be printed without quotes, so the equals
     * sign after a word becomes a similar sign too, except inside a web address.
     *
     * @param string $text saved replacement
     *
     * @return string
     */
    public static function plain(string $text): string
    {
        $text = (string) preg_replace(['/&(?:quot|#0*34|#x0*22);?/i', '/&(?:apos|#0*39|#x0*27);?/i'], ['"', "'"], $text);
        $text = preg_replace('/(^|[\s(\[])"/u', '$1' . "\u{201C}", $text) ?? $text;
        $text = (string) preg_replace('/[ \t]*[\r\n]+[ \t]*/', ' ', trim($text));
        $text = (string) preg_replace('~(^|[\s/])([^\s/=?&#]+\s*)=~', '$1$2' . "\u{FF1D}", $text);

        return strtr($text, ['"' => "\u{201D}", "'" => "\u{2019}", '\\' => "\u{2216}"]);
    }

    /**
     * Whether a language file defines a constant.
     *
     * @param string $source PHP code of the language file
     * @param string $key    name of the constant
     *
     * @return bool
     */
    public static function defines(string $source, string $key): bool
    {
        return 1 === preg_match('/\bdefine\s*\(\s*([\'"])' . preg_quote($key, '/') . '\1/', $source);
    }

    /**
     * Whether a replacement can take the values that the original text takes.
     *
     * sprintf() stops the page with an error if a text asks for more values than it gets,
     * for a value of another type, or contains a placeholder that PHP does not know.
     *
     * @param string|null $original    text of the language file; null if the file calculates it
     * @param string      $replacement new text
     *
     * @return bool
     */
    public static function placeholdersFit(?string $original, string $replacement): bool
    {
        $old = self::format($original ?? '');
        $new = self::format($replacement);
        if ([] === $old['values'] && !$old['escaped']) {
            return [] === $new['values']; // the original is not a text for sprintf()
        }
        if ($new['invalid'] && !$old['invalid']) {
            return false;
        }
        foreach ($new['values'] as $position => $type) {
            $expected = $old['values'][$position] ?? null;
            // Every value can be shown as text, but a text is no number.
            if ($type !== $expected && !('text' === $type && 'number' === $expected)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Reads a text the way sprintf() does, without formatting it.
     *
     * @param string $text text with or without placeholders
     *
     * @return array{values: array<int, string>, escaped: bool, invalid: bool} type of each value
     *         by position, whether "%%" occurs, and whether a percent sign is no usable placeholder
     */
    private static function format(string $text): array
    {
        $values  = [];
        $escaped = false;
        $invalid = false;
        $next    = 1;
        preg_match_all(
            '/%(?:%|(?:(\d+)\$)?((?:[-+ 0]|\'.)*)(\*(?:\d+\$)?|\d+)?(?:\.(\*(?:\d+\$)?|\d+)?)?([bcdeEfFgGhHosuxX])|)/s',
            $text,
            $found,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
        );
        foreach ($found as $match) {
            if ('%%' === $match[0]) {
                $escaped = true;
                continue;
            }
            // "50% discount" is a sentence, although PHP reads "% d" as a placeholder.
            if (null === ($match[5] ?? null) || str_contains((string) $match[2], ' ')) {
                $invalid = true;
                continue;
            }
            foreach ([$match[3], $match[4]] as $size) {
                if (null !== $size && '*' === $size[0]) {
                    $values['*' === $size ? $next++ : (int) substr($size, 1, -1)] = 'width';
                } elseif (strlen((string) $size) > 3) {
                    $invalid = true; // a line of thousands of characters
                }
            }
            $position = null === $match[1] ? $next++ : (int) $match[1];
            $invalid  = $invalid || 0 === $position;
            $values[$position] ??= 's' === $match[5] ? 'text' : 'number';
        }

        return ['values' => $values, 'escaped' => $escaped, 'invalid' => $invalid];
    }

    /**
     * Drops the replacements that no longer fit, for example after an update of the language pack.
     *
     * @param array<string, string>       $texts  text by key
     * @param list<string>                $files  language files, the most important one first
     * @param list<array<string, string>> $arrays texts of the array file that belongs to each language file
     *
     * @return array<string, string>
     */
    private static function fitting(array $texts, array $files, array $arrays): array
    {
        $originals = null;
        foreach ($texts as $key => $text) {
            if (!str_contains($text, '%')) {
                continue;
            }
            if (null === $originals) {
                $originals = [];
                foreach ($files as $index => $file) {
                    $originals += $arrays[$index] ?? [];
                    foreach (is_file($file) ? (new LegacyDefineParser())->parseFile($file) : [] as $entry) {
                        $originals[$entry->key] ??= $entry->value;
                    }
                }
            }
            if (!self::placeholdersFit($originals[$key] ?? null, $text)) {
                unset($texts[$key]);
            }
        }

        return $texts;
    }

    /**
     * Locale tag of a language folder, the one that System > Languages saves replacements under.
     *
     * @param \XoopsMySQLDatabase $database connection of the site
     * @param string              $language language folder
     *
     * @return string
     */
    private static function tag(\XoopsMySQLDatabase $database, string $language): string
    {
        // Only a folder that XMF does not know can have a tag of its own in the registry.
        return self::$tags[$language] ??= LegacyCodes::toTag($language)
            ?? (new LocaleRegistry($database))->byFolder($language)?->tag
            ?? LegacyCodes::syntheticTag($language);
    }
}
