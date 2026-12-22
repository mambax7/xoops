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

namespace include_;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * xoops_getActiveModules() keeps a cached active-module list only if it names the System
 * module, the rule XoopsPreload::setPreloads() applies; any other entry is rebuilt from
 * the database through xoops_setActiveModules().
 *
 * @category  Test
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class ActiveModulesCacheTest extends TestCase
{
    private static int $copies = 0;
    private ?ActiveModulesTestDatabase $database = null;
    private mixed $savedDatabase = null;
    private mixed $savedEntry = false;

    protected function setUp(): void
    {
        \xoops_load('XoopsCache');
        $this->savedEntry    = \XoopsCache::read('system_modules_active');
        $this->savedDatabase = \xoops_getHandler('module')->db;
    }

    protected function tearDown(): void
    {
        \xoops_getHandler('module')->db = $this->savedDatabase;
        \XoopsCache::delete('system_modules_active');
        if (false !== $this->savedEntry) {
            \XoopsCache::write('system_modules_active', $this->savedEntry);
        }
    }

    /**
     * Entries that do not name the System module, exactly.
     *
     * @return array<string, array{mixed}>
     */
    public static function cachedEntryWithoutSystemProvider(): array
    {
        return [
            'other modules only'     => [['pm', 'profile']],
            'damaged system name'    => [['system/', 'pm']],
            'system in another case' => [['System', 'pm']],
            'empty list'             => [[]],
            'not a list'             => ['system'],
        ];
    }

    #[Test]
    #[DataProvider('cachedEntryWithoutSystemProvider')]
    public function aCachedEntryWithoutSystemIsRebuiltFromTheDatabase(mixed $cached): void
    {
        \XoopsCache::write('system_modules_active', $cached);
        $getActiveModules = $this->declareFunctions(['system', 'pm']);

        $this->assertSame(['system', 'pm'], $getActiveModules());
        $this->assertSame(['system', 'pm'], \XoopsCache::read('system_modules_active'));
        $this->assertSame(1, $this->database->queries);
    }

    #[Test]
    public function aCachedListWithSystemIsKeptWithoutReadingTheDatabase(): void
    {
        \XoopsCache::write('system_modules_active', ['system', 'profile']);
        $getActiveModules = $this->declareFunctions(['system', 'pm']);

        $this->assertSame(['system', 'profile'], $getActiveModules());
        $this->assertSame(['system', 'profile'], \XoopsCache::read('system_modules_active'));
        $this->assertSame(0, $this->database->queries);
    }

    #[Test]
    public function aMissingEntryIsRebuiltFromTheDatabase(): void
    {
        \XoopsCache::delete('system_modules_active');
        $getActiveModules = $this->declareFunctions(['system', 'pm']);

        $this->assertSame(['system', 'pm'], $getActiveModules());
        $this->assertSame(['system', 'pm'], \XoopsCache::read('system_modules_active'));
        $this->assertSame(1, $this->database->queries);
    }

    /**
     * The list is read once per request, whatever the database holds.
     */
    #[Test]
    public function theListIsReadOncePerRequestEvenWithoutSystemInTheDatabase(): void
    {
        \XoopsCache::write('system_modules_active', ['pm']);
        $getActiveModules = $this->declareFunctions(['pm']);

        $this->assertSame(['pm'], $getActiveModules());
        $this->assertSame(['pm'], $getActiveModules());
        $this->assertSame(1, $this->database->queries);
    }

    /**
     * Declare a fresh copy of the shipped xoops_getActiveModules() and xoops_setActiveModules().
     *
     * include/functions.php cannot load beside tests/bootstrap.php (both declare
     * xoops_getHandler()), and xoops_getActiveModules() keeps its list in a static, so each
     * test gets its own copy, under a numbered name, reading a database that holds $dirnames.
     *
     * @param list<string> $dirnames the active modules in the database
     *
     * @return callable(): mixed the copy of xoops_getActiveModules()
     */
    private function declareFunctions(array $dirnames): callable
    {
        $this->database = new ActiveModulesTestDatabase($dirnames);
        \xoops_getHandler('module')->db = $this->database;

        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/functions.php');
        $code   = '';
        foreach (['xoops_getActiveModules', 'xoops_setActiveModules'] as $name) {
            $start = strpos($source, 'function ' . $name . '()');
            $this->assertNotFalse($start);
            $end = strpos($source, "\n}\n", $start);
            $this->assertNotFalse($end);
            $code .= substr($source, $start, $end + 2 - $start) . "\n";
        }
        $copy = ++self::$copies;
        // Only the shipped source, sliced above and renamed, is evaluated.
        eval(str_replace(
            ['xoops_getActiveModules(', 'xoops_setActiveModules('],
            ['xoops_getActiveModules_under_test' . $copy . '(', 'xoops_setActiveModules_under_test' . $copy . '('],
            $code
        ));

        return 'xoops_getActiveModules_under_test' . $copy;
    }
}

/**
 * The unit suite's stub database, answering the module handler's query with active modules.
 */
final class ActiveModulesTestDatabase extends \XoopsTestStubDatabase
{
    public int $queries = 0;
    /** @var list<array<string, mixed>> */
    private array $rows = [];

    /**
     * @param list<string> $dirnames
     */
    public function __construct(private readonly array $dirnames)
    {
        parent::__construct();
    }

    public function query(string $sql, ?int $limit = null, ?int $start = null)
    {
        ++$this->queries;
        $this->rows = [];
        foreach ($this->dirnames as $i => $dirname) {
            $this->rows[] = ['mid' => $i + 1, 'dirname' => $dirname, 'isactive' => 1];
        }

        return $this;
    }

    public function isResultSet($result)
    {
        return $result === $this;
    }

    public function fetchArray($result)
    {
        return array_shift($this->rows) ?? false;
    }
}
