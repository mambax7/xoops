<?php

declare(strict_types=1);

namespace language;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/language/LanguageFolder.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageStatus.php';

/**
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class LanguageFolderTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/xoops-folder-' . bin2hex(random_bytes(6));
        $this->write('site/modules/guard/mytrustdirname.php', "<?php\n\$mytrustdirname = 'protector';\n");
        $this->write('site/modules/guard/language/english/index.php', "<?php\n");
        $this->write('site/modules/news/language/english/modinfo.php', "<?php\ndefine('_MI_NEWS_NAME', 'News');\n");
        $prefix = "<?php\n\$constpref = '_MI_' . strtoupper(\$mydirname);\nif (!defined(\$constpref . '_LOADED')) {\n    define(\$constpref . '_LOADED', 1);\n";
        $this->write('lib/modules/protector/language/english/modinfo.php', $prefix . "    define(\$constpref . '_NAME', 'Protector');\n    define(\$constpref . \"_DESC\", 'Protects %s');\n}\n");
        $this->write('lib/modules/protector/language/german/modinfo.php', $prefix . "    define(\$constpref . '_DESC', 'Schützt %s');\n}\n");
    }

    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    #[Test]
    public function theTrustPathIsUsedOnlyForModulesThatNameIt(): void
    {
        $base = fn (string $dirname): string => \XoopsLanguageFolder::base($dirname, $this->root . '/site', $this->root . '/lib');

        self::assertSame($this->root . '/site/', $base(''));
        self::assertSame($this->root . '/site/modules/news/', $base('news'));
        self::assertSame($this->root . '/lib/modules/protector/', $base('guard'));
        self::assertSame($this->root . '/site/modules/protector/', $base('protector'), 'not installed under this name');
    }

    #[Test]
    public function aNameThatLeavesTheTrustPathIsRefused(): void
    {
        $this->write('site/modules/bad/mytrustdirname.php', "<?php\n\$mytrustdirname = '../protector';\n");
        $this->write('site/modules/none/mytrustdirname.php', "<?php\n\$mytrustdirname = 'missing';\n");

        foreach (['bad', 'none', '../guard', ''] as $dirname) {
            self::assertSame('', \XoopsLanguageFolder::trusted($dirname, $this->root . '/site', $this->root . '/lib'), $dirname);
        }
    }

    #[Test]
    public function aModuleWithItsNamesInTheUsualPlaceIsReadFromThere(): void
    {
        $this->write('site/modules/both/mytrustdirname.php', "<?php\n\$mytrustdirname = 'protector';\n");
        $this->write('site/modules/both/language/english/modinfo.php', "<?php\ndefine('_MI_BOTH_NAME', 'Both');\n");

        self::assertSame('', \XoopsLanguageFolder::trusted('both', $this->root . '/site', $this->root . '/lib'));
    }

    #[Test]
    public function constantsWithTheDirnameInTheirNameAreFound(): void
    {
        $file = $this->root . '/lib/modules/protector/language/english/modinfo.php';

        self::assertSame(['_MI_GUARD_NAME' => 'Protector', '_MI_GUARD_DESC' => 'Protects %s'], array_filter(\XoopsLanguageFolder::texts($file, 'guard'), 'is_string'));
        self::assertTrue(\XoopsLanguageReplacements::defines(\XoopsLanguageFolder::source($file, 'guard'), '_MI_GUARD_NAME'));
        self::assertSame([], \XoopsLanguageFolder::texts($this->root . '/missing.php', 'guard'));
    }

    #[Test]
    public function protectorOfXoopsCanBeTranslated(): void
    {
        $status = new \XoopsLanguageStatus(XOOPS_ROOT_PATH, 'german', 'de', ['protector' => ['modinfo' => ['_MI_PROTECTOR_NAME' => 'Wächter']]]);

        self::assertSame(['admin', 'main', 'modinfo'], $status->files('protector'));
        self::assertGreaterThan(130, $status->counts('protector')['total']);
        $rows = array_column($status->rows('protector', 'modinfo'), null, 'key');
        self::assertSame('Protector', $rows['_MI_PROTECTOR_NAME']['english']);
        self::assertSame('Wächter', $rows['_MI_PROTECTOR_NAME']['replacement']);
        self::assertTrue($rows['_MI_PROTECTOR_NAME']['editable']);
        self::assertArrayNotHasKey('_MI_PROTECTOR_LOADED', $rows);
    }

    private function write(string $path, string $code): void
    {
        $file = $this->root . '/' . $path;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, $code);
    }
}
