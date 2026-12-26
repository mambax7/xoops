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

use Xmf\I18n\Locale\LocaleTag;

require_once __DIR__ . '/LanguageCatalogs.php';
require_once __DIR__ . '/LanguageFolder.php';
require_once __DIR__ . '/LanguageReplacements.php';

/**
 * Compares the texts of a language with the English ones.
 *
 * A text is missing, translated, or outdated: the English text has changed since it was
 * translated. A language pack can tell this with a file "sources.json" in its locale folder,
 * such as modules/news/locale/de/sources.json. It has the fingerprint of the English text
 * that was translated, by language file and constant:
 *
 *     {"main": {"_MD_NEWS_TITLE": "0f3b..."}}
 *
 * Without this file, nothing is reported as outdated.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsLanguageStatus
{
    public const MISSING    = 'missing';
    public const OUTDATED   = 'outdated';
    public const TRANSLATED = 'translated';

    /** @var array<string, array<string, array<string, string>>> fingerprints by folder, file and constant */
    private array $sources = [];

    /**
     * @param string                                             $rootPath     path of the site
     * @param string                                             $folder       language folder, such as "german"
     * @param string                                             $tag          locale tag, such as "de"
     * @param array<string, array<string, array<string, string>>> $replacements texts of this site by module
     *                                                                         dirname, language file and constant
     */
    public function __construct(
        private readonly string $rootPath,
        private readonly string $folder,
        private readonly string $tag,
        private readonly array $replacements = [],
    ) {
    }

    /**
     * Fingerprint of an English text. Case, spaces and punctuation do not count, so a new comma
     * does not make every translation outdated. Placeholders do count.
     *
     * @param string $text English text
     *
     * @return string
     */
    public static function fingerprint(string $text): string
    {
        $parts = preg_split('/(%%|%(?:\d+\$)?[-+0]*\d*(?:\.\d+)?[bcdeEfFgGhHosuxX]|\{[A-Za-z0-9_.]+\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $plain = '';
        foreach ($parts as $index => $part) {
            $plain .= 1 === $index % 2
                ? ' ' . $part . ' '
                : (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($part, 'UTF-8'));
        }

        return substr(hash('sha256', '' === trim($plain) ? $text : $plain), 0, 16);
    }

    /**
     * The language files of the core or of a module that have English texts.
     *
     * @param string $dirname module dirname, or an empty string for the core
     *
     * @return list<string> names without extension, such as "admin/users"
     */
    public function files(string $dirname): array
    {
        $names = [];
        foreach (['language/english', 'locale/en_US', 'locale/en'] as $folder) {
            foreach (XoopsLanguageFolder::bases($dirname, $this->rootPath) as $base) {
                $path  = $base . $folder . '/';
                $found = array_map(static fn (string $file): string => substr($file, strlen($path), -4), array_merge(glob($path . '*.php') ?: [], glob($path . '*/*.php') ?: []));
                if ('' !== $dirname && str_starts_with($folder, 'locale/')) {
                    // A module can have the texts of all files in one, such as locale/en_US/texts.php.
                    $found = array_merge($found, XoopsLanguageCatalogs::combinedNames($base . 'locale/', basename($folder)));
                }
                foreach ($found as $name) {
                    // The same names that a replacement can have.
                    if ('index' !== basename($name) && 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]*(?:\/[A-Za-z0-9_-]+)?$/D', $name) && strlen($name) <= 32) {
                        $names[$name] = $name;
                    }
                }
            }
        }
        sort($names, SORT_STRING);

        return array_values(array_filter($names, fn (string $name): bool => [] !== $this->english($dirname, $name)));
    }

    /**
     * The texts of one language file, next to each other.
     *
     * @param string $dirname module dirname, or an empty string for the core
     * @param string $name    name of the language file without extension
     *
     * @return list<array{file: string, key: string, english: string, text: string|null, replacement: string|null, status: string, editable: bool}>
     */
    public function rows(string $dirname, string $name): array
    {
        $texts        = $this->texts($dirname, $name, $this->folder);
        $sources      = $this->sources($dirname)[$name] ?? [];
        $replacements = $this->replacements[$dirname][$name] ?? [];
        if ('' === $dirname && 'global' === $name) {
            $replacements += $this->replacements['']['core'] ?? []; // the name XMF uses for the same file
        }
        $rows = [];
        foreach ($this->english($dirname, $name) as $key => $english) {
            $text   = $texts[$key] ?? null;
            $status = self::TRANSLATED;
            // A replacement whose placeholders no longer fit is not used on the pages.
            if (
                !isset($replacements[$key])
                || (str_contains($replacements[$key], '%') && !XoopsLanguageReplacements::placeholdersFit($text ?? $english, $replacements[$key]))
            ) {
                if (null === $text) {
                    $status = self::MISSING;
                } elseif (isset($sources[$key]) && self::fingerprint($english) !== $sources[$key]) {
                    $status = self::OUTDATED;
                }
            }
            $rows[] = [
                'file'        => $name,
                'key'         => $key,
                'english'     => $english,
                'text'        => $text,
                'replacement' => $replacements[$key] ?? null,
                'status'      => $status,
                // A replacement is plain text: it cannot contain HTML or a backslash.
                'editable'    => 1 !== preg_match('/[<>\\\\]/', $english),
            ];
        }

        return $rows;
    }

    /**
     * Number of texts by status.
     *
     * @param string $dirname module dirname, or an empty string for the core
     *
     * @return array{total: int, missing: int, outdated: int, translated: int, percent: int}
     */
    public function counts(string $dirname): array
    {
        $counts = ['total' => 0, self::MISSING => 0, self::OUTDATED => 0, self::TRANSLATED => 0, 'percent' => 100];
        foreach ($this->files($dirname) as $name) {
            foreach ($this->rows($dirname, $name) as $row) {
                ++$counts['total'];
                ++$counts[$row['status']];
            }
        }
        if ($counts['total'] > 0) {
            // Rounded down: 100% means that nothing is missing or outdated.
            $counts['percent'] = intdiv(100 * $counts[self::TRANSLATED], $counts['total']);
        }

        return $counts;
    }

    /** @var array<string, array<string, string>> English texts by path */
    private array $english = [];

    /** @return array<string, string> */
    private function english(string $dirname, string $name): array
    {
        return $this->english[$dirname . ':' . $name] ??= array_diff_key(
            $this->texts($dirname, $name, 'english'),
            array_flip(XoopsLanguageReplacements::TECHNICAL),
        );
    }

    /**
     * Texts of the array file and of the define() file. The array comes first, as on the pages.
     *
     * @return array<string, string>
     */
    private function texts(string $dirname, string $name, string $folder): array
    {
        $path  = XoopsLanguageFolder::file($dirname, $folder, $name, $this->rootPath);
        $texts = XoopsLanguageCatalogs::texts($path, $folder);
        if (is_file($path)) {
            try {
                $texts += XoopsLanguageFolder::texts($path, $dirname);
            } catch (\Throwable) {
                // A file that cannot be read has no texts to show.
            }
        }

        return $texts;
    }

    /** @return array<string, array<string, string>> fingerprints by language file and constant */
    private function sources(string $dirname): array
    {
        if (isset($this->sources[$dirname])) {
            return $this->sources[$dirname];
        }
        $this->sources[$dirname] = [];
        foreach (XoopsLanguageFolder::bases($dirname, $this->rootPath) as $base) { // the list of the site comes first
            foreach (array_unique(array_filter([$this->tag, (string) LocaleTag::of($this->tag)?->baseLanguage()])) as $tag) {
                $path = $base . 'locale/' . $tag . '/sources.json';
                if (!is_file($path) || filesize($path) > 4 * 1024 * 1024) {
                    continue;
                }
                $data = json_decode((string) file_get_contents($path), true, 8);
                foreach (is_array($data) ? $data : [] as $name => $keys) {
                    if (is_string($name) && is_array($keys)) {
                        $this->sources[$dirname][$name] = ($this->sources[$dirname][$name] ?? []) + array_filter($keys, 'is_string');
                    }
                }
            }
        }

        return $this->sources[$dirname];
    }
}
