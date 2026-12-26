<?php

declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/XoopsSessionLock.php';
require_once XOOPS_ROOT_PATH . '/include/unlocksession.php';

/**
 * @category  Test
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsSessionLockTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const LIFETIME = 14400;

    private const TIMES = ['member' => 900, 'admin' => self::LIFETIME];

    /** @return array<string, mixed> a session whose last request was some seconds ago */
    private static function session(int $ago = 0, bool $admin = true): array
    {
        $session = ['xoopsUserId' => 5, 'xoopsUserGroups' => [1, 2], 'XOOPS_TOKEN_SESSION' => [['id' => 'x', 'token' => 'known', 'expire' => self::NOW + 100]]];

        return \XoopsSessionLock::note($session, self::NOW - $ago, [1, 2], static fn(array $groups): bool => $admin);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: int}> */
    public static function preferences(): array
    {
        return [
            'before the upgrade' => [[], 14400],
            'eight hours'        => [['admin_session_expire' => '480'], 28800],
            'never below 1 hour' => [['admin_session_expire' => 5], 3600],
            'not a number'       => [['admin_session_expire' => 'x'], 14400],
        ];
    }

    /** @param array<string, mixed> $config */
    #[Test]
    #[DataProvider('preferences')]
    public function lifetimeFollowsThePreference(array $config, int $seconds): void
    {
        self::assertSame(['member' => 1440, 'admin' => $seconds], \XoopsSessionLock::times($config, 1440));
    }

    #[Test]
    public function theTimeCountsFromTheLastRequest(): void
    {
        $session = self::session(self::LIFETIME + 60); // the note can be a minute older than the request

        self::assertSame($session, \XoopsSessionLock::expire($session, self::NOW, self::TIMES));
    }

    #[Test]
    public function aLockedSessionShowsNothingOfTheAccount(): void
    {
        $session = \XoopsSessionLock::expire(self::session(self::LIFETIME + 61), self::NOW, self::TIMES);

        self::assertCount(1, $session);
        self::assertArrayNotHasKey('xoopsUserId', $session);
        self::assertSame(5, \XoopsSessionLock::locked($session, self::NOW)['uid'] ?? null);
        self::assertSame(\XoopsSessionLock::KEEP_ADMIN - 61, \XoopsSessionLock::keepFor($session, self::NOW, self::TIMES));
    }

    #[Test]
    public function unlockingBringsEverythingBack(): void
    {
        $before = self::session(self::LIFETIME + 61);
        $locked = \XoopsSessionLock::locked(\XoopsSessionLock::expire($before, self::NOW, self::TIMES), self::NOW);
        self::assertNotNull($locked);

        $after = \XoopsSessionLock::unlock($locked, self::NOW);

        self::assertSame($before['XOOPS_TOKEN_SESSION'], $after['XOOPS_TOKEN_SESSION']);
        self::assertSame(5, $after['xoopsUserId']);
        self::assertSame($after, \XoopsSessionLock::expire($after, self::NOW + self::LIFETIME, self::TIMES));
    }

    #[Test]
    public function aLockEndsAfterThreeDaysAndAfterFiveWrongPasswords(): void
    {
        $session = \XoopsSessionLock::expire(self::session(self::LIFETIME + 61), self::NOW, self::TIMES);
        $later   = self::NOW + \XoopsSessionLock::KEEP_ADMIN;
        self::assertSame([], \XoopsSessionLock::expire($session, $later, self::TIMES));
        self::assertSame([], \XoopsSessionLock::expire(self::session(self::LIFETIME + \XoopsSessionLock::KEEP_ADMIN), self::NOW, self::TIMES));

        for ($i = 1; $i < \XoopsSessionLock::MAX_ATTEMPTS; ++$i) {
            $session = \XoopsSessionLock::refuse($session);
            self::assertNotNull(\XoopsSessionLock::locked($session, self::NOW), "try $i");
        }
        self::assertSame([], \XoopsSessionLock::refuse($session));
    }

    #[Test]
    public function membersKeepTheirTimeAndAreLockedForADay(): void
    {
        $session = self::session(900 + 60, false);
        self::assertFalse(\XoopsSessionLock::isAdministrator($session));
        self::assertSame($session, \XoopsSessionLock::expire($session, self::NOW, self::TIMES));
        self::assertSame(900 + \XoopsSessionLock::KEEP_MEMBER, \XoopsSessionLock::keepFor($session, self::NOW, self::TIMES));

        $locked = \XoopsSessionLock::expire(self::session(900 + 61, false), self::NOW, self::TIMES);
        self::assertSame(5, \XoopsSessionLock::locked($locked, self::NOW)['uid'] ?? null);
        self::assertSame([], \XoopsSessionLock::expire($locked, self::NOW + \XoopsSessionLock::KEEP_MEMBER, self::TIMES));
        self::assertSame(0, \XoopsSessionLock::keepFor([], self::NOW, self::TIMES), 'guests keep the usual time');
    }

    #[Test]
    public function theRightsAreCheckedAgainWhenTheGroupsChange(): void
    {
        $asked   = 0;
        $rights  = static function (array $groups) use (&$asked): bool {
            ++$asked;

            return in_array(1, $groups, true);
        };
        $session = \XoopsSessionLock::note(['xoopsUserId' => 5], self::NOW, [1, 2], $rights);
        $session = \XoopsSessionLock::note($session, self::NOW + 100, [1, 2], $rights);
        self::assertSame(1, $asked);
        self::assertGreaterThan(0, \XoopsSessionLock::keepFor($session, self::NOW + 100, self::TIMES));

        $session = \XoopsSessionLock::note($session, self::NOW + 110, [2], $rights);
        self::assertSame(2, $asked);
        self::assertSame(900 + \XoopsSessionLock::KEEP_MEMBER, \XoopsSessionLock::keepFor($session, self::NOW + 110, self::TIMES));

        \XoopsSessionLock::note($session, self::NOW + 1000, [2], $rights);
        self::assertSame(3, $asked);
    }

    #[Test]
    public function onlyAFormOfThisSessionIsRecognized(): void
    {
        $locked = \XoopsSessionLock::locked(\XoopsSessionLock::expire(self::session(self::LIFETIME + 61), self::NOW, self::TIMES), self::NOW);
        self::assertNotNull($locked);

        self::assertTrue(\XoopsSessionLock::ownsForm($locked, ['title' => 'x', 'XOOPS_TOKEN_REQUEST' => 'known']));
        self::assertFalse(\XoopsSessionLock::ownsForm($locked, ['XOOPS_TOKEN_REQUEST' => 'other']));
        self::assertFalse(\XoopsSessionLock::ownsForm($locked, ['XOOPS_TOKEN_REQUEST' => ['known'], 'OTHER_REQUEST' => 'known', 'title' => 'known']));
    }

    #[Test]
    public function rememberMeKeepsOnlyTheTokensOfTheSameAccount(): void
    {
        $locked = \XoopsSessionLock::locked(\XoopsSessionLock::expire(self::session(self::LIFETIME + 61), self::NOW, self::TIMES), self::NOW);
        self::assertNotNull($locked);

        self::assertSame(['xoopsUserId', 'XOOPS_TOKEN_SESSION'], array_keys(\XoopsSessionLock::keepTokens(['xoopsUserId' => 5], $locked)));
        self::assertSame(['xoopsUserId' => 6], \XoopsSessionLock::keepTokens(['xoopsUserId' => 6], $locked));
    }

    #[Test]
    public function thePasswordPageCarriesTheFieldsAsTheyWereTyped(): void
    {
        $fields = ['text' => "line 1\r\n<b>\"2\"</b> &amp; ü", 'list' => ['a', 'k' => ['deep' => '0']], 'xoops_unlock_pass' => 'secret', 'xoops_unlock' => '1'];

        self::assertSame([
            ['name' => 'text', 'value' => $fields['text']],
            ['name' => 'list[0]', 'value' => 'a'],
            ['name' => 'list[k][deep]', 'value' => '0'],
        ], xoops_unlock_fields($fields));
    }

    #[Test]
    public function thePageOnlyLeadsToThisSite(): void
    {
        $saved = $_SERVER['REQUEST_URI'] ?? null;
        try {
            foreach (['//evil.example/admin.php', '/\\evil.example/admin.php', "/\t/evil.example/admin.php"] as $address) {
                $_SERVER['REQUEST_URI'] = $address;
                self::assertSame(parse_url(XOOPS_URL, PHP_URL_HOST), parse_url(xoops_unlock_url(), PHP_URL_HOST), $address);
            }
        } finally {
            if (null === $saved) {
                unset($_SERVER['REQUEST_URI']);
            } else {
                $_SERVER['REQUEST_URI'] = $saved;
            }
        }
    }
}
