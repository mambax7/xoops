<?php
/**
 * Tests for the database connection of the installer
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
            /** @var list<bool> for each connection, whether it selected the database */
            public array $connects = [];
            public object $conn;

            public function __construct(private readonly bool $reachable)
            {
                $this->conn = new \stdClass();
            }

            public function connect(bool $selectdb = true): bool
            {
                $this->connects[] = $selectdb;
                $this->conn       = (object) ['connect_errno' => 1226, 'connect_error' => 'limit reached'];

                return $this->reachable;
            }

            public function prefix(string $table = ''): string
            {
                return 'x_' . $table;
            }

            public function exec(string $sql): bool
            {
                return $this->reachable ?: throw new \LogicException('statement on a refused connection');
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

        self::assertSame([true], $manager->db->connects);
    }

    #[Test]
    public function connectingWithoutADatabaseIsNotReused(): void
    {
        $manager = $this->manager(true);
        $manager->insert('config', 'VALUES (1)');
        $manager->isConnectable();
        $manager->insert('config', 'VALUES (2)');
        $manager->insert('config', 'VALUES (3)');

        self::assertSame([true, false, true], $manager->db->connects);
    }

    #[Test]
    public function creatingTheDatabaseIsFollowedByAFreshConnection(): void
    {
        defined('XOOPS_DB_NAME') || define('XOOPS_DB_NAME', 'xoops_test');
        $manager = $this->manager(true);
        $manager->insert('config', 'VALUES (1)');
        self::assertTrue($manager->createDB());
        $manager->insert('config', 'VALUES (2)');

        self::assertSame([true, false, true], $manager->db->connects);
    }

    #[Test]
    public function aConnectionReplacedByAnotherManagerIsNotReused(): void
    {
        $first      = $this->manager(true);
        $second     = $this->manager(true);
        $second->db = $first->db;
        $first->insert('config', 'VALUES (1)');
        $second->isConnectable();
        $first->insert('config', 'VALUES (2)');

        self::assertSame([true, false, true], $first->db->connects);
    }

    #[Test]
    public function aReplacedConnectionIsReleased(): void
    {
        $manager = $this->manager(true);
        $manager->insert('config', 'VALUES (1)');
        $old = \WeakReference::create($manager->db->conn);
        $manager->isConnectable();

        self::assertNull($old->get());
    }

    #[Test]
    public function aFailedConnectionReportsTheServerReason(): void
    {
        $manager = $this->manager(false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('(1226): limit reached');

        $manager->insert('config', 'VALUES (1)');
    }

    #[Test]
    public function noDatabaseIsCreatedOnARefusedConnection(): void
    {
        defined('XOOPS_DB_NAME') || define('XOOPS_DB_NAME', 'xoops_test');

        self::assertFalse($this->manager(false)->createDB());
    }
}
