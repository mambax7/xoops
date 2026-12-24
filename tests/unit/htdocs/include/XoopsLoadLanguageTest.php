<?php
/**
 * Tests for xoops_loadLanguage() in include/functions.php
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.5
 */

declare(strict_types=1);

namespace Tests\Unit\Include;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The test bootstrap stubs xoops_loadLanguage(), so the real function is read from
 * include/functions.php, renamed and evaluated: the test runs against the code on disk.
 * $GLOBALS['xoops']->path() points into a throwaway fixture tree, so no real language
 * file is included.
 */
final class XoopsLoadLanguageTest extends TestCase
{
    private string $root = '';

    private mixed $savedXoops = null;

    private mixed $savedConfig = null;

    /** The function under test, renamed; evaluated once per source version. */
    private static function fn(): string
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/functions.php');
        $start  = strpos($source, 'function xoops_loadLanguage(');
        self::assertNotFalse($start, 'xoops_loadLanguage() not found');
        // The body ends at the first line that is a bare closing brace after the signature.
        self::assertSame(1, preg_match('/\R\}\R/', $source, $m, PREG_OFFSET_CAPTURE, $start));
        $body = substr($source, $start, $m[0][1] + strlen($m[0][0]) - $start);
        $name = 'xoops_loadLanguage_test_' . md5($body);
        if (!function_exists($name)) {
            // eval() of core's own include/functions.php from this working tree (trusted
            // source, never request data): the only way to run the real function next to
            // the bootstrap stub of the same name.
            eval(str_replace('function xoops_loadLanguage(', 'function ' . $name . '(', $body));
        }

        return $name;
    }

    private static function load(mixed ...$args): mixed
    {
        return (self::fn())(...$args);
    }

    private function put(string $relative, string $content): void
    {
        $path = $this->root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/xll_' . bin2hex(random_bytes(6));
        $this->put('language/english/greet.php', "<?php return 'en-greet';");
        $this->put('language/french/greet.php', "<?php return 'fr-greet';");
        $this->put('language/english/only_en.php', "<?php return 'en-only';");
        $this->put('language/english/admin/menus.php', "<?php return 'en-admin-menus';");
        $this->put('modules/demo/language/english/modinfo.php', "<?php return 'demo-modinfo';");
        $this->put('secret.php', "<?php return 'OUTSIDE';");

        $this->savedXoops  = $GLOBALS['xoops'] ?? null;
        $this->savedConfig = $GLOBALS['xoopsConfig'] ?? null;
        $root              = $this->root;
        $GLOBALS['xoops']  = new class ($root) {
            public function __construct(private string $root)
            {
            }

            public function path(string $relPath): string
            {
                return $this->root . '/' . ltrim($relPath, '/');
            }
        };
        $GLOBALS['xoopsConfig'] = ['language' => 'french'];
    }

    protected function tearDown(): void
    {
        $GLOBALS['xoops']       = $this->savedXoops;
        $GLOBALS['xoopsConfig'] = $this->savedConfig;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    // ---------------------------------------------------------------- unchanged behavior

    #[Test]
    public function theSiteLanguageFileIsIncluded(): void
    {
        self::assertSame('fr-greet', self::load('greet'));
    }

    #[Test]
    public function anExplicitLanguageWins(): void
    {
        self::assertSame('en-greet', self::load('greet', '', 'english'));
    }

    #[Test]
    public function aMissingTranslationFallsBackToEnglish(): void
    {
        self::assertSame('en-only', self::load('only_en'));
        $this->put('language/english/only_en2.php', "<?php return 'en-only-2';");
        self::assertSame('en-only-2', self::load('only_en2', '', 'nosuchlang'));
    }

    #[Test]
    public function aMissingFileIsFalse(): void
    {
        self::assertFalse(self::load('nosuchfile'));
        self::assertFalse(self::load('nosuchfile', 'demo'));
    }

    #[Test]
    public function anEmptyNameIsFalse(): void
    {
        self::assertFalse(self::load(''));
        self::assertFalse(self::load('0'));
        self::assertFalse(self::load(null));
    }

    #[Test]
    public function aModuleDomainReadsTheModuleFolder(): void
    {
        self::assertSame('demo-modinfo', self::load('modinfo', 'demo'));
    }

    #[Test]
    public function globalIsTheCoreFolder(): void
    {
        self::assertSame('fr-greet', self::load('greet', 'global'));
    }

    #[Test]
    public function subFoldersAndALeadingSlashWork(): void
    {
        self::assertSame('en-admin-menus', self::load('admin/menus'));
        $this->put('language/english/admin/images.php', "<?php return 'en-admin-images';");
        self::assertSame('en-admin-images', self::load('/admin/images'));
    }

    #[Test]
    public function aSecondLoadIsIncludeOnce(): void
    {
        self::assertSame('fr-greet', self::load('greet'));
        self::assertTrue(self::load('greet'));
    }

    #[Test]
    public function anInvalidLanguageNameFallsBackToEnglish(): void
    {
        self::assertSame('en-greet', self::load('greet', '', '../nowhere'));
    }

    #[Test]
    public function aLanguageNameWithDotsAndDashesIsAccepted(): void
    {
        $this->put('language/pt-br.utf8/greet4.php', "<?php return 'pt-greet4';");
        self::assertSame('pt-greet4', self::load('greet4', '', 'pt-br.utf8'));
    }

    // ---------------------------------------------------------------- files that return an array

    /** A key that no other test defines: constants live as long as the process. */
    private static function key(): string
    {
        return '_XLL_' . strtoupper(bin2hex(random_bytes(6)));
    }

    #[Test]
    public function anArrayFileDefinesItsTextsAsConstants(): void
    {
        [$a, $b] = [self::key(), self::key()];
        $this->put('modules/news/locale/fr/main.php', "<?php return ['$a' => 'Titre', '$b' => 'L\\'auteur'];");

        self::assertTrue(self::load('main', 'news'));
        self::assertSame(['Titre', "L'auteur"], [constant($a), constant($b)]);
    }

    #[Test]
    public function aSubFolderOfTheCoreCanHaveArrayFiles(): void
    {
        $a = self::key();
        $this->put('locale/fr/admin/users.php', "<?php return ['$a' => 'Membres'];");

        self::assertTrue(self::load('/admin/users'));
        self::assertSame('Membres', constant($a));
    }

    #[Test]
    public function missingTextsComeFromEnglishInBothFormats(): void
    {
        [$a, $b, $c] = [self::key(), self::key(), self::key()];
        $this->put('modules/news/locale/fr/main.php', "<?php return ['$a' => 'fr'];");
        $this->put('modules/news/locale/en_US/main.php', "<?php return ['$a' => 'en', '$b' => 'en array'];");
        $this->put('modules/news/language/english/main.php', "<?php define('$a', 'old'); define('$b', 'old'); define('$c', 'en define');");
        $warnings = [];
        set_error_handler(static function (int $type, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            self::load('main', 'news');
        } finally {
            restore_error_handler();
        }

        self::assertSame(['fr', 'en array', 'en define'], [constant($a), constant($b), constant($c)]);
        self::assertSame([], $warnings);
    }

    #[Test]
    public function aTranslationWithDefineComesBeforeEnglishArrays(): void
    {
        [$a, $b] = [self::key(), self::key()];
        $this->put('modules/news/language/french/main.php', "<?php define('$a', 'fr');");
        $this->put('modules/news/locale/en/main.php', "<?php return ['$a' => 'en', '$b' => 'en'];");

        self::load('main', 'news');
        self::assertSame(['fr', 'en'], [constant($a), constant($b)]);
    }

    #[Test]
    public function aRegionReadsItsLanguageToo(): void
    {
        [$a, $b] = [self::key(), self::key()];
        $this->put('modules/news/locale/pt_BR/main.php', "<?php return ['$a' => 'br'];");
        $this->put('modules/news/locale/pt/main.php', "<?php return ['$a' => 'pt', '$b' => 'pt'];");

        self::load('main', 'news', 'portuguesebr');
        self::assertSame(['br', 'pt'], [constant($a), constant($b)]);
    }

    #[Test]
    public function aBrokenArrayFileFallsBackToEnglish(): void
    {
        $a = self::key();
        $this->put('modules/news/locale/fr/main.php', "<?php echo 'noise'; no_such_debug_function(); return ['$a' => 'fr'];");
        $this->put('modules/news/language/english/main.php', "<?php define('$a', 'en');");
        $warnings = [];
        set_error_handler(static function (int $type, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        ob_start();
        try {
            self::load('main', 'news');
        } finally {
            $output = ob_get_clean();
            restore_error_handler();
        }

        self::assertSame('en', constant($a));
        self::assertSame('', $output);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('fr/main.php was skipped', $warnings[0]);
    }

    #[Test]
    public function keysThatCannotBeConstantsAndPluralFormsAreLeftToTheTranslator(): void
    {
        [$a, $b] = [self::key(), self::key()];
        $this->put('modules/news/locale/fr/main.php', "<?php return ['news.title' => 'x', '$a' => ['one' => '1', 'other' => 'n'], 5 => 'y', '$b' => 'z'];");
        $this->put('modules/news/locale/fr/other.php', "<?php return ['news.title' => 'x'];");

        self::assertTrue(self::load('main', 'news'));
        self::assertSame([false, false, 'z'], [defined($a), defined('news.title'), constant($b)]);
        self::assertFalse(self::load('other', 'news'), 'the file has no text for a constant');
    }

    #[Test]
    public function oneFileCanHaveAllTextsOfAModule(): void
    {
        [$a, $b, $c, $d, $e] = [self::key(), self::key(), self::key(), self::key(), self::key()];
        $this->put('modules/news/locale/fr/texts.php', "<?php return ['main' => ['$a' => 'one file', '$b' => 'one file'], 'admin/edit' => ['$c' => 'edit'], 'modinfo' => ['$e' => 'x']];");
        $this->put('locale/fr/texts.php', "<?php return ['main' => ['$e' => 'x']];");
        $this->put('modules/news/locale/fr/main.php', "<?php return ['$a' => 'single file'];");
        $this->put('modules/news/language/english/main.php', "<?php define('$b', 'en'); define('$d', 'en');");

        self::assertNotFalse(self::load('main', 'news'));
        self::assertSame(['single file', 'one file', 'en'], [constant($a), constant($b), constant($d)]);
        self::assertFalse(defined($c), 'only the group of the requested file');
        self::assertTrue(self::load('admin/edit', 'news'));
        self::assertSame('edit', constant($c));
        self::assertFalse(self::load('modinfo', 'news'), 'modinfo.php stays separate');
        self::assertFalse(self::load('main'), 'the core has single files');
        self::assertFalse(defined($e));
    }

    #[Test]
    public function theOneFileIsMadeFromTheSmallFiles(): void
    {
        [$a, $b] = [self::key(), self::key()];
        $this->put('modules/news/locale/fr/main.php', "<?php return ['$a' => 'L\\'été \\\\ \$x'];");
        $this->put('modules/news/locale/fr/admin/edit.php', "<?php return ['$b' => \"a\\nb\"];");
        $this->put('modules/news/locale/fr/modinfo.php', "<?php return ['x' => 'y'];");
        $this->put('modules/news/locale/fr/index.php', '<?php');
        $this->put('modules/news/locale/fr/plural.php', "<?php return ['n' => ['one' => '1', 'other' => 'n']];");
        $folder = $this->root . '/modules/news/locale/fr';

        $result = \XoopsLanguageCatalogs::combine($folder);
        self::assertSame(['main.php', 'admin/edit.php'], $result['files']);
        $this->put('modules/news/locale/fr/texts.php', $result['source']);
        self::assertSame(['admin/edit' => [$b => "a\nb"], 'main' => [$a => "L'été \\ \$x"]], require $folder . '/texts.php');
    }

    #[Test]
    public function codeWithoutTheLoaderGetsBothFormats(): void
    {
        [$a, $b, $c] = [self::key(), self::key(), self::key()];
        $this->put('modules/news/locale/fr/modinfo.php', "<?php return ['$a' => 'fr array'];");
        $this->put('modules/news/language/english/modinfo.php', "<?php define('$a', 'en'); define('$b', 'en file');");
        $this->put('modules/news/locale/en_US/modinfo.php', "<?php return ['$c' => 'en array'];");
        $d = self::key();
        $this->put('modules/news/language/english/blocks.php', "<?php define('$d', 'en file');");
        $this->put('modules/news/locale/en_US/blocks.php', "<?php return ['$d' => 'en array first'];");
        $folder   = $this->root . '/modules/news/language';
        $warnings = [];
        set_error_handler(static function (int $type, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        try {
            self::assertTrue(\XoopsLanguageCatalogs::load($folder, 'modinfo', 'french'));
            self::assertFalse(\XoopsLanguageCatalogs::load($folder, 'blocks', 'french'), 'only English has this file');
            self::assertFalse(\XoopsLanguageCatalogs::load($folder, 'blocks', '../french'));
        } finally {
            restore_error_handler();
        }

        self::assertSame(['fr array', 'en file', 'en array', 'en array first'], [constant($a), constant($b), constant($c), constant($d)]);
        self::assertSame([], $warnings);
    }

    #[Test]
    public function aLinkOutOfTheLocaleFolderIsNotFollowed(): void
    {
        $a = self::key();
        $this->put('elsewhere/main.php', "<?php return ['$a' => 'outside'];");
        mkdir($this->root . '/modules/news/locale', 0777, true);
        $link = $this->root . '/modules/news/locale/fr';
        if (!function_exists('symlink') || !@symlink($this->root . '/elsewhere', $link)) {
            self::markTestSkipped('symlink() is not available');
        }
        try {
            self::assertFalse(self::load('main', 'news'));
            self::assertFalse(defined($a));
        } finally {
            '\\' === DIRECTORY_SEPARATOR ? rmdir($link) : unlink($link);
        }
    }

    // ---------------------------------------------------------------- arguments that are not plain names

    #[Test]
    public function aNameCannotLeaveTheLanguageFolder(): void
    {
        self::assertFalse(self::load('../../secret'));
        self::assertFalse(self::load('admin/../../../secret'));
        self::assertFalse(self::load('..\\..\\secret'));
    }

    #[Test]
    public function aDomainCannotLeaveTheModulesFolder(): void
    {
        $this->put('language/english/x.php', "<?php return 'core-x';");
        self::assertFalse(self::load('x', '..'));
        self::assertFalse(self::load('x', '../modules/demo'));
        self::assertFalse(self::load('modinfo', 'demo/'));
    }

    /** The site language is set from outside core (a wizard, a language-switching module). */
    #[Test]
    public function aSiteLanguageCannotLeaveTheLanguageFolder(): void
    {
        $this->put('hidden/modinfo.php', "<?php return 'OUTSIDE';");
        $this->put('hidden/greet2.php', "<?php return 'OUTSIDE';");
        $this->put('language/english/greet2.php', "<?php return 'en-greet2';");
        $GLOBALS['xoopsConfig']['language'] = '../../../hidden';

        self::assertSame('demo-modinfo', self::load('modinfo', 'demo'));
        $GLOBALS['xoopsConfig']['language'] = '../hidden';
        self::assertSame('en-greet2', self::load('greet2'));
    }

    /** A caller passes a language it read from the request as the third argument. */
    #[Test]
    public function anExplicitLanguageCannotLeaveTheLanguageFolder(): void
    {
        $this->put('hidden/greet3.php', "<?php return 'OUTSIDE';");
        $this->put('hidden/modinfo.php', "<?php return 'OUTSIDE';");
        $this->put('language/english/greet3.php', "<?php return 'en-greet3';");

        self::assertSame('en-greet3', self::load('greet3', '', '../hidden'));
        self::assertSame('demo-modinfo', self::load('modinfo', 'demo', '../../../hidden'));
    }

    #[Test]
    public function aNulByteInTheName(): void
    {
        self::assertFalse(self::load("greet\0.txt"));
    }
}
