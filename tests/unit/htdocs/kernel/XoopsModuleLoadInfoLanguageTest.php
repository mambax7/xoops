<?php
/**
 * Tests for the module language file that XoopsModule::loadInfo() includes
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

namespace kernel;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/logger/xoopslogger.php';
require_once XOOPS_ROOT_PATH . '/kernel/object.php';
require_once XOOPS_ROOT_PATH . '/kernel/module.php';

/**
 * loadInfo() includes modules/<dirname>/language/<site language>/modinfo.php before the
 * manifest. $GLOBALS['xoops']->path() points into a throwaway fixture tree; each fixture
 * file records which copy was included. loadInfo() caches per dirname, so every test uses
 * a fresh module folder.
 */
final class XoopsModuleLoadInfoLanguageTest extends TestCase
{
    private string $root = '';

    private string $dirname = '';

    private mixed $savedXoops = null;

    private mixed $savedConfig = null;

    private function put(string $relative, string $content): void
    {
        $path = $this->root . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function loadedWith(string $language): ?string
    {
        $GLOBALS['xoopsConfig']['language'] = $language;
        unset($GLOBALS['xoops_test_modinfo_loaded']);
        $module = new \XoopsModule();
        self::assertTrue($module->loadInfo($this->dirname, false));
        self::assertSame($this->dirname, $module->getInfo('name'));

        return $GLOBALS['xoops_test_modinfo_loaded'] ?? null;
    }

    protected function setUp(): void
    {
        $this->root    = sys_get_temp_dir() . '/xmli_' . bin2hex(random_bytes(6));
        $this->dirname = 'langdemo' . bin2hex(random_bytes(4));
        $mod           = 'modules/' . $this->dirname;
        $this->put($mod . '/xoops_version.php', '<?php $modversion = ["name" => "' . $this->dirname . '", "dirname" => "' . $this->dirname . '"];');
        $this->put($mod . '/language/english/modinfo.php', "<?php \$GLOBALS['xoops_test_modinfo_loaded'] = 'english';");
        $this->put($mod . '/language/french/modinfo.php', "<?php \$GLOBALS['xoops_test_modinfo_loaded'] = 'french';");
        $this->put('hidden/modinfo.php', "<?php \$GLOBALS['xoops_test_modinfo_loaded'] = 'OUTSIDE';");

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
        $GLOBALS['xoopsConfig'] = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['xoops_test_modinfo_loaded']);
        $GLOBALS['xoops']       = $this->savedXoops;
        $GLOBALS['xoopsConfig'] = $this->savedConfig;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    #[Test]
    public function theSiteLanguageCopyIsIncluded(): void
    {
        self::assertSame('french', $this->loadedWith('french'));
    }

    #[Test]
    public function aMissingTranslationFallsBackToEnglish(): void
    {
        self::assertSame('english', $this->loadedWith('german'));
    }

    /** The site language is set from outside core (a wizard, a language-switching module). */
    #[Test]
    public function aSiteLanguageThatIsNotAPlainNameReadsEnglish(): void
    {
        self::assertSame('english', $this->loadedWith('../../../hidden'));
    }

    #[Test]
    public function aBackslashPathLanguageReadsEnglish(): void
    {
        self::assertSame('english', $this->loadedWith('..\\..\\..\\hidden'));
    }

    #[Test]
    public function aDotOnlyLanguageReadsEnglish(): void
    {
        self::assertSame('english', $this->loadedWith('..'));
    }

    #[Test]
    public function variablesOfAManifestDoNotChangeTheModule(): void
    {
        $this->put('modules/' . $this->dirname . '/xoops_version.php', '<?php $modversion = ["name" => $dirname, "dirname" => $dirname, "site" => $xoopsConfig["sitename"]]; $dirname = "system"; $file = $modVersions = $verbose = "changed";');
        $GLOBALS['xoopsConfig'] = ['language' => 'english', 'sitename' => 'My site'];

        foreach (['first', 'from the cache'] as $time) {
            $module = new \XoopsModule();
            self::assertTrue($module->loadInfo($this->dirname, false));
            self::assertSame([$this->dirname, $this->dirname, 'My site'], [$module->getInfo('dirname'), $module->getInfo('name'), $module->getInfo('site')], $time);
        }
    }

    #[Test]
    public function aManifestWithoutModversionGivesAnEmptyModule(): void
    {
        $this->put('modules/' . $this->dirname . '/xoops_version.php', '<?php $modversion = "broken";');
        $GLOBALS['xoopsConfig'] = ['language' => 'english'];
        $module = new \XoopsModule();

        self::assertTrue($module->loadInfo($this->dirname, false));
        self::assertSame(['dirname' => $this->dirname], $module->getInfo());
    }

    /** Protector has no language folder of its own: its xoops_version.php loads the texts. */
    #[Test]
    public function aNameThatOnlyTheManifestCanTranslateIsShown(): void
    {
        $key = '_MI_' . strtoupper($this->dirname) . '_NAME';
        $this->put('modules/' . $this->dirname . '/xoops_version.php', "<?php defined('$key') || define('$key', 'Guard'); \$modversion = ['name' => $key, 'dirname' => '" . $this->dirname . "'];");
        $GLOBALS['xoopsConfig']['language'] = 'english';
        $module = new \XoopsModule();
        $module->setVar('dirname', $this->dirname);
        $module->setVar('name', $key);

        self::assertSame('Guard', $module->getVar('name', 'n'));
        self::assertSame($key, $module->rawName('n'), 'the stored key stays');
    }
}
