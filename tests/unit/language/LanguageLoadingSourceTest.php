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

namespace language;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The core loads its language files through xoops_loadLanguage(), so the fallback to
 * English and everything else the loader does is the same for every text. Texts inside
 * a script are escaped, because a quote in a translation would end the string.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversNothing]
final class LanguageLoadingSourceTest extends TestCase
{
    /** These files return a list, fill a variable or hold a class; they define no texts. */
    private const DATA_FILES = ['backend.php', 'localsupport.php', 'phpmailer.php', 'xoopsmailerlocal.php'];

    /** Older modules set variables in these files, so they are included in the global scope. */
    private const GLOBAL_SCOPE = ['include/common.php includes main.php', 'include/cp_header.php includes admin.php'];

    /** @return iterable<string, string> path below htdocs => content */
    private static function files(string $extensions): iterable
    {
        $root  = str_replace('\\', '/', (string) realpath(XOOPS_ROOT_PATH));
        $files = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::UNIX_PATHS),
            static fn (\SplFileInfo $file): bool => !in_array($file->getFilename(), ['xoops_lib', 'install', 'tests', 'uploads'], true),
        ));
        foreach ($files as $file) {
            if (1 === preg_match('/\.(' . $extensions . ')$/', $file->getFilename())) {
                yield substr($file->getPathname(), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }

    #[Test]
    public function coreFilesDoNotIncludeLanguageFilesDirectly(): void
    {
        $found = [];
        foreach (self::files('php') as $path => $source) {
            preg_match_all('~language/\'\s*\.[^;]*\[\'language\'\]\s*\.\s*\'/([\w./-]+\.php)\'~', $source, $matches);
            foreach (array_diff($matches[1], self::DATA_FILES) as $file) {
                $found[] = $path . ' includes ' . $file;
            }
        }

        self::assertSame([], array_values(array_diff($found, self::GLOBAL_SCOPE)), 'Use xoops_loadLanguage() instead.');
        self::assertSame([], array_values(array_diff(self::GLOBAL_SCOPE, $found)), 'This exception is no longer needed.');
    }

    #[Test]
    public function textsInScriptsAreEscaped(): void
    {
        $scripts = 0;
        $found   = [];
        foreach (self::files('tpl|html') as $path => $source) {
            preg_match_all('~<script\b(?![^>]*\btype\s*=\s*["\']text/(?:template|html|x-))[^>]*>(.*?)</script>~is', $source, $matches);
            foreach ($matches[1] as $script) {
                ++$scripts;
                if (1 === preg_match('/<\{\$smarty\.const\.\w+(?![^}]*\|\s*escape:\s*[\'\"]javascript[\'\"])[^}]*\}>/', $script, $match)) {
                    $found[] = $path . ' prints ' . $match[0];
                }
            }
        }

        self::assertGreaterThan(0, $scripts);
        self::assertSame([], $found, "Add |escape:'javascript'.");
    }
}
