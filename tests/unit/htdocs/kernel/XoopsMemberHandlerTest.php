<?php

declare(strict_types=1);

namespace kernel;

use Criteria;
use CriteriaElement;
use PHPUnit\Framework\TestCase;
use XoopsGroup;
use XoopsGroupHandler;
use XoopsMemberHandler;
use XoopsMembership;
use XoopsMembershipHandler;
use XoopsMySQLDatabase;
use XoopsUser;
use XoopsUserHandler;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Comprehensive unit tests for XoopsMemberHandler
 *
 * Uses mocked sub-handlers (groupHandler, userHandler, membershipHandler)
 * injected via reflection to isolate XoopsMemberHandler logic.
 */
class XoopsMemberHandlerTest extends TestCase
{
    /** core.behavior.user.delete, as XoopsPreload keys it */
    private const USER_DELETE_EVENT = 'corebehavioruserdelete';

    /** the warning for a listener that threw RuntimeException('listener broke') in this file */
    private const LISTENER_FAILED = '/^User 10 deleted; a core\.behavior\.user\.delete listener failed: RuntimeException at XoopsMemberHandlerTest\.php:\d+$/';

    /** @var XoopsMemberHandler */
    private $handler;
    /** @var XoopsGroupHandler|\PHPUnit\Framework\MockObject\MockObject */
    private $groupHandler;
    /** @var XoopsUserHandler|\PHPUnit\Framework\MockObject\MockObject */
    private $userHandler;
    /** @var XoopsMembershipHandler|\PHPUnit\Framework\MockObject\MockObject */
    private $membershipHandler;
    /** @var XoopsMySQLDatabase|\PHPUnit\Framework\MockObject\MockObject */
    private $db;

    protected function setUp(): void
    {
        $this->loadDependencies();

        // Create mock database — use XoopsMySQLDatabase for fetchArray/fetchRow
        $this->db = $this->createMock(XoopsMySQLDatabase::class);
        $this->db->method('prefix')
                 ->willReturnCallback(function ($table) {
                     return 'xoops_' . $table;
                 });

        // Create mock sub-handlers
        $this->groupHandler      = $this->createMock(XoopsGroupHandler::class);
        $this->userHandler       = $this->createMock(XoopsUserHandler::class);
        $this->membershipHandler = $this->createMock(XoopsMembershipHandler::class);

        // Expose the db property on the userHandler mock (used by getUsersByGroupLink)
        $this->userHandler->db = $this->db;

        // Build handler without constructor to avoid real DB calls
        $ref           = new ReflectionClass(XoopsMemberHandler::class);
        $this->handler = $ref->newInstanceWithoutConstructor();

        // Inject mocked sub-handlers
        $this->setProtectedProperty($this->handler, 'groupHandler', $this->groupHandler);
        $this->setProtectedProperty($this->handler, 'userHandler', $this->userHandler);
        $this->setProtectedProperty($this->handler, 'membershipHandler', $this->membershipHandler);
        $this->setProtectedProperty($this->handler, 'membersWorkingList', []);
    }

    // =========================================================================
    // createGroup / createUser
    // =========================================================================

    public function testCreateGroupReturnsGroupObject(): void
    {
        $group = $this->createStubGroup(0, 'New Group');
        $this->groupHandler->expects($this->once())
                           ->method('create')
                           ->willReturn($group);

        $result = $this->handler->createGroup();
        $this->assertInstanceOf(XoopsGroup::class, $result);
    }

    public function testCreateUserReturnsUserObject(): void
    {
        $user = $this->createStubUser(0, 'newuser');
        $this->userHandler->expects($this->once())
                          ->method('create')
                          ->willReturn($user);

        $result = $this->handler->createUser();
        $this->assertInstanceOf(XoopsUser::class, $result);
    }

    // =========================================================================
    // getGroup
    // =========================================================================

    public function testGetGroupDelegatesToGroupHandler(): void
    {
        $group = $this->createStubGroup(1, 'Webmasters');
        $this->groupHandler->expects($this->once())
                           ->method('get')
                           ->with(1)
                           ->willReturn($group);

        $result = $this->handler->getGroup(1);
        $this->assertInstanceOf(XoopsGroup::class, $result);
    }

    public function testGetGroupReturnsfalseForInvalidId(): void
    {
        $this->groupHandler->expects($this->once())
                           ->method('get')
                           ->with(9999)
                           ->willReturn(false);

        $this->assertFalse($this->handler->getGroup(9999));
    }

    // =========================================================================
    // getUser (with caching)
    // =========================================================================

    public function testGetUserReturnsUserObject(): void
    {
        $user = $this->createStubUser(1, 'admin');
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(1)
                          ->willReturn($user);

        $result = $this->handler->getUser(1);
        $this->assertInstanceOf(XoopsUser::class, $result);
    }

    public function testGetUserCachesResult(): void
    {
        $user = $this->createStubUser(1, 'admin');
        // Should only be called ONCE despite two getUser calls
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(1)
                          ->willReturn($user);

        $result1 = $this->handler->getUser(1);
        $result2 = $this->handler->getUser(1);
        $this->assertSame($result1, $result2);
    }

    public function testGetUserCachesSeparateIds(): void
    {
        $user1 = $this->createStubUser(1, 'admin');
        $user2 = $this->createStubUser(2, 'editor');

        $this->userHandler->expects($this->exactly(2))
                          ->method('get')
                          ->willReturnMap([
                              [1, $user1],
                              [2, $user2],
                          ]);

        $this->assertSame($user1, $this->handler->getUser(1));
        $this->assertSame($user2, $this->handler->getUser(2));
    }

    public function testGetUserCastsIdToInt(): void
    {
        $user = $this->createStubUser(5, 'testuser');
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(5)
                          ->willReturn($user);

        // Pass a string — should be cast to int internally
        $result = $this->handler->getUser('5');
        $this->assertInstanceOf(XoopsUser::class, $result);
    }

    // =========================================================================
    // lookupUser(): a missing account (false) apart from a failed read (null)
    // =========================================================================

    private function lookupResult(): \mysqli_result
    {
        $this->userHandler->table = 'xoops_users';

        return (new \ReflectionClass(\mysqli_result::class))->newInstanceWithoutConstructor();
    }

    public function testLookupUserReturnsNullWhenTheQueryFails(): void
    {
        $this->userHandler->table = 'xoops_users';
        $this->db->expects($this->once())->method('query')->with('SELECT * FROM xoops_users WHERE uid = 5')->willReturn(false);
        $this->db->method('isResultSet')->willReturn(false);
        $this->userHandler->expects($this->never())->method('create');

        $this->assertNull($this->handler->lookupUser(5));
        $cache = new ReflectionProperty(XoopsMemberHandler::class, 'membersWorkingList');
        $this->assertSame([], $cache->getValue($this->handler), 'a failed read is not cached');
    }

    public function testLookupUserReturnsFalseWhenNoAccountHasTheId(): void
    {
        $this->db->method('query')->willReturn($this->lookupResult());
        $this->db->method('isResultSet')->willReturn(true);
        $this->db->method('fetchArray')->willReturn(false);

        $this->assertFalse($this->handler->lookupUser(5));
    }

    public function testLookupUserLoadsAndCachesTheAccount(): void
    {
        $this->db->expects($this->once())->method('query')->willReturn($this->lookupResult());
        $this->db->method('isResultSet')->willReturn(true);
        $this->db->method('fetchArray')->willReturn(['uid' => 5, 'uname' => 'tester']);
        $user = $this->createMock(XoopsUser::class);
        $user->expects($this->once())->method('assignVars')->with(['uid' => 5, 'uname' => 'tester']);
        $this->userHandler->expects($this->once())->method('create')->with(false)->willReturn($user);
        $this->userHandler->expects($this->never())->method('get');

        $this->assertSame($user, $this->handler->lookupUser(5));
        $this->assertSame($user, $this->handler->lookupUser(5), 'served from the cache');
        $this->assertSame($user, $this->handler->getUser(5), 'shared with getUser()');
    }

    public function testLookupUserRefusesAnIdBelowOneWithoutAQuery(): void
    {
        $this->db->expects($this->never())->method('query');

        $this->assertFalse($this->handler->lookupUser(0));
        $this->assertFalse($this->handler->lookupUser(-3));
    }

    public function testGetUserReturnsfalseForNonexistent(): void
    {
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(9999)
                          ->willReturn(false);

        $this->assertFalse($this->handler->getUser(9999));
    }

    public function testGetUserCachesFalseResult(): void
    {
        // A miss should also be cached (false), so handler is called only once
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(404)
                          ->willReturn(false);

        $this->assertFalse($this->handler->getUser(404));
        $this->assertFalse($this->handler->getUser(404));
    }

    // =========================================================================
    // insertGroup / insertUser
    // =========================================================================

    public function testInsertGroupDelegatesToGroupHandler(): void
    {
        $group = $this->createStubGroup(1, 'Editors');
        $this->groupHandler->expects($this->once())
                           ->method('insert')
                           ->with($group)
                           ->willReturn(true);

        $this->assertTrue($this->handler->insertGroup($group));
    }

    public function testInsertGroupReturnsFalseOnFailure(): void
    {
        $group = $this->createStubGroup(1, 'Editors');
        $this->groupHandler->expects($this->once())
                           ->method('insert')
                           ->with($group)
                           ->willReturn(false);

        $this->assertFalse($this->handler->insertGroup($group));
    }

    public function testInsertUserDelegatesToUserHandler(): void
    {
        $user = $this->createStubUser(1, 'admin');
        $this->userHandler->expects($this->once())
                          ->method('insert')
                          ->with($user, false)
                          ->willReturn(true);

        $this->assertTrue($this->handler->insertUser($user));
    }

    public function testInsertUserWithForceFlag(): void
    {
        $user = $this->createStubUser(1, 'admin');
        $this->userHandler->expects($this->once())
                          ->method('insert')
                          ->with($user, true)
                          ->willReturn(true);

        $this->assertTrue($this->handler->insertUser($user, true));
    }

    public function testInsertUserReturnsFalseOnFailure(): void
    {
        $user = $this->createStubUser(1, 'admin');
        $this->userHandler->expects($this->once())
                          ->method('insert')
                          ->willReturn(false);

        $this->assertFalse($this->handler->insertUser($user));
    }

    // =========================================================================
    // Remembered devices: insertUser() on a change of level, forgetRememberedDevices()
    // =========================================================================

    /** A stored account as getUser() loads it: not new, nothing changed. */
    private static function storedAccount(int $uid = 5, int $level = 1): XoopsUser
    {
        $user = new XoopsUser();
        $user->assignVar('uid', $uid);
        $user->assignVar('level', $level);
        $user->unsetNew();

        return $user;
    }

    /**
     * Wire a token store over a database mock; its statements land in $sql.
     *
     * @param list<string>                            $sql
     * @param bool|\Throwable|\Closure(string): bool $exec what each statement answers or throws
     */
    private function wireTokenStore(array &$sql, bool|\Throwable|\Closure $exec = true): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        $tokenDb = $this->createMock(XoopsMySQLDatabase::class);
        $tokenDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $tokenDb->method('quote')->willReturnCallback(static fn ($v) => "'" . $v . "'");
        $tokenDb->method('exec')->willReturnCallback(static function (string $statement) use (&$sql, $exec) {
            $sql[] = $statement;
            if ($exec instanceof \Throwable) {
                throw $exec;
            }
            return $exec instanceof \Closure ? $exec($statement) : $exec;
        });
        $this->setProtectedProperty($this->handler, 'tokenHandler', new \XoopsTokenHandler($tokenDb));
    }

    /** @return array{mixed, list<array{int, string}>} the call's result and the warnings it raised */
    private static function recordingWarnings(\Closure $call): array
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = [$level, $message];
            return true;
        });
        try {
            return [$call(), $warnings];
        } finally {
            restore_error_handler();
        }
    }

    /** A refused change of level leaves the form's message on the account. */
    private static function assertRefusedWith(XoopsUser $user, string $constant, string $report): void
    {
        self::assertSame([defined($constant) ? constant($constant) : $report], $user->getErrors());
    }

    public function testInsertUserForgetsTheRememberedDevicesBeforeTheLevelChangeIsSaved(): void
    {
        $sql   = [];
        $order = [];
        $this->wireTokenStore($sql);
        $user = self::storedAccount(42);
        $user->setVar('level', 0);
        $this->userHandler->expects($this->once())->method('insert')->with($user, true)
            ->willReturnCallback(static function () use (&$order, &$sql): int {
                $order[] = 'saved with ' . count($sql) . ' token statements';
                return 42;
            });

        // what the user handler answers (the saved uid) reaches the caller unchanged
        $this->assertSame(42, $this->handler->insertUser($user, true));
        // a reactivated account never becomes eligible while its old devices are still live
        $this->assertSame(['saved with 1 token statements'], $order);
        $this->assertCount(1, $sql);
        $this->assertMatchesRegularExpression("/^UPDATE `xoops_tokens` SET `used_at` = \\d+ WHERE `scope` = 'rememberme' AND `used_at` = 0 AND `uid` IN \\(42\\)$/", $sql[0]);
    }

    /** @return array<string, array{\Closure(): XoopsUser}> */
    public static function savesWithoutALevelChange(): array
    {
        return [
            'another field changed' => [static function (): XoopsUser {
                $user = self::storedAccount();
                $user->setVar('email', 'new@example.org');
                return $user;
            }],
            'level only loaded'     => [static fn (): XoopsUser => self::storedAccount()],
            // a registration: there is nothing remembered yet
            'new account'           => [static function (): XoopsUser {
                $user = new XoopsUser();
                $user->setNew();
                $user->setVar('level', 1);
                return $user;
            }],
        ];
    }

    /** @param \Closure(): XoopsUser $account */
    #[\PHPUnit\Framework\Attributes\DataProvider('savesWithoutALevelChange')]
    public function testInsertUserLeavesTheRememberedDevicesAloneWithoutALevelChange(\Closure $account): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('insert')->willReturn(9);

        $this->assertSame(9, $this->handler->insertUser($account()));
        $this->assertSame([], $sql);
    }

    public function testInsertUserReportsAFailedSaveAfterForgettingTheDevices(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $user = self::storedAccount();
        $user->setVar('level', 0);
        $this->userHandler->method('insert')->willReturn(false);

        $this->assertFalse($this->handler->insertUser($user));
        // forgotten first: a failed save leaves the owner signing in again, never an old cookie live
        $this->assertCount(1, $sql);
    }

    public function testUpdateUsersByFieldForgetsTheDevicesOfEveryAccountWhoseLevelItChanges(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $order = [];
        $listed = null;
        // asserted after the call: the handler turns a throw from here into a warning
        $this->userHandler->expects($this->once())->method('getAll')
            ->willReturnCallback(static function (...$arguments) use (&$listed): array {
                $listed = $arguments;
                return [7 => ['uid' => 7, 'level' => 1], 9 => ['uid' => 9, 'level' => 1]];
            });
        $criteria = new \Criteria('uid', 5, '>');
        // the caller's criterion reaches the update unchanged: the forget must not widen it
        $this->userHandler->expects($this->once())->method('updateAll')->with('level', 0, $this->identicalTo($criteria))
            ->willReturnCallback(static function () use (&$order, &$sql): bool {
                $order[] = 'updated with ' . count($sql) . ' token statements';
                return true;
            });

        $this->assertTrue($this->handler->updateUsersByField('level', 0, $criteria));
        $this->assertInstanceOf(\CriteriaCompo::class, $listed[0]);
        $this->assertSame('WHERE (`level` <> 0 AND `uid` > 5)', $listed[0]->renderWhere());
        $this->assertSame([['uid', 'level'], false, true], array_slice($listed, 1));
        // one statement per batch of accounts, and a deactivation is still the caller's one update
        $this->assertSame(['updated with 1 token statements'], $order);
        $this->assertStringEndsWith('`uid` IN (7, 9)', $sql[0]);
    }

    public function testUpdateUsersByFieldOfAnotherFieldForgetsNothing(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->expects($this->never())->method('getAll');
        $this->userHandler->method('updateAll')->willReturn(true);

        $this->assertTrue($this->handler->updateUsersByField('theme', 'xswatch5'));
        $this->assertSame([], $sql);
    }

    public function testUpdateUsersByFieldStillDeactivatesWhenTheAccountsCannotBeListed(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willThrowException(new \RuntimeException('Database query failed'));
        $this->userHandler->expects($this->once())->method('updateAll')->willReturn(true);

        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 0));

        // deactivating protects: it goes ahead, and a later activation forgets the devices
        $this->assertTrue($updated);
        $this->assertSame([], $sql);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    public function testUpdateUsersByFieldRefusesToActivateWhenTheAccountsCannotBeListed(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willThrowException(new \RuntimeException('Database query failed'));
        $this->userHandler->expects($this->never())->method('updateAll');

        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 1));

        // without the list, an inactive account could become active with its old devices live
        $this->assertFalse($updated);
        $this->assertSame([], $sql);
        $this->assertNotSame([], $warnings);
    }

    /**
     * A listing as getAll() returns it, keyed by uid.
     *
     * @param array<int, int> $levels uid => stored level
     * @return array<int, array{uid: int, level: int}>
     */
    private static function listing(array $levels): array
    {
        $rows = [];
        foreach ($levels as $uid => $level) {
            $rows[$uid] = ['uid' => $uid, 'level' => $level];
        }

        return $rows;
    }

    public function testUpdateUsersByFieldRefusesToActivateAnInactiveAccountWhoseDevicesCannotBeForgotten(): void
    {
        $sql = [];
        // the second batch (accounts 501 and up) fails; account 501 is the inactive one
        $this->wireTokenStore($sql, static fn (string $statement): bool => !str_contains($statement, 'IN (501'));
        $levels = array_fill(1, 501, 1);
        $levels[501] = 0;
        $this->userHandler->method('getAll')->willReturn(self::listing($levels));
        $this->userHandler->expects($this->never())->method('updateAll');

        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 2));

        $this->assertFalse($updated);
        $this->assertCount(2, $sql, 'every batch is still tried');
        $this->assertStringContainsString('account 501', implode("\n", array_column($warnings, 1)));
    }

    public function testUpdateUsersByFieldActivatesWhenOnlyActiveAccountsFailedToForget(): void
    {
        $sql = [];
        // the first batch, all active, fails; the inactive account 501 is forgotten in the second
        $this->wireTokenStore($sql, static fn (string $statement): bool => str_contains($statement, 'IN (501'));
        $levels = array_fill(1, 501, 1);
        $levels[501] = 0;
        $this->userHandler->method('getAll')->willReturn(self::listing($levels));
        $this->userHandler->expects($this->exactly(2))->method('updateAll')->willReturn(true);

        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 2));

        $this->assertTrue($updated);
        // one report for the failed batch, not one per account
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('500 accounts', $warnings[0][1]);
    }

    public function testUpdateUsersByFieldStillChangesActiveAccountsWhoseDevicesCannotBeForgotten(): void
    {
        $sql = [];
        $this->wireTokenStore($sql, false);
        $this->userHandler->method('getAll')->willReturn([7 => ['uid' => 7, 'level' => 1]]);
        $this->userHandler->expects($this->once())->method('updateAll')->willReturn(true);

        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 2));

        // an account that is already active gains nothing it did not have: reported, not refused
        $this->assertTrue($updated);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    public function testUpdateUsersByFieldTakesTheLevelAsTheColumnDoes(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $listed = null;
        $this->userHandler->method('getAll')->willReturnCallback(static function (...$arguments) use (&$listed): array {
            $listed = $arguments[0];
            return self::listing([3 => 0]);
        });
        $written = null;
        // MySQL matches the column name whatever its case; the write uses the value the decision used
        $this->userHandler->expects($this->once())->method('updateAll')
            ->willReturnCallback(static function (...$arguments) use (&$written): bool {
                $written = $arguments;
                return true;
            });

        $this->assertTrue($this->handler->updateUsersByField('LEVEL', '1'));
        $this->assertSame('WHERE (`level` <> 1)', $listed->renderWhere());
        $this->assertSame(['level', 1], array_slice($written, 0, 2));
        $this->assertSame('WHERE (`uid` IN (3) AND `level` = 0)', $written[2]->renderWhere());
    }

    public function testUpdateUsersByFieldActivatesOnlyAccountsStillAtTheLevelTheForgetSaw(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturn(self::listing([7 => 1, 9 => 0, 11 => 1]));
        $written = [];
        $this->userHandler->expects($this->exactly(2))->method('updateAll')
            ->willReturnCallback(static function (string $field, $value, $criteria) use (&$written, &$sql): bool {
                $written[] = [$field, $value, $criteria->renderWhere(), count($sql)];
                return true;
            });
        $criteria = new \Criteria('uid', 5, '>');

        $this->assertTrue($this->handler->updateUsersByField('level', 2, $criteria));
        // an account whose level changed after the listing (say, deactivated with its devices
        // still live) no longer matches, so the activation cannot reach it; nor can one the
        // caller's criterion no longer selects
        $this->assertSame([
            ['level', 2, 'WHERE (`uid` IN (7,11) AND `level` = 1 AND `uid` > 5)', 1],
            ['level', 2, 'WHERE (`uid` IN (9) AND `level` = 0 AND `uid` > 5)', 1],
        ], $written);
    }

    public function testUpdateUsersByFieldActivatesFiveHundredAccountsPerUpdateAndReportsAFailedOne(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturn(self::listing(array_fill(1, 1001, 0)));
        $written = [];
        $this->userHandler->expects($this->exactly(3))->method('updateAll')
            ->willReturnCallback(static function (string $field, $value, $criteria) use (&$written): bool {
                $written[] = $criteria->renderWhere();
                if (2 === count($written)) {
                    throw new \mysqli_sql_exception('Lock wait timeout exceeded');
                }
                return true;
            });

        // the batches after a failed one still run; the bulk change is reported as failed
        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 1));

        $this->assertFalse($updated);
        $this->assertSame([
            'WHERE (`uid` IN (' . implode(',', range(1, 500)) . ') AND `level` = 0)',
            'WHERE (`uid` IN (' . implode(',', range(501, 1000)) . ') AND `level` = 0)',
            'WHERE (`uid` IN (1001) AND `level` = 0)',
        ], $written);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
        $this->assertStringContainsString('500 of the accounts', $warnings[0][1]);
    }

    public function testUpdateUsersByFieldRefusesALevelChangeWithCriteriaThatAreNotACriteriaElement(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->expects($this->never())->method('getAll');
        $this->userHandler->expects($this->never())->method('updateAll');

        // ignored, the string would leave the change unbounded: every account would be reached
        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 1, 'uid = 7'));

        $this->assertFalse($updated);
        $this->assertSame([], $sql);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    public function testUpdateUsersByFieldRefusesThoseCriteriaWithoutATokenHandlerToo(): void
    {
        $this->setProtectedProperty($this->handler, 'tokenHandler', null);
        $this->userHandler->expects($this->never())->method('updateAll');

        // refused with a warning, not passed on to updateAll() and its TypeError
        [$updated, $warnings] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 1, 'uid = 7'));

        $this->assertFalse($updated);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    public function testUpdateUsersByFieldActivatingNobodyWritesNothing(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturn([]);
        $this->userHandler->expects($this->never())->method('updateAll');

        $this->assertTrue($this->handler->updateUsersByField('level', 1));
        $this->assertSame([], $sql);
    }

    public function testUpdateUsersByFieldRefusesALevelThatIsNotAnInteger(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->expects($this->never())->method('getAll');
        $this->userHandler->expects($this->never())->method('updateAll');

        // PHP would read 0.6 as 0 (a deactivation) while MySQL stores 1 (an activation)
        [$updated] = self::recordingWarnings(fn () => $this->handler->updateUsersByField('level', 0.6));

        $this->assertFalse($updated);
    }

    public function testUpdateUsersByFieldListsEveryAccountTheUpdateChangesWhateverTheCallersLimit(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $listed = null;
        $this->userHandler->method('getAll')->willReturnCallback(static function (...$arguments) use (&$listed): array {
            $listed = $arguments[0];
            return [];
        });
        $this->userHandler->method('updateAll')->willReturn(true);
        $criteria = new \Criteria('uid', 5, '>');
        $criteria->setLimit(10);
        $criteria->setStart(20);

        $this->assertTrue($this->handler->updateUsersByField('level', 0, $criteria));
        // updateAll() renders only the WHERE clause, so the listing must not page either
        $this->assertSame(0, $listed->getLimit());
        $this->assertSame(0, $listed->getStart());
    }

    public function testUpdateUsersByFieldActivatingListsAndWritesWhateverTheCallersLimit(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $listed = null;
        $written = null;
        $this->userHandler->method('getAll')->willReturnCallback(static function (...$arguments) use (&$listed): array {
            $listed = $arguments[0];
            return [7 => ['uid' => 7, 'level' => 0]];
        });
        $this->userHandler->method('updateAll')->willReturnCallback(static function ($field, $value, $criteria) use (&$written): bool {
            $written = $criteria;
            return true;
        });
        $criteria = new \Criteria('uid', 5, '>');
        $criteria->setLimit(10);
        $criteria->setStart(20);

        $this->assertTrue($this->handler->updateUsersByField('level', 1, $criteria));
        // neither the listing nor the guarded write pages: the caller's limit cannot leave accounts out
        $this->assertSame([0, 0], [$listed->getLimit(), $listed->getStart()]);
        $this->assertSame([0, 0], [$written->getLimit(), $written->getStart()]);
        $this->assertSame('(`uid` IN (7) AND `level` = 0 AND `uid` > 5)', $written->render());
    }

    public function testInsertUserRefusesToActivateAnAccountWhoseDevicesCannotBeForgotten(): void
    {
        $sql = [];
        $this->wireTokenStore($sql, false);
        $read = null;
        $this->userHandler->method('getAll')->willReturnCallback(static function (...$arguments) use (&$read): array {
            $read = $arguments;
            return [['level' => 0]];
        });
        $this->userHandler->expects($this->never())->method('insert');
        $user = self::storedAccount(5, 0);
        $user->setVar('level', 1);

        [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user, true));

        $this->assertFalse($saved);
        $this->assertCount(1, $sql);
        // the stored level, not the one being saved, says whether the account becomes active
        $this->assertSame('WHERE `uid` = 5', $read[0]->renderWhere());
        $this->assertSame([['level'], false, false], array_slice($read, 1));
        $this->assertStringContainsString('account 5', implode("\n", array_column($warnings, 1)));
        self::assertRefusedWith($user, '_XOBJ_ERR_LEVEL_DEVICES', 'Account 5 was not activated: its remembered devices could not be forgotten');
    }

    /** @return array<string, array{\Closure(): void}> what the read of the stored level answers */
    public static function unreadableStoredLevels(): array
    {
        return [
            'read fails'      => [static fn () => throw new \RuntimeException('Database query failed')],
            'account is gone' => [static fn (): array => []],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unreadableStoredLevels')]
    public function testInsertUserRefusesToActivateWhenTheStoredLevelCannotBeRead(\Closure $read): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturnCallback($read);
        $this->userHandler->expects($this->never())->method('insert');
        $this->userHandler->expects($this->never())->method('insertAtLevel');
        $user = self::storedAccount(5, 0);
        $user->setVar('level', 1);

        [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user));

        // even with a working token store: without the stored level, the save cannot be checked
        $this->assertFalse($saved);
        $this->assertSame([], $sql, 'a refused save forgets nothing');
        $this->assertStringContainsString('Account 5 was not saved', implode("\n", array_column($warnings, 1)));
        self::assertRefusedWith($user, '_XOBJ_ERR_LEVEL_UNREADABLE', 'Account 5 was not saved: its stored level could not be read');
    }

    public function testInsertUserStillSavesAnActiveAccountWhoseDevicesCannotBeForgotten(): void
    {
        $sql = [];
        $this->wireTokenStore($sql, false);
        $this->userHandler->method('getAll')->willReturn([['level' => 1]]);
        $this->userHandler->expects($this->never())->method('insert');
        $this->userHandler->expects($this->once())->method('insertAtLevel')->willReturn(true);
        $user = self::storedAccount(5, 1);
        $user->setVar('level', 2);

        [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user));

        $this->assertSame(5, $saved);
        $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
    }

    public function testInsertUserReadsTheStoredLevelThenForgetsThenSavesWhileThatLevelHolds(): void
    {
        $order = [];
        $sql   = [];
        $this->wireTokenStore($sql, static function () use (&$order): bool {
            $order[] = 'forget';
            return true;
        });
        $this->userHandler->method('getAll')->willReturnCallback(static function () use (&$order): array {
            $order[] = 'read';
            return [['level' => 0]];
        });
        $this->userHandler->expects($this->never())->method('insert');
        $user = self::storedAccount(5, 0);
        $user->setVar('level', 1);
        $this->userHandler->expects($this->once())->method('insertAtLevel')->with($user, 0)
            ->willReturnCallback(static function () use (&$order): bool {
                $order[] = 'save at level 0';
                return true;
            });

        $this->assertSame(5, $this->handler->insertUser($user, true));
        // a level read after the forget could hide a deactivation that came in between
        $this->assertSame(['read', 'forget', 'save at level 0'], $order);
    }

    public function testInsertUserRefusesALevelChangeWhenTheStoredLevelChangedMeanwhile(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturn([['level' => 1]]);
        $this->userHandler->method('insertAtLevel')->willReturn(false);
        $user = self::storedAccount(5, 1);
        $user->setVar('level', 2);

        [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user));

        $this->assertFalse($saved);
        $this->assertStringContainsString('Account 5 was not saved: its level was changed by someone else', implode("\n", array_column($warnings, 1)));
        self::assertRefusedWith($user, '_XOBJ_ERR_LEVEL_CHANGED', 'Account 5 was not saved: its level was changed by someone else meanwhile');
    }

    public function testInsertUserReportsAFailedCheckedSaveAsAFailure(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturn([['level' => 0]]);
        $this->userHandler->method('insertAtLevel')->willReturn(null);
        $user = self::storedAccount(5, 0);
        $user->setVar('level', 1);

        [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user));

        $this->assertFalse($saved);
        // a failed write is not a level changed by someone else
        $this->assertSame(['Account 5 was not saved: the change of level could not be written'], array_column($warnings, 1));
        self::assertRefusedWith($user, '_XOBJ_ERR_LEVEL_NOT_SAVED', 'Account 5 was not saved: the change of level could not be written');
    }

    public function testInsertUserSavesAnAlreadySavedAccountAgainAsAPlainSave(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $user = self::storedAccount(5, 0);
        $user->setVar('level', 1);
        $user->setVar('actkey', '');
        // saved once: the write marked it clean, while its level stays flagged as changed
        $user->unsetDirty();
        $this->userHandler->expects($this->never())->method('getAll');
        $this->userHandler->expects($this->never())->method('insertAtLevel');
        // the plain save writes nothing for a clean account, so a deactivation since is kept
        $this->userHandler->expects($this->once())->method('insert')->with($user, false)->willReturn(5);

        $this->assertSame(5, $this->handler->insertUser($user));
        $this->assertSame([], $sql, 'no change of level is being saved, so nothing is forgotten');
    }

    public function testInsertUserChecksTheSaveWhenTheStoredLevelIsAlreadyTheNewOne(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        // a stale activation: loaded inactive, while the account was activated since
        $this->userHandler->method('getAll')->willReturn([['level' => 1]]);
        $this->userHandler->expects($this->never())->method('insert');
        $user = self::storedAccount(5, 0);
        $user->setVar('level', 1);
        $user->setVar('actkey', '');
        // its cleared key is written only while the account is still active, never over a
        // deactivation's new key that came in between
        $this->userHandler->expects($this->once())->method('insertAtLevel')->with($user, 1)->willReturn(true);

        $this->assertSame(5, $this->handler->insertUser($user));
    }

    public function testInsertUserReportsButDoesNotFailWhenTheDevicesCannotBeForgotten(): void
    {
        foreach ([false, new \mysqli_sql_exception("Table 'xoops_tokens' doesn't exist")] as $exec) {
            $sql = [];
            $this->wireTokenStore($sql, $exec);
            $user = self::storedAccount();
            $user->setVar('level', 0);
            $this->userHandler->method('insert')->willReturn(true);

            [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user));

            $this->assertTrue($saved, 'the account is saved');
            $this->assertCount(1, $sql);
            $this->assertSame([E_USER_WARNING], array_column($warnings, 0));
            $this->assertStringContainsString('account 5', $warnings[0][1]);
        }
    }

    public function testInsertUserWithoutATokenStoreSavesQuietly(): void
    {
        $user = self::storedAccount();
        $user->setVar('level', 0);
        $this->userHandler->method('insert')->willReturn(true);

        [$saved, $warnings] = self::recordingWarnings(fn () => $this->handler->insertUser($user));

        $this->assertTrue($saved);
        $this->assertSame([], $warnings, 'a site without the tokens table has nothing remembered to forget');
    }

    public function testActivateUserForgetsTheRememberedDevices(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);
        $this->userHandler->method('getAll')->willReturn([['level' => 0]]);
        $user = self::storedAccount(5, 0);
        $this->userHandler->expects($this->never())->method('insert');
        $this->userHandler->expects($this->once())->method('insertAtLevel')->with($user, 0)->willReturn(true);

        $this->assertTrue($this->handler->activateUser($user));
        $this->assertSame(1, $user->getVar('level'));
        $this->assertCount(1, $sql);
        $this->assertStringEndsWith("`scope` = 'rememberme' AND `used_at` = 0 AND `uid` IN (5)", $sql[0]);
    }

    public function testActivateUserLeavesARefusedAccountInactiveSoARetryTriesAgain(): void
    {
        $sql = [];
        $this->wireTokenStore($sql, false);
        $this->userHandler->method('getAll')->willReturn([['level' => 0]]);
        $this->userHandler->expects($this->never())->method('insert');
        $user = self::storedAccount(5, 0);
        $user->assignVar('actkey', 'a1b2c3d4');

        [$first] = self::recordingWarnings(fn () => $this->handler->activateUser($user));

        $this->assertFalse($first);
        // the object still matches the stored account, which the refusal left inactive
        $this->assertSame(0, $user->getVar('level'));
        $this->assertSame('a1b2c3d4', $user->getVar('actkey', 'n'));

        [$second] = self::recordingWarnings(fn () => $this->handler->activateUser($user));

        $this->assertFalse($second, 'a retry must not report an activation that was never saved');
        $this->assertCount(2, $sql, 'the retry tries to forget the devices again');
    }

    public function testForgetRememberedDevicesRevokesEveryLiveRememberRowOfTheAccount(): void
    {
        $sql = [];
        $this->wireTokenStore($sql);

        $this->assertTrue($this->handler->forgetRememberedDevices(7));
        $this->assertCount(1, $sql);
        $this->assertMatchesRegularExpression("/^UPDATE `xoops_tokens` SET `used_at` = \\d+ WHERE `uid` = 7 AND `scope` = 'rememberme' AND `used_at` = 0$/", $sql[0]);
    }

    public function testForgetRememberedDevicesFailsWithoutAnAccountOrAWorkingStore(): void
    {
        $this->assertFalse($this->handler->forgetRememberedDevices(7), 'no token store');

        $sql = [];
        $this->wireTokenStore($sql);
        $this->assertFalse($this->handler->forgetRememberedDevices(0), 'no account');
        $this->assertFalse($this->handler->forgetRememberedDevices(-1), 'no account');
        $this->assertSame([], $sql);

        $this->wireTokenStore($sql, false);
        $this->assertFalse($this->handler->forgetRememberedDevices(7), 'the write failed');
        $this->wireTokenStore($sql, new \mysqli_sql_exception('gone'));
        $this->assertFalse($this->handler->forgetRememberedDevices(7), 'the write threw');
    }

    public function testGetTokenHandlerExposesTheWiredStore(): void
    {
        $this->assertNull($this->handler->getTokenHandler());
        $sql = [];
        $this->wireTokenStore($sql);
        $this->assertInstanceOf(\XoopsTokenHandler::class, $this->handler->getTokenHandler());
    }

    // =========================================================================
    // deleteGroup
    // =========================================================================

    public function testDeleteGroupRemovesMembershipsAndGroup(): void
    {
        $group = $this->createStubGroup(5, 'OldGroup');

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->groupHandler->expects($this->once())
                           ->method('delete')
                           ->with($group)
                           ->willReturn(true);

        $this->assertTrue($this->handler->deleteGroup($group));
    }

    public function testDeleteGroupReturnsFalseWhenMembershipDeleteFails(): void
    {
        $group = $this->createStubGroup(5, 'OldGroup');

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(false);

        $this->groupHandler->expects($this->once())
                           ->method('delete')
                           ->willReturn(true);

        $this->assertFalse($this->handler->deleteGroup($group));
    }

    public function testDeleteGroupReturnsFalseWhenGroupDeleteFails(): void
    {
        $group = $this->createStubGroup(5, 'OldGroup');

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->groupHandler->expects($this->once())
                           ->method('delete')
                           ->with($group)
                           ->willReturn(false);

        $this->assertFalse($this->handler->deleteGroup($group));
    }

    public function testDeleteGroupReturnsFalseWhenBothDeletesFail(): void
    {
        $group = $this->createStubGroup(5, 'OldGroup');

        $this->membershipHandler->method('deleteAll')
                                ->willReturn(false);
        $this->groupHandler->method('delete')
                           ->willReturn(false);

        $this->assertFalse($this->handler->deleteGroup($group));
    }

    // =========================================================================
    // deleteUser
    // =========================================================================

    public function testDeleteUserRemovesMembershipsAndUser(): void
    {
        $user = $this->createStubUser(10, 'olduser');

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->userHandler->expects($this->once())
                          ->method('delete')
                          ->with($user)
                          ->willReturn(true);

        $this->assertTrue($this->handler->deleteUser($user));
    }

    public function testDeleteUserReturnsFalseWhenMembershipDeleteFails(): void
    {
        $user = $this->createStubUser(10, 'olduser');

        $this->membershipHandler->method('deleteAll')
                                ->willReturn(false);
        // a false return must mean the account is still there
        $this->userHandler->expects($this->never())
                          ->method('delete');

        $this->assertFalse($this->handler->deleteUser($user));
    }

    public function testConstructorWiresTheTokenHandlerForAMysqlConnectionOnly(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        // The constructor itself reaches the database factory through the
        // sub-handlers, so the wiring is tested through the method it calls.
        $wire = new ReflectionMethod(XoopsMemberHandler::class, 'tokenHandlerFor');
        $ctor = (string) file_get_contents(XOOPS_ROOT_PATH . '/kernel/member.php');
        $this->assertStringContainsString('$this->tokenHandler = self::tokenHandlerFor($db);', $ctor);

        $this->assertInstanceOf(\XoopsTokenHandler::class, $wire->invoke(null, $this->createMock(XoopsMySQLDatabase::class)));
        $this->assertNull($wire->invoke(null, $this->createMock(\XoopsDatabase::class)));
    }

    public function testDeleteUserReturnsFalseWhenUserDeleteFails(): void
    {
        $user = $this->createStubUser(10, 'olduser');

        $this->membershipHandler->method('deleteAll')
                                ->willReturn(true);
        $this->userHandler->method('delete')
                          ->willReturn(false);

        $this->assertFalse($this->handler->deleteUser($user));
    }

    public function testDeleteUserRemovesTheAccountTokensBeforeTheMembershipsAndTheUser(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        $user  = $this->createStubUser(10, 'olduser');
        $order = [];
        $sql   = [];

        $tokenDb = $this->createMock(XoopsMySQLDatabase::class);
        $tokenDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $tokenDb->method('exec')->willReturnCallback(function ($statement) use (&$order, &$sql) {
            $order[] = 'tokens';
            $sql[]   = $statement;
            return true;
        });
        $this->setProtectedProperty($this->handler, 'tokenHandler', new \XoopsTokenHandler($tokenDb));

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturnCallback(function () use (&$order) {
                                    $order[] = 'memberships';
                                    return true;
                                });
        $this->userHandler->expects($this->once())
                          ->method('delete')
                          ->with($user)
                          ->willReturnCallback(function () use (&$order) {
                              $order[] = 'user';
                              return true;
                          });

        $this->assertTrue($this->handler->deleteUser($user));
        $this->assertSame(['tokens', 'memberships', 'user'], $order);
        $this->assertSame(['DELETE FROM `xoops_tokens` WHERE `uid` = 10'], $sql);
    }

    public function testDeleteUserRemovesTheFactorRowOnlyAfterTheUser(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        require_once XOOPS_ROOT_PATH . '/kernel/user2fa.php';
        $user  = $this->createStubUser(10, 'olduser');
        $order = [];
        $sql   = [];

        $tokenDb = $this->createMock(XoopsMySQLDatabase::class);
        $tokenDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $tokenDb->method('exec')->willReturnCallback(function ($statement) use (&$order, &$sql) {
            $order[] = 'tokens';
            $sql[]   = $statement;
            return true;
        });
        $factorDb = $this->createMock(XoopsMySQLDatabase::class);
        $factorDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $factorDb->method('exec')->willReturnCallback(function ($statement) use (&$order, &$sql) {
            $order[] = 'user_2fa';
            $sql[]   = $statement;
            return true;
        });
        $this->setProtectedProperty($this->handler, 'tokenHandler', new \XoopsTokenHandler($tokenDb));
        $this->setProtectedProperty(
            $this->handler,
            'user2faHandler',
            new \XoopsUser2faHandler($factorDb, new \XoopsTokenHandler($tokenDb), null, true)
        );

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturnCallback(function () use (&$order) {
                                    $order[] = 'memberships';
                                    return true;
                                });
        $this->userHandler->expects($this->once())
                          ->method('delete')
                          ->with($user)
                          ->willReturnCallback(function () use (&$order) {
                              $order[] = 'user';
                              return true;
                          });

        $this->assertTrue($this->handler->deleteUser($user));
        $this->assertSame(['tokens', 'memberships', 'user', 'user_2fa'], $order);
        $this->assertSame(
            ['DELETE FROM `xoops_tokens` WHERE `uid` = 10', 'DELETE FROM `xoops_user_2fa` WHERE `uid` = 10'],
            $sql
        );
    }

    public function testDeleteUserKeepsTheFactorWhenAccountDeletionFails(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/user2fa.php';
        $factorDb = $this->createMock(XoopsMySQLDatabase::class);
        $factor = $this->retainedFactor($factorDb);
        $this->setProtectedProperty($this->handler, 'user2faHandler', $factor);
        $this->membershipHandler->method('deleteAll')->willReturn(true);
        $this->userHandler->method('delete')->willReturn(false);
        self::assertFalse($this->handler->deleteUser($this->createStubUser(10, 'olduser')));
        self::assertSame(\XoopsUser2faHandler::STATE_ENROLLED, $factor->stateFor(10));
        self::assertTrue(\XoopsUser2faHandler::mustChallenge('optional', $factor->stateFor(10)));
    }

    public function testDeleteUserKeepsTheFactorWhenMembershipDeletionFails(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/user2fa.php';
        $factorDb = $this->createMock(XoopsMySQLDatabase::class);
        $factor = $this->retainedFactor($factorDb);
        $this->setProtectedProperty($this->handler, 'user2faHandler', $factor);
        $this->membershipHandler->method('deleteAll')->willReturn(false);
        $this->userHandler->expects($this->never())->method('delete');
        self::assertFalse($this->handler->deleteUser($this->createStubUser(10, 'olduser')));
        self::assertSame(\XoopsUser2faHandler::STATE_ENROLLED, $factor->stateFor(10));
        self::assertTrue(\XoopsUser2faHandler::mustChallenge('optional', $factor->stateFor(10)));
    }

    /** @var list<string> temporary key directories to remove */
    private array $factorDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->factorDirs as $dir) {
            foreach ((array) glob($dir . '/*') as $file) {
                unlink($file);
            }
            rmdir($dir);
        }
        $this->factorDirs = [];
        if ($this->listening) {
            $events = &\XoopsPreload::getInstance()->_events;
            unset($events[self::USER_DELETE_EVENT]);
            if (null !== $this->listenersBefore) {
                $events[self::USER_DELETE_EVENT] = $this->listenersBefore;
            }
            $this->listening = false;
        }
        parent::tearDown();
    }

    /**
     * An enrolled row whose secret really opens, so stateFor() reports
     * "enrolled" (not "unavailable") and a regression that nulled the secret
     * during a failed deletion would be caught.
     */
    private function retainedFactor(XoopsMySQLDatabase $db): \XoopsUser2faHandler
    {
        if (!extension_loaded('sodium')) {
            $this->markTestSkipped('ext-sodium is required');
        }
        require_once XOOPS_ROOT_PATH . '/class/XoopsTwoFactorCrypto.php';
        $dir = sys_get_temp_dir() . '/xoops2fa-member-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        $this->factorDirs[] = $dir;
        $crypto = new \XoopsTwoFactorCrypto(new \Xmf\Key\FileStorage($dir, 'test'), $dir . '/key.lock');
        self::assertTrue($crypto->provisionKey(false));
        $sealed  = $crypto->seal('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', \XoopsTwoFactorCrypto::rowAad(10, 'totp'));
        $present = true;
        $db->method('exec')->willReturnCallback(static function () use (&$present): bool { $present = false; return true; });
        $db->method('prefix')->willReturn('xoops_user_2fa');
        $db->method('query')->willReturn((new \ReflectionClass(\mysqli_result::class))->newInstanceWithoutConstructor());
        $db->method('isResultSet')->willReturn(true);
        $db->method('fetchArray')->willReturnCallback(static function () use (&$present, $sealed) { return $present ? [
            'uid' => 10, 'state' => 'enrolled', 'method' => 'totp', 'secret' => $sealed, 'generation' => 'generation',
            'confirmed_at' => 1, 'last_counter' => 0, 'failed_attempts' => 0, 'locked_until' => 0,
        ] : false; });

        return new \XoopsUser2faHandler($db, null, $crypto, true);
    }

    public function testDeleteUserSucceedsWhenOnlyFinalFactorCleanupFails(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        require_once XOOPS_ROOT_PATH . '/kernel/user2fa.php';
        $user = $this->createStubUser(10, 'olduser');

        $okDb = $this->createMock(XoopsMySQLDatabase::class);
        $okDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $okDb->method('exec')->willReturn(true);
        $badDb = $this->createMock(XoopsMySQLDatabase::class);
        $badDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $badDb->method('exec')->willReturn(false);
        $this->setProtectedProperty($this->handler, 'tokenHandler', new \XoopsTokenHandler($okDb));
        $this->setProtectedProperty($this->handler, 'user2faHandler', new \XoopsUser2faHandler($badDb, new \XoopsTokenHandler($okDb), null, true));

        $this->membershipHandler->expects($this->once())->method('deleteAll')->willReturn(true);
        $this->userHandler->expects($this->once())->method('delete')->willReturn(true);

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = [$level, $message];
            return true;
        });
        try {
            $this->assertTrue($this->handler->deleteUser($user));
        } finally {
            restore_error_handler();
        }
        self::assertSame([[E_USER_WARNING, 'User 10 deleted; second-factor cleanup unavailable']], $warnings);
    }

    public function testDeleteUserSkipsTheFactorRowWhenTheFeatureIsNotInstalled(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        require_once XOOPS_ROOT_PATH . '/kernel/user2fa.php';
        $user = $this->createStubUser(10, 'olduser');

        $okDb = $this->createMock(XoopsMySQLDatabase::class);
        $okDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $okDb->method('exec')->willReturn(true);
        $factorDb = $this->createMock(XoopsMySQLDatabase::class);
        $factorDb->expects($this->never())->method('exec');
        $this->setProtectedProperty($this->handler, 'tokenHandler', new \XoopsTokenHandler($okDb));
        $this->setProtectedProperty($this->handler, 'user2faHandler', new \XoopsUser2faHandler($factorDb, new \XoopsTokenHandler($okDb), null, false));

        $this->membershipHandler->expects($this->once())->method('deleteAll')->willReturn(true);
        $this->userHandler->expects($this->once())->method('delete')->willReturn(true);

        $this->assertTrue($this->handler->deleteUser($user));
    }

    public function testDeleteUserReportsFactorFailureWithoutExceptionDetails(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        require_once XOOPS_ROOT_PATH . '/kernel/user2fa.php';
        $user = $this->createStubUser(10, 'olduser');
        $factorDb = $this->createMock(XoopsMySQLDatabase::class);
        $factorDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $factorDb->method('exec')->willThrowException(new \RuntimeException('private SQL and secret'));
        $this->setProtectedProperty($this->handler, 'user2faHandler', new \XoopsUser2faHandler($factorDb, new \XoopsTokenHandler($factorDb), null, true));
        $this->membershipHandler->expects($this->once())->method('deleteAll')->willReturn(true);
        $this->userHandler->expects($this->once())->method('delete')->willReturn(true);
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = [$level, $message];
            return true;
        });
        try {
            self::assertTrue($this->handler->deleteUser($user));
        } finally {
            restore_error_handler();
        }
        self::assertSame([[E_USER_WARNING, 'User 10 deleted; second-factor cleanup unavailable']], $warnings);
    }

    public function testDeleteUserStopsWhenTheTokenDeleteFails(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/XoopsTokenHandler.php';
        $user = $this->createStubUser(10, 'olduser');

        $tokenDb = $this->createMock(XoopsMySQLDatabase::class);
        $tokenDb->method('prefix')->willReturnCallback(static fn ($t) => 'xoops_' . $t);
        $tokenDb->method('exec')->willReturn(false);
        $this->setProtectedProperty($this->handler, 'tokenHandler', new \XoopsTokenHandler($tokenDb));

        $this->membershipHandler->expects($this->never())->method('deleteAll');
        $this->userHandler->expects($this->never())->method('delete');

        $this->assertFalse($this->handler->deleteUser($user));
    }

    public function testDeleteUserTellsListenersOnceTheAccountIsGone(): void
    {
        $this->listenForUserDelete();
        $user = $this->createStubUser(10, 'olduser');
        $this->membershipHandler->method('deleteAll')->willReturn(true);
        $this->userHandler->method('delete')->willReturnCallback(static function () {
            // the account row goes before any listener runs
            self::assertSame([], UserDeleteEventSpy::$deleted);
            return true;
        });

        $this->assertTrue($this->handler->deleteUser($user));
        $this->assertSame([$user], UserDeleteEventSpy::$deleted);
    }

    public function testDeleteUserTellsNoListenerWhenTheDeleteIsRefused(): void
    {
        $this->listenForUserDelete();
        $this->membershipHandler->method('deleteAll')->willReturn(true);
        $this->userHandler->method('delete')->willReturn(false);

        $this->assertFalse($this->handler->deleteUser($this->createStubUser(10, 'olduser')));
        $this->assertSame([], UserDeleteEventSpy::$deleted);
    }

    public function testDeleteUserStaysDeletedWhenAListenerThrows(): void
    {
        $this->listenForUserDelete();
        UserDeleteEventSpy::$failure = new \RuntimeException('listener broke');
        $this->membershipHandler->method('deleteAll')->willReturn(true);
        $this->userHandler->method('delete')->willReturn(true);

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = [$level, $message];
            return true;
        });
        try {
            $this->assertTrue($this->handler->deleteUser($this->createStubUser(10, 'olduser')));
        } finally {
            restore_error_handler();
        }
        self::assertCount(1, $warnings);
        self::assertSame(E_USER_WARNING, $warnings[0][0]);
        // class and place of the failure, never the exception's own text
        self::assertMatchesRegularExpression(self::LISTENER_FAILED, $warnings[0][1]);
    }

    public function testDeleteUserOnAnotherConnectionTellsNoListener(): void
    {
        // uid 10 of another database is not this site's uid 10: a listener
        // would remove this site's rows for an account that still exists.
        $this->listenForUserDelete();
        $this->userHandler->db = $this->db;
        $this->membershipHandler->method('deleteAll')->willReturn(true);
        $this->userHandler->method('delete')->willReturn(true);

        $this->assertTrue($this->handler->deleteUser($this->createStubUser(10, 'olduser')));
        $this->assertSame([], UserDeleteEventSpy::$deleted);
    }

    public function testDeleteUserStaysDeletedWhenTheUserObjectFailsAfterwards(): void
    {
        $this->listenForUserDelete();
        UserDeleteEventSpy::$failure = new \RuntimeException('listener broke');
        $gone = false;
        $user = $this->createMock(XoopsUser::class);
        $user->method('getVar')->willReturnCallback(static function () use (&$gone) {
            if ($gone) {
                throw new \LogicException('the account is gone');
            }
            return 10;
        });
        $this->membershipHandler->method('deleteAll')->willReturn(true);
        $this->userHandler->method('delete')->willReturnCallback(static function () use (&$gone) {
            $gone = true;
            return true;
        });

        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            $this->assertTrue($this->handler->deleteUser($user));
        } finally {
            restore_error_handler();
        }
        self::assertCount(1, $warnings);
        self::assertMatchesRegularExpression(self::LISTENER_FAILED, $warnings[0]);
    }

    /** @var array<int, array{class_name: string, method: string}>|null listeners registered before the spy */
    private ?array $listenersBefore = null;

    private bool $listening = false;

    /**
     * Register the spy, on a handler that works on this site's connection.
     */
    private function listenForUserDelete(): void
    {
        UserDeleteEventSpy::$deleted = [];
        UserDeleteEventSpy::$failure = null;
        $this->userHandler->db       = $GLOBALS['xoopsDB'];
        $events                      = &\XoopsPreload::getInstance()->_events;
        $this->listenersBefore       = $events[self::USER_DELETE_EVENT] ?? null;
        $this->listening             = true;
        // The spy alone: a listener registered earlier would add its own
        // warnings. tearDown() puts the earlier list back.
        $events[self::USER_DELETE_EVENT] = [[
            'class_name' => UserDeleteEventSpy::class,
            'method'     => 'eventCoreBehaviorUserDelete',
        ]];
    }

    // =========================================================================
    // getGroups / getUsers
    // =========================================================================

    public function testGetGroupsDelegatesToGroupHandler(): void
    {
        $groups = [$this->createStubGroup(1, 'Admin'), $this->createStubGroup(2, 'Users')];
        $this->groupHandler->expects($this->once())
                           ->method('getObjects')
                           ->with(null, false)
                           ->willReturn($groups);

        $result = $this->handler->getGroups();
        $this->assertCount(2, $result);
    }

    public function testGetGroupsWithCriteria(): void
    {
        $criteria = new Criteria('group_type', 'Admin');
        $this->groupHandler->expects($this->once())
                           ->method('getObjects')
                           ->with($criteria, true)
                           ->willReturn([]);

        $this->assertSame([], $this->handler->getGroups($criteria, true));
    }

    public function testGetUsersReturnsEmptyArrayWhenNone(): void
    {
        $this->userHandler->expects($this->once())
                          ->method('getObjects')
                          ->willReturn([]);

        $this->assertSame([], $this->handler->getUsers());
    }

    public function testGetUsersWithIdAsKey(): void
    {
        $user = $this->createStubUser(7, 'testuser');
        $this->userHandler->expects($this->once())
                          ->method('getObjects')
                          ->with(null, true)
                          ->willReturn([7 => $user]);

        $result = $this->handler->getUsers(null, true);
        $this->assertArrayHasKey(7, $result);
    }

    // =========================================================================
    // getGroupList / getUserList
    // =========================================================================

    public function testGetGroupListReturnsIdNameMap(): void
    {
        $g1 = $this->createStubGroup(1, 'Webmasters');
        $g2 = $this->createStubGroup(2, 'Registered Users');

        $this->groupHandler->expects($this->once())
                           ->method('getObjects')
                           ->with(null, true)
                           ->willReturn([1 => $g1, 2 => $g2]);

        $result = $this->handler->getGroupList();
        $this->assertSame([1 => 'Webmasters', 2 => 'Registered Users'], $result);
    }

    public function testGetGroupListReturnsEmptyArrayWhenNoGroups(): void
    {
        $this->groupHandler->method('getObjects')
                           ->willReturn([]);
        $this->assertSame([], $this->handler->getGroupList());
    }

    public function testGetUserListReturnsIdUnameMap(): void
    {
        $u1 = $this->createStubUser(1, 'admin');
        $u2 = $this->createStubUser(2, 'editor');

        $this->userHandler->expects($this->once())
                          ->method('getObjects')
                          ->with(null, true)
                          ->willReturn([1 => $u1, 2 => $u2]);

        $result = $this->handler->getUserList();
        $this->assertSame([1 => 'admin', 2 => 'editor'], $result);
    }

    public function testGetUserListReturnsEmptyArrayWhenNoUsers(): void
    {
        $this->userHandler->method('getObjects')
                          ->willReturn([]);
        $this->assertSame([], $this->handler->getUserList());
    }

    // =========================================================================
    // addUserToGroup
    // =========================================================================

    public function testAddUserToGroupReturnsMembershipOnSuccess(): void
    {
        $mship = $this->createStubMembership();
        $this->membershipHandler->expects($this->once())
                                ->method('create')
                                ->willReturn($mship);
        $this->membershipHandler->expects($this->once())
                                ->method('insert')
                                ->with($mship)
                                ->willReturn(true);

        $result = $this->handler->addUserToGroup(1, 10);
        $this->assertInstanceOf(XoopsMembership::class, $result);
    }

    public function testAddUserToGroupReturnsFalseOnFailure(): void
    {
        $mship = $this->createStubMembership();
        $this->membershipHandler->method('create')
                                ->willReturn($mship);
        $this->membershipHandler->method('insert')
                                ->willReturn(false);

        $this->assertFalse($this->handler->addUserToGroup(1, 10));
    }

    public function testAddUserToGroupCastsIdsToIntegers(): void
    {
        $mship = $this->createStubMembership();
        $this->membershipHandler->method('create')
                                ->willReturn($mship);
        $this->membershipHandler->method('insert')
                                ->willReturn(true);

        // Pass strings — should still work via (int) cast
        $result = $this->handler->addUserToGroup('3', '99');
        $this->assertInstanceOf(XoopsMembership::class, $result);
    }

    // =========================================================================
    // removeUsersFromGroup
    // =========================================================================

    public function testRemoveUsersFromGroupWithEmptyArrayReturnsTrue(): void
    {
        // No-op success
        $this->membershipHandler->expects($this->never())
                                ->method('deleteAll');
        $this->assertTrue($this->handler->removeUsersFromGroup(1, []));
    }

    public function testRemoveUsersFromGroupDeletesMatchingMemberships(): void
    {
        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->assertTrue($this->handler->removeUsersFromGroup(1, [10, 20, 30]));
    }

    public function testRemoveUsersFromGroupReturnsFalseOnDeleteFailure(): void
    {
        $this->membershipHandler->method('deleteAll')
                                ->willReturn(false);
        $this->assertFalse($this->handler->removeUsersFromGroup(1, [10]));
    }

    public function testRemoveUsersFromGroupFiltersInvalidIds(): void
    {
        // Negative, zero, and non-numeric values should be filtered out
        // After filtering, if all IDs are invalid, it's a no-op → true
        $this->membershipHandler->expects($this->never())
                                ->method('deleteAll');
        $this->assertTrue($this->handler->removeUsersFromGroup(1, [0, -1, 'abc']));
    }

    public function testRemoveUsersFromGroupHandlesLargeBatches(): void
    {
        // Generate > MAX_BATCH_SIZE (1000) user IDs
        $ids = range(1, 1500);

        // Should be called twice: batch of 1000, then batch of 500
        $this->membershipHandler->expects($this->exactly(2))
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->assertTrue($this->handler->removeUsersFromGroup(1, $ids));
    }

    public function testRemoveUsersFromGroupLargeBatchStopsOnFirstFailure(): void
    {
        $ids = range(1, 1500);

        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(false);

        $this->assertFalse($this->handler->removeUsersFromGroup(1, $ids));
    }

    // =========================================================================
    // getUsersByGroup
    // =========================================================================

    public function testGetUsersByGroupReturnsUserIds(): void
    {
        $this->membershipHandler->expects($this->once())
                                ->method('getUsersByGroup')
                                ->with(1, 0, 0)
                                ->willReturn([10, 20, 30]);

        $result = $this->handler->getUsersByGroup(1);
        $this->assertSame([10, 20, 30], $result);
    }

    public function testGetUsersByGroupReturnsEmptyArrayWhenNone(): void
    {
        $this->membershipHandler->method('getUsersByGroup')
                                ->willReturn([]);

        $result = $this->handler->getUsersByGroup(1);
        $this->assertSame([], $result);
    }

    public function testGetUsersByGroupAsObjectsReturnUserObjects(): void
    {
        $user1 = $this->createStubUser(10, 'user10');
        $user2 = $this->createStubUser(20, 'user20');

        $this->membershipHandler->method('getUsersByGroup')
                                ->willReturn([10, 20]);
        $this->userHandler->expects($this->once())
                          ->method('getObjects')
                          ->willReturn([10 => $user1, 20 => $user2]);

        $result = $this->handler->getUsersByGroup(1, true);
        $this->assertCount(2, $result);
        $this->assertInstanceOf(XoopsUser::class, $result[0]);
        $this->assertInstanceOf(XoopsUser::class, $result[1]);
    }

    public function testGetUsersByGroupAsObjectsReturnsEmptyIfNoIds(): void
    {
        $this->membershipHandler->method('getUsersByGroup')
                                ->willReturn([]);

        // When user_ids is empty, should NOT call userHandler->getObjects
        $this->userHandler->expects($this->never())
                          ->method('getObjects');

        $result = $this->handler->getUsersByGroup(1, true);
        $this->assertSame([], $result);
    }

    public function testGetUsersByGroupWithLimitAndStart(): void
    {
        $this->membershipHandler->expects($this->once())
                                ->method('getUsersByGroup')
                                ->with(1, 10, 5)
                                ->willReturn([6, 7, 8]);

        $result = $this->handler->getUsersByGroup(1, false, 10, 5);
        $this->assertSame([6, 7, 8], $result);
    }

    public function testGetUsersByGroupPreservesOrderFromMembership(): void
    {
        // Users returned in a specific order from membership table
        $user30 = $this->createStubUser(30, 'user30');
        $user10 = $this->createStubUser(10, 'user10');

        $this->membershipHandler->method('getUsersByGroup')
                                ->willReturn([30, 10]);
        $this->userHandler->method('getObjects')
                          ->willReturn([10 => $user10, 30 => $user30]);

        $result = $this->handler->getUsersByGroup(1, true);
        // Should be in original [30, 10] order, not sorted by key
        $this->assertSame($user30, $result[0]);
        $this->assertSame($user10, $result[1]);
    }

    // =========================================================================
    // getGroupsByUser
    // =========================================================================

    public function testGetGroupsByUserReturnsGroupIds(): void
    {
        $this->membershipHandler->expects($this->once())
                                ->method('getGroupsByUser')
                                ->with(1)
                                ->willReturn([1, 2, 3]);

        $result = $this->handler->getGroupsByUser(1);
        $this->assertSame([1, 2, 3], $result);
    }

    public function testGetGroupsByUserReturnsEmptyArray(): void
    {
        $this->membershipHandler->method('getGroupsByUser')
                                ->willReturn([]);

        $result = $this->handler->getGroupsByUser(999);
        $this->assertSame([], $result);
    }

    public function testGetGroupsByUserAsObjectsReturnsGroupObjects(): void
    {
        $g1 = $this->createStubGroup(1, 'Admin');
        $g2 = $this->createStubGroup(2, 'Users');

        $this->membershipHandler->method('getGroupsByUser')
                                ->willReturn([1, 2]);
        $this->groupHandler->expects($this->once())
                           ->method('getObjects')
                           ->willReturn([1 => $g1, 2 => $g2]);

        $result = $this->handler->getGroupsByUser(5, true);
        $this->assertCount(2, $result);
        $this->assertInstanceOf(XoopsGroup::class, $result[0]);
    }

    public function testGetGroupsByUserAsObjectsReturnsEmptyIfNoGroups(): void
    {
        $this->membershipHandler->method('getGroupsByUser')
                                ->willReturn([]);
        $this->groupHandler->expects($this->never())
                           ->method('getObjects');

        $result = $this->handler->getGroupsByUser(5, true);
        $this->assertSame([], $result);
    }

    // =========================================================================
    // loginUser
    // =========================================================================

    public function testLoginUserWithModernHashReturnsUser(): void
    {
        $password = 'correct_password';
        $hash     = password_hash($password, PASSWORD_DEFAULT);

        $user = $this->createMock(XoopsUser::class);
        $user->method('pass')
             ->willReturn($hash);
        $user->method('getVar')
             ->willReturn(1);

        $this->userHandler->expects($this->once())
                          ->method('getObjects')
                          ->willReturn([$user]);

        $result = $this->handler->loginUser('admin', $password);
        $this->assertSame($user, $result);
    }

    /**
     * bcrypt verification stops reading at a NUL byte, so "password\0x" would
     * verify against the hash of "password", and the rehash would then throw.
     * Such a password is refused before the account is even looked up.
     */
    public function testLoginUserRefusesAPasswordHoldingANulByte(): void
    {
        $this->userHandler->expects($this->never())->method('getObjects');

        $this->assertFalse($this->handler->loginUser('admin', "correct_password\0x"));
    }

    /**
     * A bare number would make MySQL compare the varchar column numerically
     * ('1' = '001', '0' = every non-numeric name) and skip its index: a
     * digit-only name is sent as a quoted string, and the duplicate-detecting
     * limit of 2 still applies.
     */
    public function testLoginUserLooksUpADigitOnlyNameAsABoundedString(): void
    {
        $seen = [];
        $this->userHandler->method('getObjects')->willReturnCallback(
            static function ($criteria) use (&$seen) {
                $seen[] = $criteria;

                return [];
            }
        );
        $names = ['1', '0', '001', 'alice'];
        foreach ($names as $uname) {
            $this->assertFalse($this->handler->loginUser($uname, 'pw'));
        }
        foreach ($names as $i => $uname) {
            $this->assertSame(2, $seen[$i]->getLimit(), $uname);
            $this->assertMatchesRegularExpression('/IN \(\'' . $uname . '\'\)$/', $seen[$i]->render(), $uname);
        }
    }

    public function testLoginUserWithLegacyMd5HashReturnsUser(): void
    {
        $password = 'legacy_password';
        $hash     = md5($password);

        $user = $this->createMock(XoopsUser::class);
        $user->method('pass')
             ->willReturn($hash);
        $user->method('getVar')
             ->willReturn(1);

        // Use a partial mock so we can stub getColumnCharacterLength
        // (it calls XoopsDatabaseFactory which needs a real DB connection)
        $ref            = new ReflectionClass(XoopsMemberHandler::class);
        $partialHandler = $this->getMockBuilder(XoopsMemberHandler::class)
                               ->disableOriginalConstructor()
                               ->onlyMethods(['getColumnCharacterLength'])
                               ->getMock();
        $partialHandler->method('getColumnCharacterLength')
                       ->willReturn(255);

        $this->setProtectedProperty($partialHandler, 'userHandler', $this->userHandler);
        $this->setProtectedProperty($partialHandler, 'membershipHandler', $this->membershipHandler);
        $this->setProtectedProperty($partialHandler, 'membersWorkingList', []);

        $this->userHandler->method('getObjects')
                          ->willReturn([$user]);
        // With column length 255, it should upgrade the hash, swapping only the verified one
        // assignVar(): the row already holds the new hash, so a later save (last_login) must not write it again
        // the object takes the very hash the row was swapped to (the 2FA challenge digests it)
        $stored = null;
        $user->expects($this->never())->method('setVar');
        $user->expects($this->once())
             ->method('assignVar')
             ->with('pass', $this->callback(static function ($v) use (&$stored): bool {
                 return null !== $stored && $v === $stored;
             }));
        $this->userHandler->expects($this->never())->method('insert');
        $this->userHandler->expects($this->once())
                          ->method('replacePasswordHash')
                          ->with(1, $hash, $this->callback(static function ($v) use ($password, &$stored): bool {
                              $stored = $v;

                              return password_verify($password, $v);
                          }))
                          ->willReturn(true);

        $result = $partialHandler->loginUser('legacyuser', $password);
        $this->assertSame($user, $result);
    }

    public function testLoginUserFailsWhenPasswordChangedBeforeRehash(): void
    {
        $password = 'legacy_password';
        $hash     = md5($password);

        $user = $this->createMock(XoopsUser::class);
        $user->method('pass')
             ->willReturn($hash);
        $user->method('getVar')
             ->willReturn(1);

        $partialHandler = $this->getMockBuilder(XoopsMemberHandler::class)
                               ->disableOriginalConstructor()
                               ->onlyMethods(['getColumnCharacterLength'])
                               ->getMock();
        $partialHandler->method('getColumnCharacterLength')
                       ->willReturn(255);

        $this->setProtectedProperty($partialHandler, 'userHandler', $this->userHandler);
        $this->setProtectedProperty($partialHandler, 'membershipHandler', $this->membershipHandler);
        $this->setProtectedProperty($partialHandler, 'membersWorkingList', []);

        $this->userHandler->method('getObjects')
                          ->willReturn([$user]);
        // a password reset committed between the read and the swap: no row still holds $hash
        $this->userHandler->method('replacePasswordHash')->willReturn(false);
        $user->expects($this->never())->method('setVar');
        $user->expects($this->never())->method('assignVar');

        $previous            = $GLOBALS['xoopsUser'] ?? null;
        $GLOBALS['xoopsUser'] = '';
        try {
            $this->assertFalse($partialHandler->loginUser('legacyuser', $password));
        } finally {
            $GLOBALS['xoopsUser'] = $previous;
        }
    }

    public function testLoginUserRestoresStoredHashWhenRehashWriteFails(): void
    {
        $password = 'legacy_password';
        $hash     = md5($password);

        $user = $this->createMock(XoopsUser::class);
        $user->method('pass')
             ->willReturn($hash);
        $user->method('getVar')
             ->willReturn(1);

        $partialHandler = $this->getMockBuilder(XoopsMemberHandler::class)
                               ->disableOriginalConstructor()
                               ->onlyMethods(['getColumnCharacterLength'])
                               ->getMock();
        $partialHandler->method('getColumnCharacterLength')
                       ->willReturn(255);

        $this->setProtectedProperty($partialHandler, 'userHandler', $this->userHandler);
        $this->setProtectedProperty($partialHandler, 'membershipHandler', $this->membershipHandler);
        $this->setProtectedProperty($partialHandler, 'membersWorkingList', []);

        $this->userHandler->method('getObjects')
                          ->willReturn([$user]);
        $this->userHandler->expects($this->once())
                          ->method('replacePasswordHash')
                          ->willReturn(null);

        // the write failed: the object keeps the stored hash, which still matches the row
        $user->expects($this->never())->method('setVar');
        $user->expects($this->never())->method('assignVar');

        // the security log runs while the visitor is still a guest: common.php seeds '' here
        $previous             = $GLOBALS['xoopsUser'] ?? null;
        $GLOBALS['xoopsUser'] = '';
        try {
            $this->assertSame($user, $partialHandler->loginUser('legacyuser', $password));
        } finally {
            $GLOBALS['xoopsUser'] = $previous;
        }
    }

    public function testLoginUserWithWrongPasswordReturnsFalse(): void
    {
        $hash = password_hash('correct_password', PASSWORD_DEFAULT);

        $user = $this->createMock(XoopsUser::class);
        $user->method('pass')
             ->willReturn($hash);

        $this->userHandler->method('getObjects')
                          ->willReturn([$user]);

        $this->assertFalse($this->handler->loginUser('admin', 'wrong_password'));
    }

    public function testLoginUserWithWrongMd5PasswordReturnsFalse(): void
    {
        $hash = md5('correct_password');

        $user = $this->createMock(XoopsUser::class);
        $user->method('pass')
             ->willReturn($hash);

        $this->userHandler->method('getObjects')
                          ->willReturn([$user]);

        $this->assertFalse($this->handler->loginUser('admin', 'wrong_password'));
    }

    public function testLoginUserReturnsFalseWhenNoUsersFound(): void
    {
        $this->userHandler->method('getObjects')
                          ->willReturn([]);
        $this->assertFalse($this->handler->loginUser('nonexistent', 'password'));
    }

    public function testLoginUserReturnsFalseForNullResult(): void
    {
        // getObjects returns falsy value
        $this->userHandler->method('getObjects')
                          ->willReturn(false);
        $this->assertFalse($this->handler->loginUser('ghost', 'password'));
    }

    public function testLoginUserReturnsFalseForDuplicateUsernames(): void
    {
        // Security: if more than 1 user matches, refuse login
        $user1 = $this->createMock(XoopsUser::class);
        $user2 = $this->createMock(XoopsUser::class);

        $this->userHandler->method('getObjects')
                          ->willReturn([$user1, $user2]);

        $this->assertFalse($this->handler->loginUser('dupeuser', 'password'));
    }

    // =========================================================================
    // getUserCount / getUserCountByGroup
    // =========================================================================

    public function testGetUserCountDelegatesToUserHandler(): void
    {
        $this->userHandler->expects($this->once())
                          ->method('getCount')
                          ->with(null)
                          ->willReturn(42);

        $this->assertSame(42, $this->handler->getUserCount());
    }

    public function testGetUserCountWithCriteria(): void
    {
        $criteria = new Criteria('level', 1);
        $this->userHandler->expects($this->once())
                          ->method('getCount')
                          ->with($criteria)
                          ->willReturn(10);

        $this->assertSame(10, $this->handler->getUserCount($criteria));
    }

    public function testGetUserCountByGroupDelegatesToMembershipHandler(): void
    {
        $this->membershipHandler->expects($this->once())
                                ->method('getCount')
                                ->willReturn(15);

        $this->assertSame(15, $this->handler->getUserCountByGroup(1));
    }

    // =========================================================================
    // updateUserByField
    // =========================================================================

    public function testUpdateUserByFieldSetsVarAndInserts(): void
    {
        $user = $this->createMock(XoopsUser::class);
        $user->expects($this->once())
             ->method('setVar')
             ->with('email', 'new@example.com');

        $this->userHandler->expects($this->once())
                          ->method('insert')
                          ->with($user, false)
                          ->willReturn(true);

        $this->assertTrue($this->handler->updateUserByField($user, 'email', 'new@example.com'));
    }

    public function testUpdateUserByFieldReturnsFalseOnInsertFailure(): void
    {
        $user = $this->createMock(XoopsUser::class);
        $this->userHandler->method('insert')
                          ->willReturn(false);

        $this->assertFalse($this->handler->updateUserByField($user, 'email', 'test@test.com'));
    }

    // =========================================================================
    // updateUsersByField
    // =========================================================================

    public function testUpdateUsersByFieldDelegatesToUpdateAll(): void
    {
        $criteria = new Criteria('level', 0);
        $this->userHandler->expects($this->once())
                          ->method('updateAll')
                          ->with('level', 1, $criteria)
                          ->willReturn(true);

        $this->assertTrue($this->handler->updateUsersByField('level', 1, $criteria));
    }

    public function testUpdateUsersByFieldWithNullCriteria(): void
    {
        $this->userHandler->expects($this->once())
                          ->method('updateAll')
                          ->with('theme', 'default', null)
                          ->willReturn(true);

        $this->assertTrue($this->handler->updateUsersByField('theme', 'default'));
    }

    // =========================================================================
    // activateUser
    // =========================================================================

    public function testActivateUserSetsLevelAndInserts(): void
    {
        $user = $this->createMock(XoopsUser::class);
        $user->method('getVar')
             ->willReturnCallback(static fn (string $key) => 'level' === $key ? 0 : 'a1b2c3d4');

        $setVarCalls = [];
        $user->expects($this->exactly(2))
             ->method('setVar')
             ->willReturnCallback(function ($key, $value) use (&$setVarCalls) {
                 $setVarCalls[] = [$key, $value];
             });

        $this->userHandler->expects($this->once())
                          ->method('insert')
                          ->with($user, true)
                          ->willReturn(true);

        $this->assertTrue($this->handler->activateUser($user));

        $this->assertSame('level', $setVarCalls[0][0]);
        $this->assertSame(1, $setVarCalls[0][1]);
        $this->assertSame('actkey', $setVarCalls[1][0]);
        $this->assertSame('', $setVarCalls[1][1]);
    }

    public function testActivateUserAlreadyActiveReturnsTrue(): void
    {
        $user = $this->createMock(XoopsUser::class);
        $user->method('getVar')
             ->with('level')
             ->willReturn(1);

        // Should NOT attempt to insert
        $this->userHandler->expects($this->never())
                          ->method('insert');

        $this->assertTrue($this->handler->activateUser($user));
    }

    public function testActivateUserReturnsFalseOnInsertFailure(): void
    {
        $user = $this->createMock(XoopsUser::class);
        $user->method('getVar')
             ->willReturnCallback(static fn (string $key) => 'level' === $key ? 0 : 'a1b2c3d4');
        $setVarCalls = [];
        $user->method('setVar')
             ->willReturnCallback(function ($key, $value) use (&$setVarCalls) {
                 $setVarCalls[] = [$key, $value];
             });

        $this->userHandler->method('insert')
                          ->willReturn(false);

        $this->assertFalse($this->handler->activateUser($user));
        // the unsaved activation is undone on the object
        $this->assertSame([['level', 0], ['actkey', 'a1b2c3d4']], array_slice($setVarCalls, 2));
    }

    // =========================================================================
    // getUsersByGroupLink
    // =========================================================================

    public function testGetUsersByGroupLinkReturnsUserIds(): void
    {
        $mockResult = $this->createMockResultSet([
            ['uid' => 10],
            ['uid' => 20],
        ]);

        $this->db->expects($this->once())
                 ->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->with($mockResult)
                 ->willReturn(true);

        $result = $this->handler->getUsersByGroupLink([1]);
        $this->assertSame([10, 20], $result);
    }

    public function testGetUsersByGroupLinkReturnsEmptyOnQueryFailure(): void
    {
        $this->db->method('query')
                 ->willReturn(false);
        $this->db->method('isResultSet')
                 ->willReturn(false);
        // Suppress error logging
        $this->db->method('error')
                 ->willReturn('mock error');
        $this->db->method('errno')
                 ->willReturn(0);

        $result = $this->handler->getUsersByGroupLink([1]);
        $this->assertSame([], $result);
    }

    public function testGetUsersByGroupLinkWithInvalidGroupsReturnsEmpty(): void
    {
        // All IDs are invalid after sanitization
        $result = $this->handler->getUsersByGroupLink([0, -1, 'abc']);
        $this->assertSame([], $result);
    }

    public function testGetUsersByGroupLinkWithEmptyGroupsQueriesAllUsers(): void
    {
        $mockResult = $this->createMockResultSet([
            ['uid' => 1],
        ]);

        $this->db->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->willReturn(true);

        // Empty groups array → no group filter, queries all users
        $result = $this->handler->getUsersByGroupLink([]);
        $this->assertSame([1], $result);
    }

    public function testGetUsersByGroupLinkAsObjectsReturnsUserObjects(): void
    {
        $rows       = [
            ['uid' => 10, 'uname' => 'user10', 'email' => 'a@b.com'],
            ['uid' => 20, 'uname' => 'user20', 'email' => 'c@d.com'],
        ];
        $mockResult = $this->createMockResultSet($rows);

        $this->db->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->willReturn(true);

        $result = $this->handler->getUsersByGroupLink([1], null, true);
        $this->assertCount(2, $result);
        $this->assertInstanceOf(XoopsUser::class, $result[0]);
    }

    public function testGetUsersByGroupLinkAsObjectsWithIdAsKey(): void
    {
        $rows       = [
            ['uid' => 10, 'uname' => 'user10'],
        ];
        $mockResult = $this->createMockResultSet($rows);

        $this->db->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->willReturn(true);

        $result = $this->handler->getUsersByGroupLink([1], null, true, true);
        $this->assertArrayHasKey(10, $result);
        $this->assertInstanceOf(XoopsUser::class, $result[10]);
    }

    // =========================================================================
    // getUserCountByGroupLink
    // =========================================================================

    public function testGetUserCountByGroupLinkReturnsCount(): void
    {
        $mockResult = $this->createMockResultSet([['COUNT(*)' => 5]]);
        $this->db->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->willReturn(true);
        $this->db->method('fetchRow')
                 ->with($mockResult)
                 ->willReturn([5]);

        $result = $this->handler->getUserCountByGroupLink([1]);
        $this->assertSame(5, $result);
    }

    public function testGetUserCountByGroupLinkReturnsZeroOnFailure(): void
    {
        $this->db->method('query')
                 ->willReturn(false);
        $this->db->method('isResultSet')
                 ->willReturn(false);
        $this->db->method('error')
                 ->willReturn('mock error');
        $this->db->method('errno')
                 ->willReturn(0);

        $this->assertSame(0, $this->handler->getUserCountByGroupLink([1]));
    }

    public function testGetUserCountByGroupLinkWithInvalidGroupsReturnsZero(): void
    {
        $this->assertSame(0, $this->handler->getUserCountByGroupLink([0, -5]));
    }

    public function testGetUserCountByGroupLinkWithEmptyGroupsCountsAll(): void
    {
        $mockResult = $this->createMockResultSet([]);
        $this->db->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->willReturn(true);
        $this->db->method('fetchRow')
                 ->willReturn([100]);

        $result = $this->handler->getUserCountByGroupLink([]);
        $this->assertSame(100, $result);
    }

    public function testGetUserCountByGroupLinkReturnsZeroWhenNoRows(): void
    {
        $mockResult = $this->createMockResultSet([]);
        $this->db->method('query')
                 ->willReturn($mockResult);
        $this->db->method('isResultSet')
                 ->willReturn(true);
        $this->db->method('fetchRow')
                 ->willReturn(null);

        $this->assertSame(0, $this->handler->getUserCountByGroupLink([1]));
    }

    // =========================================================================
    // getColumnCharacterLength (partial — uses static factory)
    // =========================================================================

    public function testGetColumnCharacterLengthReturnType(): void
    {
        // This method calls XoopsDatabaseFactory::getDatabaseConnection() internally,
        // which we cannot easily mock. Verify it's declared and callable.
        $ref = new ReflectionMethod(XoopsMemberHandler::class, 'getColumnCharacterLength');
        $this->assertTrue($ref->isPublic());
        $this->assertSame(2, $ref->getNumberOfParameters());
    }

    // =========================================================================
    // Type safety tests
    // =========================================================================

    public function testGetUserCastsZeroId(): void
    {
        // id=0 should still call the handler (the caching key is 0)
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(0)
                          ->willReturn(false);

        $this->assertFalse($this->handler->getUser(0));
    }

    public function testGetUserCastsNegativeId(): void
    {
        $this->userHandler->expects($this->once())
                          ->method('get')
                          ->with(-1)
                          ->willReturn(false);

        $this->assertFalse($this->handler->getUser(-1));
    }

    public function testGetUserCountByGroupCastsToInt(): void
    {
        $this->membershipHandler->expects($this->once())
                                ->method('getCount')
                                ->willReturn(3);

        // Pass a string group_id
        $this->assertSame(3, $this->handler->getUserCountByGroup('5'));
    }

    // =========================================================================
    // Private helper: sanitizeIds (tested indirectly)
    // =========================================================================

    public function testRemoveUsersFromGroupSanitizesMixedInput(): void
    {
        // Only valid positive integer IDs should be kept: 1, 5
        // 0, -1, 'abc', null should be filtered
        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->assertTrue($this->handler->removeUsersFromGroup(1, [1, 0, -1, 'abc', null, 5]));
    }

    public function testRemoveUsersFromGroupAcceptsStringDigits(): void
    {
        // '10' is ctype_digit and should pass
        $this->membershipHandler->expects($this->once())
                                ->method('deleteAll')
                                ->willReturn(true);

        $this->assertTrue($this->handler->removeUsersFromGroup(1, ['10', '20']));
    }

    // =========================================================================
    // Edge cases
    // =========================================================================

    public function testDeleteGroupAndDeleteUserUseCorrectCriteriaField(): void
    {
        // deleteGroup uses 'groupid', deleteUser uses 'uid'
        $group = $this->createStubGroup(42, 'TestGroup');
        $user  = $this->createStubUser(99, 'testuser');

        $groupCriteriaCaptured = null;
        $userCriteriaCaptured  = null;

        $this->membershipHandler->method('deleteAll')
                                ->willReturnCallback(function ($criteria) use (&$groupCriteriaCaptured, &$userCriteriaCaptured) {
                                    static $callCount = 0;
                                    $callCount++;
                                    if ($callCount === 1) {
                                        $groupCriteriaCaptured = $criteria;
                                    } else {
                                        $userCriteriaCaptured = $criteria;
                                    }
                                    return true;
                                });
        $this->groupHandler->method('delete')
                           ->willReturn(true);
        $this->userHandler->method('delete')
                          ->willReturn(true);

        $this->handler->deleteGroup($group);
        $this->handler->deleteUser($user);

        $this->assertInstanceOf(CriteriaElement::class, $groupCriteriaCaptured);
        $this->assertInstanceOf(CriteriaElement::class, $userCriteriaCaptured);
    }

    public function testGetGroupsByUserPreservesGroupOrder(): void
    {
        $g3 = $this->createStubGroup(3, 'Group3');
        $g1 = $this->createStubGroup(1, 'Group1');

        $this->membershipHandler->method('getGroupsByUser')
                                ->willReturn([3, 1]);
        $this->groupHandler->method('getObjects')
                           ->willReturn([1 => $g1, 3 => $g3]);

        $result = $this->handler->getGroupsByUser(10, true);
        // Should follow the original [3, 1] order
        $this->assertSame($g3, $result[0]);
        $this->assertSame($g1, $result[1]);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function loadDependencies(): void
    {
        // Notification constants (required by user.php)
        if (!defined('XOOPS_NOTIFICATION_METHOD_PM')) {
            require_once XOOPS_ROOT_PATH . '/include/notification_constants.php';
        }

        // Load MySQL database class (provides fetchArray/fetchRow)
        require_once XOOPS_ROOT_PATH . '/class/database/mysqldatabase.php';

        // Load the kernel files that define the classes under test
        require_once XOOPS_ROOT_PATH . '/kernel/user.php';
        require_once XOOPS_ROOT_PATH . '/kernel/group.php';
        require_once XOOPS_ROOT_PATH . '/kernel/member.php';
    }

    private function setProtectedProperty(object $object, string $property, $value): void
    {
        $ref = new ReflectionProperty(get_class($object), $property);
        $ref->setAccessible(true);
        $ref->setValue($object, $value);
    }

    /**
     * Create an XoopsGroup stub with getVar returning expected values.
     */
    private function createStubGroup(int $id, string $name): XoopsGroup
    {
        $group = $this->createMock(XoopsGroup::class);
        $group->method('getVar')
              ->willReturnCallback(function ($key) use ($id, $name) {
                  switch ($key) {
                      case 'groupid':
                          return $id;
                      case 'name':
                          return $name;
                      default:
                          return null;
                  }
              });
        return $group;
    }

    /**
     * Create an XoopsUser stub with getVar returning expected values.
     */
    private function createStubUser(int $id, string $uname): XoopsUser
    {
        $user = $this->createMock(XoopsUser::class);
        $user->method('getVar')
             ->willReturnCallback(function ($key) use ($id, $uname) {
                 switch ($key) {
                     case 'uid':
                         return $id;
                     case 'uname':
                         return $uname;
                     default:
                         return null;
                 }
             });
        return $user;
    }

    /**
     * Create an XoopsMembership stub.
     */
    private function createStubMembership(): XoopsMembership
    {
        return $this->createMock(XoopsMembership::class);
    }

    /**
     * Create a mock that simulates a database result set with fetchArray() iteration.
     *
     * @param array $rows Array of associative arrays representing rows
     * @return object A value to pass to db->isResultSet() and db->fetchArray()
     */
    private function createMockResultSet(array $rows)
    {
        // We return a simple stdClass as the result handle.
        // The db mock's fetchArray method uses willReturnOnConsecutiveCalls.
        $result = new \stdClass();

        $fetchReturns   = $rows;
        $fetchReturns[] = false; // End of result set marker

        $this->db->method('fetchArray')
                 ->willReturnOnConsecutiveCalls(...$fetchReturns);

        return $result;
    }
}

/**
 * Listener for core.behavior.user.delete: records the user it is given, or
 * throws the failure it was told to throw.
 */
final class UserDeleteEventSpy
{
    /** @var list<mixed> */
    public static array $deleted = [];

    public static ?\Throwable $failure = null;

    public static function eventCoreBehaviorUserDelete(mixed $args): void
    {
        if (null !== self::$failure) {
            throw self::$failure;
        }
        self::$deleted[] = $args;
    }
}
