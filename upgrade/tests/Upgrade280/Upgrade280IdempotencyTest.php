<?php

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Upgrade280;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Upgrade_280;
use FakeXoopsMySQLDatabase;
use Xoops\Upgrade\UpgradeControl;

require_once __DIR__ . '/support/FakeXoopsMySQLDatabase.php';
require_once dirname(__DIR__, 2) . '/upd_2.7.4-to-2.8.0/index.php';

/**
 * Idempotency gate for the 2.7.3 -> 2.8.0 upgrade patch (P3 spec §4 test 9).
 *
 * All scenarios run against the in-memory FakeXoopsMySQLDatabase double — no real
 * database is opened or mutated, per the "site is live" build constraint.
 */
#[Group('upgrade280')]
final class Upgrade280IdempotencyTest extends TestCase
{
    private function makePatch(FakeXoopsMySQLDatabase $db): Upgrade_280
    {
        $control = new UpgradeControl($db);

        return new Upgrade_280($db, $control);
    }

    #[Test]
    public function virginSchemaReportsAllChecksFalse(): void
    {
        $db    = new FakeXoopsMySQLDatabase();
        $patch = $this->makePatch($db);

        self::assertFalse($patch->check_i18nlocales());
        self::assertFalse($patch->check_i18noverrides());
        self::assertFalse($patch->check_userlanguage());
        self::assertTrue($patch->check_labelkeys(), 'absent optional module tables require no relinking');
    }

    #[Test]
    public function applyMakesAllChecksTrue(): void
    {
        $db    = new FakeXoopsMySQLDatabase();
        $patch = $this->makePatch($db);

        self::assertTrue($patch->apply());

        self::assertTrue($patch->check_i18nlocales());
        self::assertTrue($patch->check_i18noverrides());
        self::assertTrue($patch->check_userlanguage());
        self::assertTrue($patch->check_labelkeys());

        // One CREATE TABLE per new table, one ALTER TABLE each for the users and session columns.
        self::assertCount(4, $db->ddlCalls());
    }

    #[Test]
    public function secondApplyIsANoOpAndIssuesNoDuplicateDdl(): void
    {
        $db    = new FakeXoopsMySQLDatabase();
        $patch = $this->makePatch($db);

        self::assertTrue($patch->apply());
        $ddlAfterFirstApply = $db->ddlCalls();

        // A fresh patch instance mirrors the real UpgradeControl::buildUpgradeQueue()
        // flow, which instantiates a new patch object per request.
        $secondPatch = $this->makePatch($db);
        self::assertTrue($secondPatch->apply(), 'second apply() must not error');

        self::assertSame(
            $ddlAfterFirstApply,
            $db->ddlCalls(),
            'second apply() must not issue any further CREATE TABLE / ALTER TABLE'
        );

        self::assertTrue($secondPatch->check_i18nlocales());
        self::assertTrue($secondPatch->check_i18noverrides());
        self::assertTrue($secondPatch->check_userlanguage());
        self::assertTrue($secondPatch->check_labelkeys());
    }

    #[Test]
    public function unreadableInformationSchemaYieldsZeroExecCallsAndNoBlindDdl(): void
    {
        $db                     = new FakeXoopsMySQLDatabase();
        $db->infoSchemaReadable = false;
        $patch                  = $this->makePatch($db);

        self::assertFalse($patch->check_i18nlocales());
        self::assertFalse($patch->check_i18noverrides());
        self::assertFalse($patch->check_userlanguage());

        // apply_* logs a contained E_USER_WARNING when the schema cannot be read;
        // that diagnostic is expected here, not a test failure.
        set_error_handler(static fn (int $errno, string $errstr): bool => true, E_USER_WARNING);
        try {
            $result = $patch->apply();
        } finally {
            restore_error_handler();
        }

        self::assertFalse($result, 'apply() must fail rather than issue blind DDL');
        self::assertSame([], $db->execLog, 'zero exec() calls when information_schema cannot be read');
    }

    #[Test]
    public function theSessionColumnGrowsOnlyOnce(): void
    {
        $db    = new FakeXoopsMySQLDatabase();
        $patch = $this->makePatch($db);

        self::assertFalse($patch->check_sessiondata());
        self::assertTrue($patch->apply_sessiondata());
        self::assertTrue($patch->check_sessiondata());
        self::assertTrue($patch->apply_sessiondata());
        self::assertCount(1, $db->execLog);
    }

    #[Test]
    public function aPreferenceThatCannotBeReadIsNotAddedAgain(): void
    {
        $db                 = new FakeXoopsMySQLDatabase();
        $db->configReadable = false;
        $patch              = $this->makePatch($db);

        self::assertFalse($patch->check_adminsession());
        self::assertFalse($patch->apply_adminsession());
        self::assertSame([], $db->execLog);
    }

    /** @return array<string, array{0: ?int, 1: int}> options before, statements */
    public static function adminSessionPreferences(): array
    {
        return ['missing' => [null, 3], 'interrupted before the choices' => [0, 2], 'interrupted between the choices' => [2, 2], 'complete' => [5, 0]];
    }

    #[Test]
    #[DataProvider('adminSessionPreferences')]
    public function theSignInTimeOfAdministratorsIsAddedOnce(?int $options, int $statements): void
    {
        $db                      = new FakeXoopsMySQLDatabase();
        $db->adminSessionOptions = $options;
        $patch                   = $this->makePatch($db);

        self::assertSame(5 === $options, $patch->check_adminsession());
        self::assertTrue($patch->apply_adminsession());
        self::assertTrue($patch->check_adminsession());
        self::assertSame(5, $db->adminSessionOptions);
        self::assertCount($statements, $db->execLog);
    }

    /** @return array<string, array{0: ?string, 1: ?string}> */
    public static function adminThemes(): array
    {
        return [
            'Transition is removed' => ['transition', 'modern'],
            'Dark is removed'       => ['dark', 'modern'],
            'Modern stays'          => ['modern', 'modern'],
            'Default stays'         => ['default', 'default'],
            'a theme of the site'   => ['mytheme', 'mytheme'],
            'no preference'         => [null, null],
        ];
    }

    #[Test]
    #[DataProvider('adminThemes')]
    public function onlyARemovedAdminThemeIsReplaced(?string $before, ?string $after): void
    {
        $db             = new FakeXoopsMySQLDatabase();
        $db->adminTheme = $before;
        $patch          = $this->makePatch($db);

        self::assertSame($before === $after, $patch->check_admintheme());
        self::assertTrue($patch->apply_admintheme());
        self::assertSame($after, $db->adminTheme);
        self::assertTrue($patch->check_admintheme());
    }
}
