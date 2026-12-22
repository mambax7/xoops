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

namespace Tests\Unit\Include;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RedirectHeaderException;

/**
 * Executes include/loginsession.php. The file is loaded, as written, into an
 * isolated namespace where every collaborator (auth factory, member and
 * notification handlers, preload, session handler, cookie and key helpers)
 * is a spy that records its call in order, so the helpers' behaviour is
 * proven by running them rather than by matching their source text.
 *
 * Each test runs in its own process: the helpers need site constants the
 * bootstrap does not define, and the file can be evaluated only once.
 *
 * @category  XoopsTest
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class LoginSessionBehaviourTest extends TestCase
{
    private const NS = 'Tests\\Unit\\Include\\LoginSessionSandbox';

    private string $emptyInclude = '';

    protected function setUp(): void
    {
        defined('XOOPS_COOKIE_DOMAIN') || define('XOOPS_COOKIE_DOMAIN', 'localhost');
        defined('_US_NOACTTPADM') || define('_US_NOACTTPADM', 'Not activated');
        defined('_US_LOGGINGU') || define('_US_LOGGINGU', 'Logging in as %s');
        defined('_US_2FA_PROMPT') || define('_US_2FA_PROMPT', 'Second step');
        defined('_US_2FA_STARTAGAIN') || define('_US_2FA_STARTAGAIN', 'Start again');
        defined('_US_2FA_UNAVAILABLE') || define('_US_2FA_UNAVAILABLE', 'Unavailable');

        $this->emptyInclude = (string) tempnam(sys_get_temp_dir(), 'xoops-auth-');
        file_put_contents($this->emptyInclude, '<?php');
        $GLOBALS['xoops'] = new class($this->emptyInclude) {
            public function __construct(private string $file)
            {
            }

            public function path(string $p): string
            {
                return $this->file;
            }
        };
        $GLOBALS['sandboxLog']          = [];
        $GLOBALS['sandboxAuthResult']   = false;
        $GLOBALS['sandboxInsertResult'] = true;
        $GLOBALS['sandboxKey']          = null;
        $GLOBALS['sandboxRow']          = null;
        $GLOBALS['sandboxRotate']       = true;
        $GLOBALS['sandboxRotateChangesId'] = true;
        $GLOBALS['sandboxSessionId']    = 'anonymous-id';
        $GLOBALS['sandboxRemembered']   = false;
        $GLOBALS['sandboxRetired']      = true;
        $GLOBALS['sandboxIssued']       = true;
        $GLOBALS['sandboxLive']         = true;
        $GLOBALS['sandboxHasTokens']    = true;
        $GLOBALS['sess_handler']        = new class {
            public function regenerate_id(bool $delete): bool
            {
                $GLOBALS['sandboxLog'][] = 'regenerate_id:uid=' . ($_SESSION['xoopsUserId'] ?? 'none');
                if ('throws' === $GLOBALS['sandboxRotate']) {
                    throw new \ErrorException('session store unavailable');
                }
                // with rotation turned off, the real handler reports success and keeps the id
                if ($GLOBALS['sandboxRotate'] && $GLOBALS['sandboxRotateChangesId']) {
                    $GLOBALS['sandboxSessionId'] = 'rotated-id';
                }
                return $GLOBALS['sandboxRotate'];
            }
        };
        $GLOBALS['xoopsConfig'] = [
            'closesite'         => 0,
            'closesite_okgrp'   => [],
            'theme_set_allowed' => ['default'],
            'usercookie'        => 'xoops_user',
        ];
        $_SESSION = ['xoopsUserId' => 'stale', 'other' => 'stale'];
        $this->loadSandbox();
    }

    protected function tearDown(): void
    {
        if (is_file($this->emptyInclude)) {
            unlink($this->emptyInclude);
        }
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function rotationFailureNeverEstablishesPendingOrAuthenticatedState(): void
    {
        $GLOBALS['sandboxRotate'] = false;
        $user = $this->user();
        // the two redirecting entry points redirect; the callable one throws
        $contracts = [
            'xoops_login_begin_challenge'    => [RedirectHeaderException::class, _US_2FA_UNAVAILABLE],
            'xoops_login_establish_session'  => [RedirectHeaderException::class, _US_2FA_UNAVAILABLE],
            'xoops_login_set_session'        => [\RuntimeException::class, 'Session rotation failed'],
        ];
        foreach ($contracts as $name => [$exception, $message]) {
            $_SESSION = ['xoopsUserId' => 'stale'];
            $fn = self::NS . '\\' . $name;
            try {
                if ($name === 'xoops_login_begin_challenge') {
                    $fn($user, 'enrolled', 'gen', true, '');
                } elseif ($name === 'xoops_login_set_session') {
                    $fn($user, 'gen', true);
                } else {
                    $fn($user, false, '');
                }
                self::fail($name . ': rotation failure was accepted');
            } catch (RedirectHeaderException | \RuntimeException $e) {
                self::assertInstanceOf($exception, $e, $name);
                self::assertSame($message, $e->getMessage(), $name);
            }
            self::assertSame([], $_SESSION, $name);
        }
        self::assertNotContains('insertUser:5', $GLOBALS['sandboxLog']);
        self::assertNotContains('event:core.behavior.user.login:uid=5', $GLOBALS['sandboxLog']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCompletionThatCannotRotateStillReportsTheCookieTheChallengeCouldNotRetire(): void
    {
        $GLOBALS['sandboxRotate'] = false;
        $fn = self::NS . '\\xoops_login_establish_session';
        foreach ([false => true, true => false] as $retired => $warned) {
            $_SESSION = ['xoopsUserId' => 'stale'];
            try {
                $fn($this->user(), false, '', null, (bool) $retired);
                self::fail('expected a redirect');
            } catch (RedirectHeaderException $e) {
                self::assertStringStartsWith(_US_2FA_UNAVAILABLE, $e->getMessage());
                self::assertSame($warned, str_contains($e->getMessage(), 'could not be cleared'), var_export((bool) $retired, true));
            }
        }
    }

    /** @return array<string, array{array<string, string>, bool}> headers => refused */
    public static function signInRequestHeaders(): array
    {
        return [
            'no browser headers (non-browser client)'          => [[], false],
            'Sec-Fetch-Site same-origin'                       => [['HTTP_SEC_FETCH_SITE' => 'same-origin'], false],
            'Sec-Fetch-Site none (typed address)'              => [['HTTP_SEC_FETCH_SITE' => 'none'], false],
            'Sec-Fetch-Site same-origin, Origin null'          => [['HTTP_SEC_FETCH_SITE' => 'same-origin', 'HTTP_ORIGIN' => 'null'], false],
            'Sec-Fetch-Site cross-site, Origin forged'         => [['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'http://localhost'], true],
            'Sec-Fetch-Site same-site (sibling host)'          => [['HTTP_SEC_FETCH_SITE' => 'same-site'], true],
            'Origin null, no Referer (sandboxed frame)'        => [['HTTP_ORIGIN' => 'null'], true],
            'Origin null, same-site Referer'                   => [['HTTP_ORIGIN' => 'null', 'HTTP_REFERER' => 'http://localhost/user.php'], true],
            'Origin of this site'                              => [['HTTP_ORIGIN' => 'http://localhost'], false],
            'Origin of another site'                           => [['HTTP_ORIGIN' => 'http://evil.test'], true],
            'Origin sharing a prefix'                          => [['HTTP_ORIGIN' => 'http://localhost.evil.test'], true],
            'Referer only, this site'                          => [['HTTP_REFERER' => 'http://localhost/user.php'], false],
            'Referer only, another site'                       => [['HTTP_REFERER' => 'http://evil.test/'], true],
        ];
    }

    /**
     * Every browser sign-in (user.php, the popup, two-factor reauthentication)
     * passes through xoops_login_authenticate(): a forged cross-site POST stops
     * there, before any provider is asked.
     *
     * @param array<string, string> $headers
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[\PHPUnit\Framework\Attributes\DataProvider('signInRequestHeaders')]
    public function aCrossSiteSignInIsRefusedBeforeAnyProviderIsAsked(array $headers, bool $refused): void
    {
        foreach (['HTTP_SEC_FETCH_SITE', 'HTTP_ORIGIN', 'HTTP_REFERER'] as $name) {
            unset($_SERVER[$name]);
        }
        $_SERVER = $headers + $_SERVER;
        // same scheme, host and port as XOOPS_URL (http://localhost)
        $GLOBALS['xoopsSecurity'] = new class {
            public function isSameOrigin(string $url): bool
            {
                $p = parse_url($url);

                return is_array($p) && ($p['scheme'] ?? '') === 'http' && ($p['host'] ?? '') === 'localhost' && (int) ($p['port'] ?? 80) === 80;
            }
        };
        $GLOBALS['sandboxAuthResult'] = false;

        self::assertFalse((self::NS . '\\xoops_login_authenticate')('alice', 'pw'));
        self::assertSame($refused ? [] : ['loadLanguage:auth', 'authenticate:alice'], $GLOBALS['sandboxLog']);
    }

    #[Test]
    public function everyBrowserSignInPathUsesTheCheckedAuthenticator(): void
    {
        $root = dirname(__DIR__, 4);
        foreach (['htdocs/include/checklogin.php', 'extras/login.php', 'htdocs/include/twofactor.php'] as $file) {
            self::assertStringContainsString('xoops_login_authenticate(', (string) file_get_contents($root . '/' . $file), $file);
        }
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function wrongCredentialsReturnFalseAndWriteNothing(): void
    {
        $GLOBALS['sandboxAuthResult'] = false;
        $fn = self::NS . '\\xoops_login_authenticate';

        self::assertFalse($fn('alice', 'wrong'));
        self::assertSame(['loadLanguage:auth', 'authenticate:alice'], $GLOBALS['sandboxLog']);
        self::assertSame(['xoopsUserId' => 'stale', 'other' => 'stale'], $_SESSION);
    }

    /**
     * Registration stores the password as typed; login used to read it
     * trimmed and markup-stripped, and PHP 8.6 also trims a form feed.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function postedPasswords(): array
    {
        $formFeed = PHP_VERSION_ID >= 80600 ? ["\fpw-example\f", 'pw-example'] : ["\fpw-example\f"];

        return [
            'plain'                 => ['pw-example', ['pw-example']],
            'surrounding spaces'    => [' pw-example ', [' pw-example ', 'pw-example']],
            'markup'                => ['a<b>c-example', ['a<b>c-example', 'ac-example']],
            'boundary form feed'    => ["\fpw-example\f", $formFeed],
            'spaces only'           => ['   ', ['   ']],
            // A NUL byte: bcrypt cannot hash one and stops verifying at one,
            // and a directory bind throws on one. No candidate at all, not
            // even the filtered form (which trims a boundary NUL): the first
            // candidate is the one a directory provider is asked with, and it
            // must be the password as typed.
            'boundary NUL'          => ["pw-example\0", []],
            'interior NUL'          => ["pw\0example", []],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[\PHPUnit\Framework\Attributes\DataProvider('postedPasswords')]
    public function thePostedPasswordComesAsTypedFirstThenInItsLegacyForm(string $posted, array $expected): void
    {
        $_POST = ['pass' => $posted];
        $fn    = self::NS . '\\xoops_login_posted_passwords';

        $candidates = $fn('pass');
        self::assertSame($expected, $candidates);
        if ([] === $expected) {
            return;
        }
        // The first candidate is exactly what register.php hashes, and what a
        // directory provider is asked with: never a transformed password.
        self::assertSame(
            \Xmf\Request::getVar('pass', '', 'POST', 'string', \Xmf\Request::MASK_ALLOW_RAW | \Xmf\Request::MASK_NO_TRIM),
            $candidates[0]
        );
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aMissingEmptyOrArrayPasswordGivesNoCandidates(): void
    {
        $fn = self::NS . '\\xoops_login_posted_passwords';

        $_POST = [];
        self::assertSame([], $fn('pass'));
        $_POST = ['pass' => ''];
        self::assertSame([], $fn('pass'));
        $_POST = ['pass' => ['pw-example']];
        self::assertSame([], $fn('pass'));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theLocalProviderTriesTheLegacyFormAfterThePasswordAsTyped(): void
    {
        $user                             = $this->user();
        $GLOBALS['sandboxAuthResult']     = $user;
        $GLOBALS['sandboxAcceptPassword'] = 'pw-example';
        $fn = self::NS . '\\xoops_login_authenticate';

        self::assertSame($user, $fn('alice', ' pw-example ', 'pw-example'));
        self::assertSame([' pw-example ', 'pw-example'], $GLOBALS['sandboxPasswords']);

        // A match on the password as typed stops there.
        $GLOBALS['sandboxPasswords']      = [];
        $GLOBALS['sandboxAcceptPassword'] = ' pw-example ';
        self::assertSame($user, $fn('alice', ' pw-example ', 'pw-example'));
        self::assertSame([' pw-example '], $GLOBALS['sandboxPasswords']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aDirectoryProviderIsAskedOnlyWithThePasswordAsTyped(): void
    {
        // A second failed bind would count against the directory's lockout,
        // and the legacy form exists only for hashes XOOPS stored itself.
        $GLOBALS['sandboxProvider']       = 'ldap';
        $GLOBALS['sandboxAuthResult']     = $this->user();
        $GLOBALS['sandboxAcceptPassword'] = 'pw-example';
        $fn = self::NS . '\\xoops_login_authenticate';

        self::assertFalse($fn('alice', ' pw-example ', 'pw-example'));
        self::assertSame([' pw-example '], $GLOBALS['sandboxPasswords']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anUnactivatedAccountIsRedirectedWithoutASession(): void
    {
        $GLOBALS['sandboxAuthResult'] = $this->user(level: 0);
        $fn = self::NS . '\\xoops_login_authenticate';
        try {
            $fn('alice', 'pw');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(XOOPS_URL . '/index.php', $e->url);
            self::assertSame(_US_NOACTTPADM, $e->getMessage());
        }
        self::assertSame(['xoopsUserId' => 'stale', 'other' => 'stale'], $_SESSION);
        self::assertSame(['loadLanguage:auth', 'authenticate:alice'], $GLOBALS['sandboxLog']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aClosedSiteAdmitsOnlyTheAllowedGroupsAndAdministrators(): void
    {
        $GLOBALS['xoopsConfig']['closesite']       = 1;
        $GLOBALS['xoopsConfig']['closesite_okgrp'] = [7];
        $fn = self::NS . '\\xoops_login_authenticate';

        $GLOBALS['sandboxAuthResult'] = $this->user(groups: [3]);
        try {
            $fn('alice', 'pw');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(_NOPERM, $e->getMessage());
        }

        $allowed                      = $this->user(groups: [3, 7]);
        $GLOBALS['sandboxAuthResult'] = $allowed;
        self::assertSame($allowed, $fn('alice', 'pw'));

        $admin                        = $this->user(groups: [XOOPS_GROUP_ADMIN]);
        $GLOBALS['sandboxAuthResult'] = $admin;
        self::assertSame($admin, $fn('alice', 'pw'));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aSuccessfulCheckReturnsTheAdapterObjectWithoutSessionOrLoginStateWrites(): void
    {
        $user                         = $this->user();
        $GLOBALS['sandboxAuthResult'] = $user;
        $fn = self::NS . '\\xoops_login_authenticate';

        self::assertSame($user, $fn('alice', 'pw'));
        self::assertSame(['loadLanguage:auth', 'authenticate:alice'], $GLOBALS['sandboxLog']);
        self::assertSame([], $user->writes, 'authenticate must not set anything on the account');
        self::assertSame(['xoopsUserId' => 'stale', 'other' => 'stale'], $_SESSION);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function establishingASessionRunsEveryStepInOrderAndRedirectsHome(): void
    {
        $user = $this->user();
        $fn   = self::NS . '\\xoops_login_establish_session';
        try {
            $fn($user, false, '');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(XOOPS_URL . '/index.php', $e->url);
            self::assertSame(sprintf(_US_LOGGINGU, 'alice'), $e->getMessage());
        }
        self::assertSame([
            'getRow:5',
            'regenerate_id:uid=stale',              // rotation must succeed before any account writes
            'setVar:last_login',
            'insertUser:5',
            'event:core.behavior.user.login:uid=5', // ... and the new one is seeded before the event
            'retirePresented:5:any-account',         // unticked: the presented cookie, whoever's, is retired, nothing issued
            'setcookie:xoops_user:expire',
            'setcookie:xoops_user:expire',
            'doLoginMaintenance:5',
        ], $GLOBALS['sandboxLog']);
        self::assertSame(['xoopsUserId' => 5, 'xoopsUserGroups' => [2], 'xoopsUserPfp' => 'sfp-of-$2y$hash', 'xoops2faGeneration' => '', 'xoops2faVerified' => false, 'xoopsUserTheme' => 'default'], $_SESSION);
        self::assertGreaterThan(0, $user->vars['last_login']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aRememberRequestRetiresThePresentedCookieThenIssuesANewOne(): void
    {
        $e   = $this->establish($this->user(), true);
        $log = $GLOBALS['sandboxLog'];
        $retire = array_search('retirePresented:5:any-account', $log, true);
        $issue  = array_search('issueRemember:5:', $log, true);
        self::assertIsInt($retire);
        self::assertIsInt($issue);
        self::assertLessThan($issue, $retire);
        self::assertNotContains('setcookie:xoops_user:expire', $log);
        self::assertSame(1, $e->time);
        self::assertSame(sprintf(_US_LOGGINGU, 'alice'), $e->getMessage());
    }

    /**
     * The password sign-in stands, but no cookie is issued beside one the
     * server may still accept: the local one is expired and the visitor told.
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aPresentedCookieThatCannotBeRetiredBlocksIssuanceAndIsReported(): void
    {
        $GLOBALS['sandboxRetired'] = false;
        $e   = $this->establish($this->user(), true);
        $log = $GLOBALS['sandboxLog'];
        self::assertSame(5, $_SESSION['xoopsUserId']);
        self::assertSame([], array_filter($log, static fn (string $l): bool => str_starts_with($l, 'issueRemember:')));
        self::assertCount(2, array_keys($log, 'setcookie:xoops_user:expire', true));
        self::assertSame(5, $e->time);
        self::assertStringStartsWith(sprintf(_US_LOGGINGU, 'alice') . '<br>', $e->getMessage());
        self::assertStringContainsString('could not be cleared', $e->getMessage());
    }

    /**
     * A challenge removes the presented cookie before it completes; when it
     * could not confirm that cookie's retirement, the completion says so.
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCompletionReportsACookieTheChallengeCouldNotRetire(): void
    {
        $fn = self::NS . '\\xoops_login_establish_session';
        try {
            $fn($this->user(), true, '', null, false);
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
        }
        self::assertSame(5, $_SESSION['xoopsUserId']);
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'issueRemember:')));
        self::assertSame(5, $e->time);
        self::assertStringContainsString('could not be cleared', $e->getMessage());
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aChallengeRecordsACookieItCouldNotRetire(): void
    {
        $GLOBALS['sandboxRetired'] = false;
        $fn = self::NS . '\\xoops_login_begin_challenge';
        try {
            $fn($this->user(), 'enrolled', 'gen-1', true, '');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            // said once, by the challenge page the record leads to, not also by this redirect
            self::assertSame(1, $e->time);
            self::assertSame(_US_2FA_PROMPT, $e->getMessage());
        }
        self::assertFalse($_SESSION['xoops2faPending']['retired']);
        self::assertCount(2, array_keys($GLOBALS['sandboxLog'], 'setcookie:xoops_user:expire', true), 'removed from the browser all the same');
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aChallengeThatCannotRotateStillReportsACookieItCouldNotRetire(): void
    {
        $GLOBALS['sandboxRetired'] = false;
        $GLOBALS['sandboxRotate']  = false;
        $fn = self::NS . '\\xoops_login_begin_challenge';
        try {
            $fn($this->user(), 'enrolled', 'gen-1', true, '');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(5, $e->time);
            self::assertStringStartsWith(_US_2FA_UNAVAILABLE . '<br>', $e->getMessage());
            self::assertStringContainsString('could not be cleared', $e->getMessage());
        }
        self::assertSame([], $_SESSION);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function beginChallengeWritesOnlyThePendingRecordAndRedirects(): void
    {
        $user = $this->user();
        $fn   = self::NS . '\\xoops_login_begin_challenge';
        try {
            $fn($user, 'enrolled', 'gen-1', true, '/modules/news/');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(XOOPS_URL . '/user.php?op=2fa', $e->url);
        }
        self::assertSame(['xoops2faPending'], array_keys($_SESSION));
        $pending = $_SESSION['xoops2faPending'];
        self::assertSame(5, $pending['uid']);
        self::assertSame('enrolled', $pending['state']);
        self::assertSame('gen-1', $pending['generation']);
        self::assertSame(hash('sha256', $user->vars['pass']), $pending['passdigest']);
        self::assertTrue($pending['remember']);
        self::assertSame('/modules/news/', $pending['redirect']);
        self::assertEqualsWithDelta(time() + 300, $pending['expires'], 5);
        self::assertTrue($pending['retired']);
        // the presented cookie, whoever's, is retired before both cookie forms expire; no account writes or events
        self::assertSame(['retirePresented:5:any-account', 'setcookie:xoops_user:expire', 'setcookie:xoops_user:expire', 'regenerate_id:uid=stale'], $GLOBALS['sandboxLog']);
        self::assertSame([], $user->writes);
        // An e-mail account keeps its pending login as long as the mailed code it is waiting for.
        try {
            $fn($user, 'enrolled', 'gen-1', false, '', 'email');
        } catch (RedirectHeaderException) {
        }
        self::assertEqualsWithDelta(time() + 600, $_SESSION['xoops2faPending']['expires'], 5);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anEnrolledAccountSigningInWithItsPasswordIsStampedNotVerifiedAndGetsNoCookie(): void
    {
        $GLOBALS['sandboxRow'] = ['state' => 'enrolled', 'generation' => 'gen-1'];
        $this->establish($this->user(), true);
        self::assertSame(5, $_SESSION['xoopsUserId']);
        self::assertSame('gen-1', $_SESSION['xoops2faGeneration']);
        self::assertFalse($_SESSION['xoops2faVerified']);
        self::assertContains('retirePresented:5:any-account', $GLOBALS['sandboxLog']);
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'issueRemember:')));
        self::assertContains('setcookie:xoops_user:expire', $GLOBALS['sandboxLog']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aVerifiedCompletionRequiresTheGenerationItVerified(): void
    {
        $GLOBALS['sandboxRow'] = ['state' => 'enrolled', 'generation' => 'gen-2'];   // a reset landed after the code was consumed
        $e = $this->establish($this->user(), false, 'gen-1');
        self::assertSame(_US_2FA_STARTAGAIN, $e->getMessage());
        self::assertSame(XOOPS_URL . '/user.php', $e->url);
        self::assertSame(['xoopsUserId' => 'stale', 'other' => 'stale'], $_SESSION);
        self::assertSame(['getRow:5'], $GLOBALS['sandboxLog']);

        $GLOBALS['sandboxLog'] = [];
        $GLOBALS['sandboxRow'] = ['state' => 'disabled', 'generation' => 'gen-1'];   // same generation, but no factor any more
        $e = $this->establish($this->user(), false, 'gen-1');
        self::assertSame(_US_2FA_STARTAGAIN, $e->getMessage());
        self::assertSame(['getRow:5'], $GLOBALS['sandboxLog']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aVerifiedCompletionIsMarkedVerified(): void
    {
        $GLOBALS['sandboxRow'] = ['state' => 'enrolled', 'generation' => 'gen-1'];
        $e = $this->establish($this->user(), true, 'gen-1');
        self::assertSame(XOOPS_URL . '/index.php', $e->url);
        self::assertTrue($_SESSION['xoops2faVerified']);
        self::assertSame('gen-1', $_SESSION['xoops2faGeneration']);
        self::assertSame(5, $_SESSION['xoopsUserId']);
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'issueRemember:')));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theCookieCarriesADisabledRowsGeneration(): void
    {
        $GLOBALS['sandboxRow'] = ['state' => 'disabled', 'generation' => 'gen-d'];
        $this->establish($this->user(), true);
        self::assertSame('gen-d', $_SESSION['xoops2faGeneration']);
        self::assertContains('issueRemember:5:gen-d', $GLOBALS['sandboxLog']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aLookupFailureEstablishesNothing(): void
    {
        $GLOBALS['sandboxRow'] = new \RuntimeException('user_2fa lookup failed');
        $e = $this->establish($this->user(), false);
        self::assertSame(_US_2FA_UNAVAILABLE, $e->getMessage());
        self::assertSame(['xoopsUserId' => 'stale', 'other' => 'stale'], $_SESSION);
        self::assertSame(['getRow:5'], $GLOBALS['sandboxLog']);
    }

    private function establish(object $user, bool $remember, ?string $verified = null): RedirectHeaderException
    {
        $fn = self::NS . '\\xoops_login_establish_session';
        try {
            $fn($user, $remember, '', $verified);
        } catch (RedirectHeaderException $e) {
            return $e;
        }
        self::fail('expected a redirect');
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCookieThatCannotBeIssuedIsExpiredInstead(): void
    {
        $GLOBALS['sandboxIssued'] = false;   // no key, no token row, or the cookie was not sent
        $e   = $this->establish($this->user(), true);
        $log = $GLOBALS['sandboxLog'];
        self::assertContains('issueRemember:5:', $log);
        self::assertCount(2, array_keys($log, 'setcookie:xoops_user:expire', true));
        // the server holds no cookie of this browser, but the visitor asked to be remembered and is told it was not
        self::assertSame(5, $e->time);
        self::assertStringContainsString('could not be remembered', $e->getMessage());
        self::assertStringNotContainsString('could not be cleared', $e->getMessage());
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anUntickedSignInIsNotToldItWasNotRemembered(): void
    {
        $GLOBALS['sandboxIssued'] = false;
        $e = $this->establish($this->user(), false);
        self::assertSame(1, $e->time);
        self::assertStringNotContainsString('could not be remembered', $e->getMessage());
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function withNoCookieNameConfiguredNoCookieIsTouched(): void
    {
        $GLOBALS['xoopsConfig']['usercookie'] = '';
        $fn = self::NS . '\\xoops_login_establish_session';
        try {
            $fn($this->user(), true, '');
        } catch (RedirectHeaderException) {
        }
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'setcookie:') || str_contains($l, 'Remember') || str_starts_with($l, 'retirePresented:')));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theRedirectTargetIsBuiltFromTheSiteUrlAndDropsRegistrationPages(): void
    {
        $fn = self::NS . '\\xoops_login_establish_session';
        try {
            $fn($this->user(), false, '/modules/news/article.php?storyid=3');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(XOOPS_URL . '/modules/news/article.php?storyid=3', $e->url);
        }
        try {
            $fn($this->user(), false, '/register.php');
            self::fail('expected a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(XOOPS_URL . '/index.php', $e->url);
        }
    }

    /**
     * The function itself refuses off-site forms; it no longer leaves that to
     * redirect_header() (the bootstrap's stub does not re-check the URL).
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anOffSiteRedirectTargetFallsBackToTheIndexPage(): void
    {
        $fn = self::NS . '\\xoops_login_establish_session';
        foreach (['%2F%5Cevil.test', '\\@evil.test', '%2F%2Fevil.test', '/modules/../../admin.php'] as $posted) {
            try {
                $fn($this->user(), false, $posted);
                self::fail('expected a redirect');
            } catch (RedirectHeaderException $e) {
                self::assertSame(XOOPS_URL . '/index.php', $e->url, $posted);
            }
        }
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string}> session, cookies, cookie name */
    public static function requestsWithoutACookieToCheck(): array
    {
        return [
            'session already signed in' => [['xoopsUserId' => 7], ['xoops_user' => 'token'], 'xoops_user'],
            'second factor pending'     => [['xoops2faPending' => ['uid' => 5]], ['xoops_user' => 'token'], 'xoops_user'],
            'feature disabled'          => [[], ['xoops_user' => 'token'], ''],
            'no cookie sent'            => [[], [], 'xoops_user'],
            'empty cookie'              => [[], ['xoops_user' => ''], 'xoops_user'],
        ];
    }

    /**
     * Nothing is read (no key, no account) and nothing is written.
     *
     * @param array<string, mixed> $session
     * @param array<string, mixed> $cookies
     */
    #[Test]
    #[DataProvider('requestsWithoutACookieToCheck')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theRestoreDoesNothingWithoutACookieToCheck(array $session, array $cookies, string $cookieName): void
    {
        $GLOBALS['xoopsConfig']['usercookie'] = $cookieName;
        $_SESSION = $session;
        $_COOKIE  = $cookies;

        self::assertSame('none', $this->restore());
        self::assertSame([], $GLOBALS['sandboxLog']);
        self::assertSame($session, $_SESSION);
    }

    /** @return array<string, array{mixed, mixed, bool, bool}> remembered result, factor row, rotation succeeds, rotation changes the id */
    public static function cookiesThatCannotBeCheckedNow(): array
    {
        $valid = ['fgen' => ''];

        return [
            'no signing key'               => [null, null, true, true],
            'factor lookup fails'          => [$valid, 'throws', true, true],
            'session rotation fails'       => [$valid, null, false, true],
            'rotation leaves the same id'  => [$valid, null, true, false],
            'rotation throws'              => [$valid, null, 'throws', true],
        ];
    }

    /**
     * The visitor stays anonymous and keeps the cookie for a later request.
     */
    #[Test]
    #[DataProvider('cookiesThatCannotBeCheckedNow')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCookieThatCannotBeCheckedNowIsKept(mixed $remembered, mixed $row, bool|string $rotates, bool $changesId): void
    {
        $this->rememberRequest($remembered);
        // an exception cannot cross into the separate process as provider data
        $GLOBALS['sandboxRow']            = 'throws' === $row ? new \RuntimeException('down') : $row;
        $GLOBALS['sandboxRotate']         = $rotates;
        $GLOBALS['sandboxRotateChangesId'] = $changesId;

        self::assertSame('unavailable', $this->restore());
        self::assertSame(['other' => 'stale'], $_SESSION);
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'setcookie:')));
    }

    /** @return array<string, array{mixed, mixed}> remembered result, factor row */
    public static function refusedCookies(): array
    {
        return [
            'refused by its own checks'      => [false, null],
            'account enrolled'               => [['fgen' => 'gen1'], ['state' => 'enrolled', 'generation' => 'gen1']],
            'row this code cannot check'     => [['fgen' => 'gen1'], ['state' => 'future', 'generation' => 'gen1']],
            'factor changed since issue'     => [['fgen' => 'gen1'], ['state' => 'disabled', 'generation' => 'gen2']],
            'row removed since issue'        => [['fgen' => 'gen1'], null],
            'issued before the factor claim' => [['fgen' => ''], ['state' => 'disabled', 'generation' => 'gen1']],
        ];
    }

    /**
     * Both cookie forms are expired and the session is not touched.
     */
    #[Test]
    #[DataProvider('refusedCookies')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aRefusedCookieIsRemoved(mixed $remembered, mixed $row): void
    {
        $this->rememberRequest($remembered);
        $GLOBALS['sandboxRow'] = $row;

        self::assertSame('rejected', $this->restore());
        self::assertSame(['other' => 'stale'], $_SESSION);
        self::assertSame(2, count(array_keys($GLOBALS['sandboxLog'], 'setcookie:xoops_user:expire', true)));
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'regenerate_id')));
    }

    /** @return array<string, array{string, mixed, string}> token generation, factor row, stamped generation */
    public static function acceptedCookies(): array
    {
        return [
            'account without a factor row' => ['', null, ''],
            'factor disabled, same generation' => ['gen1', ['state' => 'disabled', 'generation' => 'gen1'], 'gen1'],
        ];
    }

    /**
     * The identifier changes first, then the session is replaced as a password
     * sign-in replaces it, and no cookie is written: the restore never renews.
     */
    #[Test]
    #[DataProvider('acceptedCookies')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function anAcceptedCookieSignsInToAFreshEmptySession(string $fgen, mixed $row, string $stamped): void
    {
        $this->rememberRequest(['fgen' => $fgen]);
        $GLOBALS['sandboxRow'] = $row;

        self::assertSame('restored', $this->restore());
        self::assertNotSame('anonymous-id', $GLOBALS['sandboxSessionId']);
        self::assertSame([
            'xoopsUserId'        => 5,
            'xoopsUserGroups'    => [2],
            'xoopsUserPfp'       => 'sfp-of-$2y$hash',
            'xoops2faGeneration' => $stamped,
            'xoops2faVerified'   => false,
            'xoopsUserTheme'     => 'default',
        ], $_SESSION);
        self::assertSame(['rememberedUser:the-token', 'getRow:5', 'isLive:5:rememberme:the-rt', 'regenerate_id:uid=none'], $GLOBALS['sandboxLog']);
    }

    /**
     * A cookie whose device row was used, revoked or has expired is refused
     * like any other refused cookie, before the session is touched.
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCookieWhoseDeviceWasForgottenIsRemoved(): void
    {
        $this->rememberRequest(['fgen' => '']);
        $GLOBALS['sandboxLive'] = false;

        self::assertSame('rejected', $this->restore());
        self::assertSame(['other' => 'stale'], $_SESSION);
        self::assertSame(['rememberedUser:the-token', 'getRow:5', 'isLive:5:rememberme:the-rt', 'setcookie:xoops_user:expire', 'setcookie:xoops_user:expire'], $GLOBALS['sandboxLog']);
    }

    /** @return array<string, array{bool}> whether the member handler has a token handler */
    public static function unreadableTokenStores(): array
    {
        return [
            'the check fails'     => [true],
            'no token handler'    => [false],
        ];
    }

    /**
     * When the device row cannot be read the cookie is neither accepted nor
     * removed: the visitor stays anonymous for this request.
     */
    #[Test]
    #[DataProvider('unreadableTokenStores')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCookieWhoseDeviceCannotBeCheckedIsKept(bool $hasTokens): void
    {
        $this->rememberRequest(['fgen' => '']);
        $GLOBALS['sandboxHasTokens'] = $hasTokens;
        $GLOBALS['sandboxLive']      = null;

        self::assertSame('unavailable', $this->restore());
        self::assertSame(['other' => 'stale'], $_SESSION);
        self::assertSame([], array_filter($GLOBALS['sandboxLog'], static fn (string $l): bool => str_starts_with($l, 'setcookie:') || str_starts_with($l, 'regenerate_id')));
    }

    /**
     * An anonymous visitor holding a remember-me cookie whose checks give $remembered.
     *
     * @param mixed $remembered what XoopsUserUtility::rememberedUser() returns; an
     *                          array gets the sandbox account added under 'user'
     */
    private function rememberRequest(mixed $remembered): void
    {
        $_SESSION = ['other' => 'stale'];
        $_COOKIE  = ['xoops_user' => 'the-token'];
        $GLOBALS['sandboxRemembered'] = is_array($remembered) ? ['user' => $this->user(), 'rt' => 'the-rt'] + $remembered : $remembered;
    }

    private function restore(): string
    {
        $fn      = self::NS . '\\xoops_login_restore_remembered';
        $members = self::NS . '\\XoopsMemberHandler';

        return $fn(new $members());
    }

    /**
     * @param int[] $groups
     */
    private function user(int $level = 1, array $groups = [2]): object
    {
        $class = self::NS . '\\XoopsUser';

        return new $class(['uid' => 5, 'uname' => 'alice', 'pass' => '$2y$hash', 'level' => $level, 'theme' => 'default'], $groups);
    }

    private function loadSandbox(): void
    {
        if (function_exists(self::NS . '\\xoops_login_authenticate')) {
            return;
        }
        $stubs = <<<'PHP'
        namespace Tests\Unit\Include\LoginSessionSandbox;

        class XoopsUser {
            public array $writes = [];
            public function __construct(public array $vars, private array $groups) {}
            public function getVar(string $k, string $f = 's'): mixed { return $this->vars[$k] ?? null; }
            public function setVar(string $k, mixed $v): void { $this->vars[$k] = $v; $this->writes[] = $k; $GLOBALS['sandboxLog'][] = 'setVar:' . $k; }
            public function getGroups(): array { return $this->groups; }
        }
        class XoopsDatabaseFactory {
            public static function getDatabaseConnection(): object { return new class { public function escape(string $s): string { return $s; } }; }
        }
        function sandbox_authenticate(string $u, string $p): mixed {
            $GLOBALS['sandboxLog'][]       = 'authenticate:' . $u;
            $GLOBALS['sandboxPasswords'][] = $p;
            if (isset($GLOBALS['sandboxAcceptPassword']) && $p !== $GLOBALS['sandboxAcceptPassword']) {
                return false;
            }
            return $GLOBALS['sandboxAuthResult'];
        }
        // The local provider, and a directory provider (LDAP/ADS) beside it.
        class XoopsAuthXoops { public function authenticate(string $u, string $p): mixed { return sandbox_authenticate($u, $p); } }
        class XoopsAuthLdap { public function authenticate(string $u, string $p): mixed { return sandbox_authenticate($u, $p); } }
        class XoopsAuthFactory {
            public static function getAuthConnection(string $uname): object {
                return 'ldap' === ($GLOBALS['sandboxProvider'] ?? 'xoops') ? new XoopsAuthLdap() : new XoopsAuthXoops();
            }
        }
        class XoopsPreload {
            public static function getInstance(): self { return new self(); }
            public function triggerEvent(string $name, mixed $arg): void { $GLOBALS['sandboxLog'][] = 'event:' . $name . ':uid=' . ($_SESSION['xoopsUserId'] ?? 'none'); }
        }
        class XoopsUser2faHandler {
            public const ROW_ENROLLED = 'enrolled';
            public const ROW_DISABLED = 'disabled';
            public const METHOD_TOTP  = 'totp';
            public const METHOD_EMAIL = 'email';
            public const EMAIL_TTL    = 600;
            public function getRow(int $uid): ?array {
                $GLOBALS['sandboxLog'][] = 'getRow:' . $uid;
                if ($GLOBALS['sandboxRow'] instanceof \Throwable) { throw $GLOBALS['sandboxRow']; }
                return $GLOBALS['sandboxRow'];
            }
        }
        class XoopsUserUtility {
            public static function rememberKey(): ?\Xmf\Key\KeyAbstract { $GLOBALS['sandboxLog'][] = 'rememberKey'; return $GLOBALS['sandboxKey']; }
            public static function rememberFingerprint(object $user, string $signing): string { return 'fp-of-' . $user->getVar('pass'); }
            public static function sessionFingerprint(object $user): string { return 'sfp-of-' . $user->getVar('pass'); }
            public static function rememberCookieName(): string { $n = $GLOBALS['xoopsConfig']['usercookie'] ?? ''; return is_string($n) ? $n : ''; }
            // as the real helper: nothing for an empty name, else both cookie forms
            public static function clearRememberCookie(): void {
                if ('' !== self::rememberCookieName()) {
                    xoops_setcookie(self::rememberCookieName(), null, time() - 3600);
                    xoops_setcookie(self::rememberCookieName(), null, time() - 3600);
                }
            }
            public static function rememberedUser(mixed $token, object $members): array|false|null {
                $GLOBALS['sandboxLog'][] = 'rememberedUser:' . (is_string($token) ? $token : gettype($token));
                return $GLOBALS['sandboxRemembered'];
            }
            // The real helpers are covered by XoopsUserUtilityTest; here only the calls and their order matter.
            public static function retirePresentedRemember(int $uid, object $members, ?object $storage = null, bool $anyAccount = false): bool {
                $GLOBALS['sandboxLog'][] = 'retirePresented:' . $uid . ($anyAccount ? ':any-account' : '');
                return $GLOBALS['sandboxRetired'];
            }
            public static function issueRememberCookie(object $user, string $generation, object $members): bool {
                $GLOBALS['sandboxLog'][] = 'issueRemember:' . $user->getVar('uid') . ':' . $generation;
                return $GLOBALS['sandboxIssued'];
            }
        }
        class XoopsMemberHandler {
            public const REMEMBER_SCOPE = 'rememberme';
            public function getTokenHandler(): ?object {
                return $GLOBALS['sandboxHasTokens'] ? new class {
                    public function isLive(int $uid, string $scope, string $raw): ?bool {
                        $GLOBALS['sandboxLog'][] = 'isLive:' . $uid . ':' . $scope . ':' . $raw;
                        return $GLOBALS['sandboxLive'];
                    }
                } : null;
            }
        }
        function session_id(): string { return $GLOBALS['sandboxSessionId']; }
        function xoops_loadLanguage(string $name): void { $GLOBALS['sandboxLog'][] = 'loadLanguage:' . $name; }
        function xoops_load(string $name): void {}
        function xoops_validateThemeName(string $name): string { return $name; }
        function xoops_getHandler(string $name): object {
            return match ($name) {
                'member' => new class { public function insertUser(object $u): bool { $GLOBALS['sandboxLog'][] = 'insertUser:' . $u->getVar('uid'); return $GLOBALS['sandboxInsertResult']; } },
                'notification' => new class { public function doLoginMaintenance(int $uid): void { $GLOBALS['sandboxLog'][] = 'doLoginMaintenance:' . $uid; } },
                'user2fa' => new XoopsUser2faHandler(),
            };
        }
        function xoops_setcookie(string $name, ?string $value, int $expire, string $path = '/', string $domain = '', $secure = false, bool $httponly = false): void {
            $GLOBALS['sandboxLog'][] = 'setcookie:' . $name . ($expire > time() ? ':issue:' . $value : ':expire');
        }
        PHP;
        eval($stubs);

        $source = file_get_contents(dirname(__DIR__, 4) . '/htdocs/include/loginsession.php');
        self::assertNotFalse($source);
        self::assertStringStartsWith('<?php', $source);
        eval('namespace ' . self::NS . ";\n" . substr($source, strlen('<?php')));
    }
}
