<?php
/**
 * Tests for repeating a failed step of the installer
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Test
 * @package   installer
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace install;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A failed step cleans up what it has done itself, so that it can be repeated.
 *
 * Runs in separate processes: dbmanager.php loads the real logger and database
 * classes, and needs installer language constants.
 */
#[CoversClass('Db_manager')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class InstallerFailedStepTest extends TestCase
{
    /**
     * @param list<string> $refused statements that the server refuses
     * @param list<string> $filled  names of the tables that have rows
     */
    private function manager(array $refused = [], array $filled = []): \Db_manager
    {
        foreach (['TABLE_CREATED', 'ROWS_INSERTED', 'TABLE_ALTERED', 'TABLE_DROPPED',
                  'TABLE_NOT_CREATED', 'ROWS_FAILED', 'TABLE_NOT_ALTERED', 'TABLE_NOT_DROPPED'] as $name) {
            defined($name) || define($name, str_starts_with($name, 'ROWS_') ? '%s %s' : '%s');
        }
        require_once XOOPS_ROOT_PATH . '/install/class/dbmanager.php';

        $manager     = (new \ReflectionClass(\Db_manager::class))->newInstanceWithoutConstructor();
        $manager->db = new class($refused, $filled) {
            /** @var list<string> */
            public array $statements = [];
            public object $conn;

            public function __construct(private readonly array $refused, private readonly array $filled)
            {
                $this->conn = new \stdClass();
            }

            public function connect(bool $selectdb = true): bool
            {
                return true;
            }

            public function prefix(string $table = ''): string
            {
                return 'x_' . $table;
            }

            public function query(string $sql): string
            {
                return $sql;
            }

            public function isResultSet(mixed $result): bool
            {
                return !in_array($result, $this->refused, true);
            }

            public function getRowsNum(string $result): int
            {
                return in_array(explode(' ', $result)[3], $this->filled, true) ? 1 : 0;
            }

            public function exec(string $sql): bool
            {
                $this->statements[] = $sql;

                return !in_array($sql, $this->refused, true);
            }

            public function error(): string
            {
                return "Duplicate entry '<" . count($this->statements) . ">' for key 'PRIMARY'";
            }

            public function getInsertId(): int
            {
                return count($this->statements);
            }
        };

        return $manager;
    }

    #[Test]
    public function onlyTablesCreatedByThisStepAreDropped(): void
    {
        $manager           = $this->manager();
        $manager->s_tables = ['create' => ['x_users' => 1, 'x_groups' => 1], 'insert' => ['x_config' => 3]];
        $manager->f_tables = ['create' => ['x_ranks' => 1]];

        self::assertTrue($manager->dropCreatedTables());
        self::assertSame(
            ['SET FOREIGN_KEY_CHECKS = 0', 'DROP TABLE x_users', 'DROP TABLE x_groups', 'SET FOREIGN_KEY_CHECKS = 1'],
            $manager->db->statements
        );
        self::assertSame([], $manager->s_tables['create']);
    }

    #[Test]
    public function theTablesOfTheStructureFileAreEmptied(): void
    {
        $manager = $this->manager();
        $file    = XOOPS_ROOT_PATH . '/install/sql/mysql.structure.sql';

        self::assertTrue($manager->emptyTables($file));

        $expected = [];
        foreach (explode("\n", (string) file_get_contents($file)) as $line) {
            if (0 === stripos(trim($line), 'CREATE TABLE ')) {
                $expected[] = 'TRUNCATE TABLE x_' . trim(explode(' ', trim($line))[2], '`(');
            }
        }
        self::assertContains('TRUNCATE TABLE x_users', $expected);
        self::assertSame(
            ['SET FOREIGN_KEY_CHECKS = 0', ...$expected, 'SET FOREIGN_KEY_CHECKS = 1'],
            $manager->db->statements
        );
    }

    #[Test]
    public function aTableThatStaysFullIsReported(): void
    {
        $manager = $this->manager(['TRUNCATE TABLE x_users']);

        self::assertFalse($manager->emptyTables(XOOPS_ROOT_PATH . '/install/sql/mysql.structure.sql'));
        self::assertSame(['drop' => ['x_users' => 1]], $manager->f_tables);
        self::assertStringContainsString('x_users <code>Duplicate entry', $manager->report(), 'with the error of the database');
        self::assertSame('SET FOREIGN_KEY_CHECKS = 1', end($manager->db->statements), 'the check of foreign keys is on again');
    }

    #[Test]
    public function oneRowInAnyTableIsNoticed(): void
    {
        $file = XOOPS_ROOT_PATH . '/install/sql/mysql.structure.sql';

        self::assertTrue($this->manager()->tablesAreEmpty($file));
        $manager = $this->manager([], ['x_ranks']);
        self::assertFalse($manager->tablesAreEmpty($file));
        self::assertSame(['insert' => ['x_ranks' => 1]], $manager->f_tables, 'the report names the table');
        self::assertFalse($this->manager(['SELECT 1 FROM x_ranks LIMIT 1'])->tablesAreEmpty($file), 'a missing table');
        self::assertFalse($this->manager()->tablesAreEmpty(XOOPS_ROOT_PATH . '/install/sql/no-such-file.sql'));
    }

    #[Test]
    public function theReportShowsTheFirstErrorOfATable(): void
    {
        $manager = $this->manager(['INSERT INTO x_configoption VALUES (36)', 'INSERT INTO x_configoption VALUES (37)']);

        self::assertSame(1, $manager->insert('configoption', 'VALUES (35)'));
        self::assertFalse($manager->insert('configoption', 'VALUES (36)'));
        self::assertFalse($manager->insert('configoption', 'VALUES (37)'));

        $report = $manager->report();
        self::assertStringContainsString("2 x_configoption <code>Duplicate entry &#039;&lt;2&gt;&#039; for key &#039;PRIMARY&#039;</code></li>", $report);
        self::assertSame(1, substr_count($report, '<code>'), 'only for the table that failed, and only once');
    }

    #[Test]
    public function aMissingStructureFileIsReported(): void
    {
        $manager = $this->manager();

        self::assertFalse($manager->emptyTables(XOOPS_ROOT_PATH . '/install/sql/no-such-file.sql'));
        self::assertSame([], $manager->db->statements);
    }
}
