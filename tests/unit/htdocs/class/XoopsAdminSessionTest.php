<?php

declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/XoopsAdminSession.php';
require_once XOOPS_ROOT_PATH . '/include/unlocksession.php';

/**
 * @category  Test
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsAdminSessionTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const LIFETIME = 14400;

    /** @return array<string, mixed> a session whose last request was some seconds ago */
    private static function session(int $ago = 0, bool $admin = true): array
    {
        $session = ['xoopsUserId' => 5, 'xoopsUserGroups' => [1, 2], 'XOOPS_TOKEN_SESSION' => [['id' => 'x', 'token' => 'known', 'expire' => self::NOW + 100]]];

        return \XoopsAdminSession::note($session, self::NOW - $ago, [1, 2], static fn(array $groups): bool => $admin);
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
        self::assertSame($seconds, \XoopsAdminSession::lifetime($config));
    }

    #[Test]
    public function theTimeCountsFromTheLastRequest(): void
    {
        $session = self::session(self::LIFETIME + 60); // the note can be a minute older than the request

        self::assertSame($session, \XoopsAdminSession::expire($session, self::NOW, self::LIFETIME));
    }

    #[Test]
    public function aLockedSessionShowsNothingOfTheAccount(): void
    {
        $session = \XoopsAdminSession::expire(self::session(self::LIFETIME + 61), self::NOW, self::LIFETIME);

        self::assertCount(1, $session);
        self::assertArrayNotHasKey('xoopsUserId', $session);
        self::assertSame(5, \XoopsAdminSession::locked($session, self::NOW)['uid'] ?? null);
        self::assertSame(\XoopsAdminSession::KEEP_LOCKED - 61, \XoopsAdminSession::keepFor($session, self::NOW, self::LIFETIME));
    }

    #[Test]
    public function unlockingBringsEverythingBack(): void
    {
        $before = self::session(self::LIFETIME + 61);
        $locked = \XoopsAdminSession::locked(\XoopsAdminSession::expire($before, self::NOW, self::LIFETIME), self::NOW);
        self::assertNotNull($locked);

        $after = \XoopsAdminSession::unlock($locked, self::NOW);

        self::assertSame($before['XOOPS_TOKEN_SESSION'], $after['XOOPS_TOKEN_SESSION']);
        self::assertSame(5, $after['xoopsUserId']);
        self::assertSame($after, \XoopsAdminSession::expire($after, self::NOW + self::LIFETIME, self::LIFETIME));
    }

    #[Test]
    public function aLockEndsAfterThreeDaysAndAfterFiveWrongPasswords(): void
    {
        $session = \XoopsAdminSession::expire(self::session(self::LIFETIME + 61), self::NOW, self::LIFETIME);
        $later   = self::NOW + \XoopsAdminSession::KEEP_LOCKED;
        self::assertSame([], \XoopsAdminSession::expire($session, $later, self::LIFETIME));
        self::assertSame([], \XoopsAdminSession::expire(self::session(self::LIFETIME + \XoopsAdminSession::KEEP_LOCKED), self::NOW, self::LIFETIME));

        for ($i = 1; $i < \XoopsAdminSession::MAX_ATTEMPTS; ++$i) {
            $session = \XoopsAdminSession::refuse($session);
            self::assertNotNull(\XoopsAdminSession::locked($session, self::NOW), "try $i");
        }
        self::assertSame([], \XoopsAdminSession::refuse($session));
    }

    #[Test]
    public function membersKeepTheirTime(): void
    {
        $session = self::session(self::LIFETIME + 1, false);

        self::assertSame($session, \XoopsAdminSession::expire($session, self::NOW, self::LIFETIME));
        self::assertSame(0, \XoopsAdminSession::keepFor($session, self::NOW, self::LIFETIME));
        self::assertSame(0, \XoopsAdminSession::keepFor([], self::NOW, self::LIFETIME));
    }

    #[Test]
    public function theRightsAreCheckedAgainWhenTheGroupsChange(): void
    {
        $asked   = 0;
        $rights  = static function (array $groups) use (&$asked): bool {
            ++$asked;

            return in_array(1, $groups, true);
        };
        $session = \XoopsAdminSession::note(['xoopsUserId' => 5], self::NOW, [1, 2], $rights);
        $session = \XoopsAdminSession::note($session, self::NOW + 100, [1, 2], $rights);
        self::assertSame(1, $asked);
        self::assertGreaterThan(0, \XoopsAdminSession::keepFor($session, self::NOW + 100, self::LIFETIME));

        $session = \XoopsAdminSession::note($session, self::NOW + 110, [2], $rights);
        self::assertSame(2, $asked);
        self::assertSame(0, \XoopsAdminSession::keepFor($session, self::NOW + 110, self::LIFETIME));

        \XoopsAdminSession::note($session, self::NOW + 1000, [2], $rights);
        self::assertSame(3, $asked);
    }

    #[Test]
    public function onlyAFormOfThisSessionIsRecognized(): void
    {
        $locked = \XoopsAdminSession::locked(\XoopsAdminSession::expire(self::session(self::LIFETIME + 61), self::NOW, self::LIFETIME), self::NOW);
        self::assertNotNull($locked);

        self::assertTrue(\XoopsAdminSession::ownsForm($locked, ['title' => 'x', 'XOOPS_TOKEN_REQUEST' => 'known']));
        self::assertFalse(\XoopsAdminSession::ownsForm($locked, ['XOOPS_TOKEN_REQUEST' => 'other']));
        self::assertFalse(\XoopsAdminSession::ownsForm($locked, ['XOOPS_TOKEN_REQUEST' => ['known'], 'OTHER_REQUEST' => 'known', 'title' => 'known']));
    }

    #[Test]
    public function rememberMeKeepsOnlyTheTokensOfTheSameAccount(): void
    {
        $locked = \XoopsAdminSession::locked(\XoopsAdminSession::expire(self::session(self::LIFETIME + 61), self::NOW, self::LIFETIME), self::NOW);
        self::assertNotNull($locked);

        self::assertSame(['xoopsUserId', 'XOOPS_TOKEN_SESSION'], array_keys(\XoopsAdminSession::keepTokens(['xoopsUserId' => 5], $locked)));
        self::assertSame(['xoopsUserId' => 6], \XoopsAdminSession::keepTokens(['xoopsUserId' => 6], $locked));
    }

    #[Test]
    public function thePasswordPageCarriesTheFieldsAsTheyWereTyped(): void
    {
        $fields = ['text' => "line 1\r\n<b>\"2\"</b> &amp; ü", 'list' => ['a', 'k' => ['deep' => '0']], 'xoops_unlock_pass' => 'secret', 'xoops_unlock' => '1'];
        $html   = xoops_unlock_hidden_fields($fields);

        preg_match_all('/name="([^"]*)" value="([^"]*)"/', $html, $found);
        self::assertSame(['text', 'list[0]', 'list[k][deep]'], $found[1]);
        self::assertSame([$fields['text'], 'a', '0'], array_map(static fn(string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $found[2]));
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
