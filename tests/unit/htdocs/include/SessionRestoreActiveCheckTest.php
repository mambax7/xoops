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

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\System\SourceFileTestTrait;

require_once dirname(__DIR__) . '/modules/system/SourceFileTestTrait.php';

/**
 * common.php restores the current user from the session store or from the
 * remember-me cookie. It used to check only that the account existed, so a
 * deactivated account kept its session, and it applied the group list cached
 * at login, so a demoted account kept its old rights until the session died.
 * The restore now ends the session for an inactive account and resolves
 * groups from the database on every request.
 *
 * @category  XoopsTest
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SessionRestoreActiveCheckTest extends TestCase
{
    use SourceFileTestTrait;

    private string $restore = '';

    protected function setUp(): void
    {
        $this->loadSourceFile('htdocs/include/common.php');
        $start = strpos($this->sourceContent, "if (!empty(\$_SESSION['xoopsUserId'])) {");
        self::assertNotFalse($start);
        $end = strpos($this->sourceContent, '$xoopsUserIsAdmin = $xoopsUser->isAdmin();', $start);
        self::assertNotFalse($end);
        $this->restore = substr($this->sourceContent, $start, $end - $start);
    }

    #[Test]
    public function inactiveAccountIsTreatedLikeAMissingOne(): void
    {
        self::assertStringContainsString('$endSession = !is_object($xoopsUser) || !$xoopsUser->isActive();', $this->restore);
        // The cookie's own checks run before the session is seeded (see the
        // cookie-path test below); this condition carries only the account
        // checks that apply to both the session-store and the cookie path.
        $conditionStart = (int) strpos($this->restore, '$endSession = !is_object($xoopsUser)');
        $branchCondition = substr($this->restore, $conditionStart, (int) strpos($this->restore, ';', $conditionStart) - $conditionStart);
        self::assertStringNotContainsString('rememberFingerprint(', $branchCondition);
        self::assertStringNotContainsString('rememberClaims', $branchCondition);

        // The same branch must still clear the session and the cookie, through
        // the helper that skips an empty cookie name (remember-me disabled).
        $branch = substr($this->restore, strpos($this->restore, '!$xoopsUser->isActive()'));
        $branch = substr($branch, 0, strpos($branch, '} else {'));
        self::assertStringContainsString('session_destroy();', $branch);
        self::assertStringContainsString('XoopsUserUtility::clearRememberCookie();', $branch);
        self::assertStringNotContainsString('xoops_setcookie(', $branch);
    }

    #[Test]
    public function theRememberMeRestoreRunsBeforeTheSessionIsLoaded(): void
    {
        // The restore itself is executed in LoginSessionBehaviourTest.
        $call = strpos($this->sourceContent, 'xoops_login_restore_remembered($member_handler);');
        self::assertNotFalse($call);
        self::assertLessThan(strpos($this->sourceContent, "if (!empty(\$_SESSION['xoopsUserId'])) {"), $call);
        self::assertSame(1, substr_count($this->sourceContent, 'xoops_login_restore_remembered($member_handler);'));
        self::assertStringNotContainsString("\$_SESSION['xoopsUserId'] =", $this->sourceContent, 'only the login helpers seed a session');
    }

    #[Test]
    public function aChangedPasswordEndsTheSession(): void
    {
        // Runs for a loaded active account, before the factor check. A missing,
        // malformed or mismatched stamp ends the session: adopting the current
        // hash for an unstamped session would let it survive a reset.
        $active = strpos($this->restore, '$endSession = !is_object($xoopsUser) || !$xoopsUser->isActive();');
        $check  = strpos($this->restore, "\$sessionPfp = \$_SESSION['xoopsUserPfp'] ?? null;");
        $factor = strpos($this->restore, "xoops_getHandler('user2fa')->getRow(");
        self::assertNotFalse($active);
        self::assertNotFalse($check);
        self::assertNotFalse($factor);
        self::assertLessThan($check, $active);
        self::assertLessThan($factor, $check);

        $flat = (string) preg_replace('/\s+/', ' ', substr($this->restore, $check, $factor - $check));
        self::assertStringContainsString('$endSession = !is_string($sessionPfp) || !hash_equals(XoopsUserUtility::sessionFingerprint($xoopsUser), $sessionPfp);', $flat);
        self::assertStringNotContainsString("\$_SESSION['xoopsUserPfp'] =", $flat, 'an unstamped session must not be adopted');

        // Login and the remember-me restore stamp the fresh session from the
        // authenticated object, after emptying it.
        $login = file_get_contents(dirname($this->filePath) . '/loginsession.php');
        self::assertNotFalse($login);
        $set = substr($login, (int) strpos($login, 'function xoops_login_seed_session('));
        self::assertStringContainsString("\$_SESSION['xoopsUserPfp'] = XoopsUserUtility::sessionFingerprint(\$user);", $set);
        self::assertLessThan(
            strpos($set, "\$_SESSION['xoopsUserPfp']"),
            strpos($set, '$_SESSION = [];')
        );
    }

    #[Test]
    public function everySignInPathStampsTheSession(): void
    {
        // An unstamped session is ended, so every place that writes
        // xoopsUserId must write the fingerprint beside it.
        $root = dirname($this->filePath, 3);
        foreach ([
            'htdocs/include/loginsession.php',
            'htdocs/install/include/functions.php',
            'extras/login.php',
            'upgrade/login.php',
        ] as $file) {
            $src = (string) file_get_contents($root . '/' . $file);
            $writes = preg_match_all("/\\\$_SESSION\['xoopsUserId'\]\s*=[^=]/", $src);
            self::assertGreaterThan(0, $writes, $file);
            self::assertSame(
                $writes,
                preg_match_all("/\\\$_SESSION\['xoopsUserPfp'\]\s*=\s*XoopsUserUtility::sessionFingerprint\(/", $src),
                $file . ': every xoopsUserId write needs a fingerprint stamp'
            );
        }
    }

    #[Test]
    public function everySelfServicePasswordSaveReStampsTheCurrentSession(): void
    {
        $root = dirname($this->filePath, 3);
        foreach ([
            'htdocs/edituser.php'                      => '$edituser',
            'htdocs/modules/profile/changepass.php'    => "\$GLOBALS['xoopsUser']",
            'htdocs/modules/system/admin/users/main.php' => '$edituser',
            'htdocs/modules/profile/admin/user.php'    => '$user',
        ] as $file => $var) {
            $src = file_get_contents($root . '/' . $file);
            self::assertNotFalse($src, $file);
            self::assertStringContainsString("XoopsUserUtility::refreshSessionFingerprint({$var});", $src, $file);
        }
    }

    #[Test]
    public function groupsComeFromTheDatabaseNotTheSessionCopy(): void
    {
        self::assertStringNotContainsString("setGroups(\$_SESSION['xoopsUserGroups'])", $this->restore);
        self::assertStringContainsString("\$_SESSION['xoopsUserGroups'] = \$xoopsUser->getGroups();", $this->restore);
    }

    #[Test]
    public function rememberTokenCarriesTheCredentialFingerprintWhereItIsIssued(): void
    {
        // Issued at login only, from the authenticated object, which already
        // carries a rehashed password when loginUser() rehashed it. The restore
        // never renews it (SessionFactorBindingTest).
        // The token is built by XoopsUserUtility::issueRememberCookie(), called once, from the login path.
        $login = file_get_contents(dirname($this->filePath) . '/loginsession.php');
        self::assertNotFalse($login);
        self::assertSame(1, substr_count($login, 'XoopsUserUtility::issueRememberCookie('));
        self::assertSame(0, substr_count($login, 'TokenFactory::build('));
        $utility = file_get_contents(dirname($this->filePath, 2) . '/class/userutility.php');
        self::assertNotFalse($utility);
        self::assertStringContainsString("'pfp'  => self::rememberFingerprint(\$user, \$key->getSigning())", $utility);
        self::assertSame(1, substr_count($utility, '= \Xmf\Jwt\TokenFactory::build('));
    }
}
