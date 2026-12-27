<?php
/**
 * How a session is stored in its row.
 *
 * @category  Tests
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Tests\Unit\Kernel;

use PHPUnit\Framework\TestCase;

final class SessionUpdateRowTest extends TestCase
{
    /** @var list<string> */
    private array $sent = [];

    /** @param \Closure(string): bool $exec what the server answers */
    private function store(\Closure $exec, string $data = 'a|i:2;'): bool
    {
        require_once XOOPS_ROOT_PATH . '/class/database/database.php';
        require_once XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';
        require_once XOOPS_ROOT_PATH . '/kernel/session.php';
        $db = $this->createStub(\XoopsMySQLDatabase::class);
        $db->method('prefix')->willReturn('x_session');
        $db->method('quote')->willReturnCallback(static fn ($text): string => "'" . $text . "'");
        $db->method('isResultSet')->willReturn(true);
        $db->method('fetchRow')->willReturn(['a|i:1;']);
        $db->method('getAffectedRows')->willReturn(1);
        $db->method('error')->willReturn('');
        $db->method('exec')->willReturnCallback(function (string $sql) use ($exec): bool {
            $this->sent[] = $sql;

            return $exec($sql);
        });
        $class   = new \ReflectionClass(\XoopsSessionHandler::class);
        $handler = $class->newInstanceWithoutConstructor();
        $class->getProperty('db')->setValue($handler, $db);
        $class->getProperty('dataAtRead')->setValue($handler, ['id' => 'a|i:1;']);
        $log = ini_set('error_log', 'Windows' === PHP_OS_FAMILY ? 'NUL' : '/dev/null');
        try {
            return $class->getMethod('updateRow')->invoke($handler, 'id', $data, 1, '127.0.0.1');
        } finally {
            ini_set('error_log', (string) $log);
        }
    }

    public function testTheRowIsComparedWithAFunctionThatNewServersHave(): void
    {
        self::assertTrue($this->store(static fn (string $sql): bool => true));
        self::assertCount(1, $this->sent);
        self::assertStringContainsString("SHA2(sess_data, 256) = '" . hash('sha256', 'a|i:1;') . "'", $this->sent[0]);
        self::assertStringNotContainsString('MD5(', $this->sent[0]);
    }

    public function testTheSessionIsStoredWhenTheServerRefusesTheComparison(): void
    {
        self::assertTrue($this->store(static fn (string $sql): bool => !str_contains($sql, ' AND ')));
        self::assertCount(2, $this->sent);
        self::assertStringContainsString("sess_data = 'a|i:2;'", $this->sent[1]);
        self::assertStringEndsWith("WHERE sess_id = 'id'", $this->sent[1]);
    }

    public function testAnUnchangedSessionGetsItsNewTimeWhenTheServerRefusesTheComparison(): void
    {
        self::assertTrue($this->store(static fn (string $sql): bool => !str_contains($sql, ' AND '), 'a|i:1;'));
        self::assertCount(2, $this->sent);
        self::assertStringEndsWith("WHERE sess_id = 'id'", $this->sent[1]);
    }

    public function testAServerThatRefusesEverythingIsAskedTwice(): void
    {
        self::assertFalse($this->store(static fn (string $sql): bool => false));
        self::assertCount(2, $this->sent);
    }
}
