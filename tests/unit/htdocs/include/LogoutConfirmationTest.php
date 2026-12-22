<?php
/**
 * Unit tests for the logout helpers in include/logout.php
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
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
 * Executes include/logout.php. The file is loaded, as written, into an
 * isolated namespace where its collaborators (session handler, cookie helper,
 * online handler, preload) are spies that record their calls in order.
 *
 * Only a POST whose body carries a valid token confirms a logout: given no
 * token, or an empty one, XoopsSecurity::check() reads one from the query
 * string. The HTTP run in tests/integration/auth drives both routes with the
 * real validator.
 *
 * Each test runs in its own process: the file can be evaluated only once.
 */
final class LogoutConfirmationTest extends TestCase
{
    private const NS = 'Tests\\Unit\\Include\\LogoutSandbox';

    protected function setUp(): void
    {
        defined('XOOPS_URL') || define('XOOPS_URL', 'http://localhost');
        defined('_US_LOGGEDOUT') || define('_US_LOGGEDOUT', 'You are now logged out');
        defined('_US_THANKYOUFORVISIT') || define('_US_THANKYOUFORVISIT', 'Thank you for your visit');

        $GLOBALS['sandboxLog']     = [];
        $GLOBALS['sandboxRetired'] = true;
        $GLOBALS['sess_handler']   = new class {
            public function regenerate_id(bool $delete): bool
            {
                $GLOBALS['sandboxLog'][] = 'regenerate_id:' . ($delete ? 'delete' : 'keep') . ':uid=' . ($_SESSION['xoopsUserId'] ?? 'none');

                return true;
            }
        };
        $GLOBALS['xoopsUser'] = new class {
            public function getVar(string $key, string $format = 's'): mixed
            {
                return 'uid' === $key ? 7 : null;
            }
        };
        $_SESSION = ['xoopsUserId' => 7, 'XOOPS_TOKEN_SESSION' => ['x']];
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset($_SERVER['REQUEST_METHOD']);
        $this->loadSandbox();
    }

    /**
     * A security stub that records every call and answers with $valid.
     */
    private function security(bool $valid): object
    {
        return new class($valid) {
            /** @var list<array{mixed, mixed}> */
            public array $calls = [];

            public function __construct(private bool $valid)
            {
            }

            public function check($clearIfValid = true, $token = false, $name = 'XOOPS_TOKEN'): bool
            {
                $this->calls[] = [$clearIfValid, $token];

                return $this->valid;
            }
        };
    }

    /** @return array<string, array{string, array<string, string>, array<string, mixed>}> */
    public static function unconfirmedRequests(): array
    {
        return [
            'plain GET link'                        => ['GET', [], []],
            'GET carrying a token'                  => ['GET', ['XOOPS_TOKEN_REQUEST' => 'tok'], []],
            'POST with the token only in the query' => ['POST', ['XOOPS_TOKEN_REQUEST' => 'tok'], ['op' => 'logout']],
            'POST without any token'                => ['POST', [], ['op' => 'logout']],
            'POST with an empty body token'         => ['POST', ['XOOPS_TOKEN_REQUEST' => 'tok'], ['XOOPS_TOKEN_REQUEST' => '']],
            'POST with an array body token'         => ['POST', [], ['XOOPS_TOKEN_REQUEST' => ['tok', 'tok']]],
            'HEAD request'                          => ['HEAD', ['XOOPS_TOKEN_REQUEST' => 'tok'], []],
            // PHP fills $_POST only for a POST; the method check still holds
            // where a front controller or harness fills it for another method.
            'GET with a body token'                 => ['GET', [], ['XOOPS_TOKEN_REQUEST' => 'tok']],
            'PUT with a body token'                 => ['PUT', [], ['XOOPS_TOKEN_REQUEST' => 'tok']],
        ];
    }

    /**
     * @param array<string, string> $get
     * @param array<string, mixed>  $post
     */
    #[Test]
    #[DataProvider('unconfirmedRequests')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function requestsWithoutABodyTokenNeverReachTheTokenCheck(string $method, array $get, array $post): void
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_GET                      = $get;
        $_POST                     = $post;
        $security                  = $this->security(true);

        self::assertFalse((self::NS . '\\xoops_logout_request_is_confirmed')($security));
        self::assertSame([], $security->calls, 'the check would read a token from the query string');
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aPostWithAValidBodyTokenIsConfirmedAndTheTokenIsUsedUp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'post';
        $_GET                      = ['XOOPS_TOKEN_REQUEST' => 'from-query'];
        $_POST                     = ['op' => 'logout', 'XOOPS_TOKEN_REQUEST' => 'from-body'];
        $security                  = $this->security(true);

        self::assertTrue((self::NS . '\\xoops_logout_request_is_confirmed')($security));
        self::assertSame([[true, 'from-body']], $security->calls, 'the body token, cleared when valid');
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aPostWithAnInvalidOrExpiredTokenIsNotConfirmed(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST                     = ['XOOPS_TOKEN_REQUEST' => 'stale'];

        self::assertFalse((self::NS . '\\xoops_logout_request_is_confirmed')($this->security(false)));
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theGlobalSecurityServiceIsUsedByDefault(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST                     = ['XOOPS_TOKEN_REQUEST' => 'tok'];
        $GLOBALS['xoopsSecurity']  = $this->security(true);

        self::assertTrue((self::NS . '\\xoops_logout_request_is_confirmed')());
        self::assertSame([[true, 'tok']], $GLOBALS['xoopsSecurity']->calls);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function withoutASecurityServiceNothingIsConfirmed(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST                     = ['XOOPS_TOKEN_REQUEST' => 'tok'];
        unset($GLOBALS['xoopsSecurity']);

        self::assertFalse((self::NS . '\\xoops_logout_request_is_confirmed')());
    }

    /** @return array<string, array{bool, array<string, mixed>, bool}> */
    public static function sessions(): array
    {
        return [
            'signed in'                  => [true, ['xoopsUserId' => 7], true],
            'second factor pending'      => [false, ['xoops2faPending' => ['uid' => 7]], true],
            'visitor'                    => [false, [], false],
            'visitor holding a token'    => [false, ['XOOPS_TOKEN_SESSION' => ['x']], false],
        ];
    }

    /**
     * @param array<string, mixed> $session
     */
    #[Test]
    #[DataProvider('sessions')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function onlyASignedInOrPendingSessionHasALogout(bool $signedIn, array $session, bool $expected): void
    {
        if (!$signedIn) {
            $GLOBALS['xoopsUser'] = '';
        }
        $_SESSION = $session;

        self::assertSame($expected, (self::NS . '\\xoops_logout_has_session')());
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function performEndsTheSessionInOrderAndGoesHome(): void
    {
        try {
            (self::NS . '\\xoops_logout_perform')();
            self::fail('logout must end with a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(XOOPS_URL . '/', $e->url);
            self::assertSame(1, $e->time);
            self::assertSame(_US_LOGGEDOUT . '<br>' . _US_THANKYOUFORVISIT, $e->getMessage());
        }

        self::assertSame([], $_SESSION, 'session data cleared');
        self::assertSame(
            [
                'retirePresented:7:' . self::NS . '\\MemberHandler', // while the session still names the account
                'regenerate_id:delete:uid=7',
                'clearRememberCookie:session=empty',
                'online:destroy:7',
                'event:core.behavior.user.logout',
            ],
            $GLOBALS['sandboxLog']
        );
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function abandoningAPendingChallengeLeavesTheOnlineTableAlone(): void
    {
        // a visitor with a pending second-factor challenge is not yet signed in
        $GLOBALS['xoopsUser'] = '';
        $_SESSION             = ['xoops2faPending' => ['uid' => 7]];
        try {
            (self::NS . '\\xoops_logout_perform')();
            self::fail('logout must end with a redirect');
        } catch (RedirectHeaderException) {
        }

        self::assertSame([], $_SESSION);
        self::assertSame(
            ['retirePresented:0:' . self::NS . '\\MemberHandler', 'regenerate_id:delete:uid=none', 'clearRememberCookie:session=empty', 'event:core.behavior.user.logout'],
            $GLOBALS['sandboxLog']
        );
    }

    /**
     * This device is logged out all the same; the visitor is told that the
     * server may still accept a copy of the cookie.
     */
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function aCookieThatCannotBeRetiredStillLogsOutAndIsReported(): void
    {
        $GLOBALS['sandboxRetired'] = false;
        try {
            (self::NS . '\\xoops_logout_perform')();
            self::fail('logout must end with a redirect');
        } catch (RedirectHeaderException $e) {
            self::assertSame(5, $e->time);
            self::assertStringStartsWith(_US_LOGGEDOUT . '<br>', $e->getMessage());
            self::assertStringContainsString('could not confirm', $e->getMessage());
            self::assertStringNotContainsString(_US_THANKYOUFORVISIT, $e->getMessage());
        }
        self::assertSame([], $_SESSION);
        self::assertContains('clearRememberCookie:session=empty', $GLOBALS['sandboxLog']);
        self::assertContains('online:destroy:7', $GLOBALS['sandboxLog']);
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function theConfirmationQuestionAlwaysHasText(): void
    {
        $message = (self::NS . '\\xoops_logout_confirm_message')();

        self::assertNotSame('', $message);
        if (defined('_US_SURETOLOGOUT')) {
            self::assertSame(constant('_US_SURETOLOGOUT'), $message);
        }
    }

    /**
     * Evaluates the fixed stubs below and the repository's own
     * include/logout.php in the sandbox namespace, as LoginSessionBehaviourTest
     * does for include/loginsession.php; no outside input is evaluated.
     */
    private function loadSandbox(): void
    {
        if (function_exists(self::NS . '\\xoops_logout_perform')) {
            return;
        }
        $stubs = <<<'PHP'
        namespace Tests\Unit\Include\LogoutSandbox;

        class XoopsPreload {
            public static function getInstance(): self { return new self(); }
            public function triggerEvent(string $name, mixed $arg = null): void { $GLOBALS['sandboxLog'][] = 'event:' . $name; }
        }
        class XoopsUserUtility {
            public static function clearRememberCookie(): void {
                $GLOBALS['sandboxLog'][] = 'clearRememberCookie:session=' . ([] === $_SESSION ? 'empty' : 'kept');
            }
            // The real helper is covered by XoopsUserUtilityTest.
            public static function retirePresentedRemember(int $uid, object $members): bool {
                $GLOBALS['sandboxLog'][] = 'retirePresented:' . $uid . ':' . get_class($members);
                return $GLOBALS['sandboxRetired'];
            }
        }
        class MemberHandler {}
        function xoops_load(string $name): void {}
        function xoops_getHandler(string $name): object {
            return match ($name) {
                'online' => new class { public function destroy(int $uid): bool { $GLOBALS['sandboxLog'][] = 'online:destroy:' . $uid; return true; } },
                'member' => new MemberHandler(),
            };
        }
        PHP;
        eval($stubs);

        $source = file_get_contents(dirname(__DIR__, 4) . '/htdocs/include/logout.php');
        self::assertNotFalse($source);
        self::assertStringStartsWith('<?php', $source);
        eval('namespace ' . self::NS . ";\n" . substr($source, strlen('<?php')));
    }
}
