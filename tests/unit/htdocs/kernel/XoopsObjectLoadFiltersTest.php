<?php
/**
 * XoopsObject::loadFilters() checks each name of the active-module list before it builds an include path from it.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   kernel
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use XoopsCache;
use XoopsObject;

/**
 * loadFilters() includes modules/<name>/filter/<class>.<method>.php for every name in the
 * active-module list. A name such as ../uploads/x would include a PHP file from outside
 * the modules folder, so a name that is not a module folder name is skipped, by the rule
 * the preload loader applies to the same list (XoopsPreload::moduleDirectory()); the
 * other names' filters still load.
 *
 * Each test plants one filter file in a real module folder and one under uploads/, and
 * reads which of them loadFilters() included.
 */
#[CoversClass(XoopsObject::class)]
final class XoopsObjectLoadFiltersTest extends TestCase
{
    private const METHOD = 's06bprobe';

    /** @var string module folder name made for this test */
    private string $module;

    /** @var string[] fixture folders to remove, deepest first */
    private array $folders = [];

    /** @var string[] links made by a test, removed before the folders */
    private array $links = [];

    /** @var mixed cache entry that existed before the test */
    private $savedCache = false;

    /** @var mixed logger that existed before the test */
    private $savedLogger;

    protected function setUp(): void
    {
        $this->module      = 'lftest' . bin2hex(random_bytes(4));
        $this->savedCache  = XoopsCache::read('system_modules_active');
        $this->savedLogger = $GLOBALS['xoopsLogger'] ?? null;
        // loadFilters() reports its own deprecation to the logger.
        $GLOBALS['xoopsLogger'] = new class {
            public function addDeprecated($message): void {}
        };
        $GLOBALS['loadFiltersTestLoaded'] = [];
        $this->plant(XOOPS_ROOT_PATH . '/modules/' . $this->module, 'module');
        $this->plant(XOOPS_ROOT_PATH . '/uploads/' . $this->module, 'outside');
    }

    protected function tearDown(): void
    {
        // A link is removed itself, never followed, before the folders that hold it.
        foreach ($this->links as $link) {
            @rmdir($link) || @unlink($link);
        }
        foreach ($this->folders as $folder) {
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir($folder);
        }
        XoopsCache::delete('system_modules_active');
        if ($this->savedCache) {
            XoopsCache::write('system_modules_active', $this->savedCache);
        }
        $GLOBALS['xoopsLogger'] = $this->savedLogger;
        unset($GLOBALS['loadFiltersTestLoaded']);
    }

    /** A filter file for XoopsObject that records its label when it is included. */
    private function plant(string $folder, string $label): void
    {
        mkdir($folder . '/filter', 0777, true);
        array_push($this->folders, $folder, $folder . '/filter');
        rsort($this->folders); // a folder's filter/ sorts before the folder itself
        file_put_contents(
            $folder . '/filter/XoopsObject.' . self::METHOD . '.php',
            '<?php $GLOBALS[\'loadFiltersTestLoaded\'][] = ' . var_export($label, true) . ';'
        );
    }

    /** @return string[] labels of the filter files loadFilters() included for this cached list */
    private function loadedFor($cached): array
    {
        XoopsCache::write('system_modules_active', $cached);
        (new XoopsObject())->loadFilters(self::METHOD);

        return $GLOBALS['loadFiltersTestLoaded'];
    }

    #[Test]
    public function filterOfAnActiveModuleIsLoaded(): void
    {
        $this->assertSame(['module'], $this->loadedFor(['system', $this->module]));
    }

    /**
     * @return array<string, array{0: string}> the damaged entry, with {module} for the test's
     *                                          folder name and {root} for XOOPS_ROOT_PATH
     */
    public static function damagedEntries(): array
    {
        return [
            'traversal'        => ['../uploads/{module}'],
            'backslashes'      => ['..\\uploads\\{module}'],
            'absolute path'    => ['{root}/uploads/{module}'],
            'trailing newline' => ["{module}\n"],
        ];
    }

    #[Test]
    #[DataProvider('damagedEntries')]
    public function damagedEntryIsSkippedAndTheOtherFiltersLoad(string $entry): void
    {
        $entry = str_replace(['{module}', '{root}'], [$this->module, XOOPS_ROOT_PATH], $entry);

        $this->assertSame(['module'], $this->loadedFor(['system', $entry, $this->module]));
    }

    /**
     * A module whose filter/ folder is a link to a folder outside modules/ passes the
     * name check, so the folder and the file are resolved too, as the preload loader
     * resolves preloads/ and each preload file. A directory junction stands in for the
     * link on Windows, where a symbolic link needs a privilege.
     */
    #[Test]
    public function filterFolderLinkedOutsideTheModuleIsNotLoaded(): void
    {
        $linked = $this->module . 'dl';
        mkdir(XOOPS_ROOT_PATH . '/modules/' . $linked);
        $this->folders[] = XOOPS_ROOT_PATH . '/modules/' . $linked;
        $this->link(XOOPS_ROOT_PATH . '/uploads/' . $this->module . '/filter', XOOPS_ROOT_PATH . '/modules/' . $linked . '/filter', true);

        $this->assertSame(['module'], $this->loadedFor(['system', $linked, $this->module]));
    }

    /** A filter file that is itself a link to a PHP file outside modules/ is not loaded. */
    #[Test]
    public function filterFileLinkedOutsideTheModuleIsNotLoaded(): void
    {
        $linked = $this->module . 'fl';
        mkdir(XOOPS_ROOT_PATH . '/modules/' . $linked . '/filter', 0777, true);
        array_push($this->folders, XOOPS_ROOT_PATH . '/modules/' . $linked, XOOPS_ROOT_PATH . '/modules/' . $linked . '/filter');
        rsort($this->folders);
        $this->link(
            XOOPS_ROOT_PATH . '/uploads/' . $this->module . '/filter/XoopsObject.' . self::METHOD . '.php',
            XOOPS_ROOT_PATH . '/modules/' . $linked . '/filter/XoopsObject.' . self::METHOD . '.php',
            false
        );

        $this->assertSame(['module'], $this->loadedFor(['system', $linked, $this->module]));
    }

    /** Makes $link point at $target, or skips the test where this system cannot. */
    private function link(string $target, string $link, bool $directory): void
    {
        if (@symlink($target, $link)) {
            $this->links[] = $link;

            return;
        }
        if ($directory && PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $link)) . ' ' . escapeshellarg(str_replace('/', '\\', $target)) . ' 2>NUL', $output, $exit);
            if ($exit === 0 && is_dir($link)) {
                $this->links[] = $link;

                return;
            }
        }
        $this->markTestSkipped('A link cannot be created here (on Windows a symbolic link needs a privilege or developer mode).');
    }

    #[Test]
    public function listWithoutTheSystemModuleLoadsItsFilters(): void
    {
        $this->assertSame(['module'], $this->loadedFor([$this->module]));
    }

    #[Test]
    public function cachedValueThatIsNotAListLoadsNoFilterAndRaisesNoWarning(): void
    {
        $raised = [];
        set_error_handler(static function (int $level, string $message) use (&$raised): bool {
            $raised[] = $message;

            return true;
        });
        try {
            $loaded = $this->loadedFor($this->module);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $loaded);
        $this->assertSame([], $raised);
    }
}
