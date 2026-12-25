<?php

declare(strict_types=1);

namespace install;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The installer's Db_manager must reuse one database connection (issue #1773).
 *
 * Runs in separate processes: dbmanager.php loads the real logger and database
 * classes, and needs installer language constants.
 */
#[CoversClass('Db_manager')]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class InstallerDbConnectionReuseTest extends TestCase
{
    private function manager(bool $reachable): \Db_manager
    {
        foreach (['TABLE_CREATED', 'ROWS_INSERTED', 'TABLE_ALTERED', 'TABLE_DROPPED',
                  'TABLE_NOT_CREATED', 'ROWS_FAILED', 'TABLE_NOT_ALTERED', 'TABLE_NOT_DROPPED'] as $name) {
            defined($name) || define($name, '%s %s');
        }
        require_once XOOPS_ROOT_PATH . '/install/class/dbmanager.php';

        $db = new class($reachable) {
            public int $connects = 0;
            public object $conn;

            public function __construct(private readonly bool $reachable)
            {
                $this->conn = (object) ['connect_errno' => 1226, 'connect_error' => 'limit reached'];
            }

            public function connect(bool $selectdb = true): bool
            {
                ++$this->connects;

                return $this->reachable;
            }

            public function prefix(string $table = ''): string
            {
                return 'x_' . $table;
            }

            public function exec(string $sql): bool
            {
                return true;
            }

            public function getInsertId(): int
            {
                return 1;
            }
        };

        $manager     = (new \ReflectionClass(\Db_manager::class))->newInstanceWithoutConstructor();
        $manager->db = $db;

        return $manager;
    }

    #[Test]
    public function manyStatementsShareOneConnection(): void
    {
        $manager = $this->manager(true);
        for ($i = 0; $i < 50; ++$i) {
            $manager->prefix('config');
            $manager->insert('config', 'VALUES (1)');
        }

        self::assertSame(1, $manager->db->connects);
    }

    #[Test]
    public function connectingWithoutADatabaseIsNotReused(): void
    {
        $manager = $this->manager(true);
        $manager->isConnectable();
        $manager->insert('config', 'VALUES (1)');
        $manager->insert('config', 'VALUES (2)');

        self::assertSame(2, $manager->db->connects);
    }

    #[Test]
    public function creatingTheDatabaseIsFollowedByAFreshConnection(): void
    {
        defined('XOOPS_DB_NAME') || define('XOOPS_DB_NAME', 'xoops_test');
        $manager = $this->manager(true);
        $manager->insert('config', 'VALUES (1)');
        $manager->createDB();
        $manager->insert('config', 'VALUES (2)');

        self::assertSame(3, $manager->db->connects);
    }

    #[Test]
    public function aFailedConnectionReportsTheServerReason(): void
    {
        $manager = $this->manager(false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('(1226): limit reached');

        $manager->insert('config', 'VALUES (1)');
    }
}
