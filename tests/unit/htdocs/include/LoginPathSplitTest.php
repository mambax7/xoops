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
 * checklogin.php did password authentication and session establishment in
 * one block, with last_login written as soon as the password was accepted.
 * A second factor needs a seam between the two, and last_login must move
 * only when a session is actually established. The two halves now live in
 * include/loginsession.php as functions; checklogin.php orchestrates.
 *
 * @category  XoopsTest
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class LoginPathSplitTest extends TestCase
{
    use SourceFileTestTrait;

    #[Test]
    public function theHelpersFileDeclaresOnlyLoginFunctions(): void
    {
        $this->loadSourceFile('htdocs/include/loginsession.php');
        self::assertStringContainsString('function xoops_login_posted_passwords(string $field): array', $this->sourceContent);
        self::assertStringContainsString('function xoops_login_authenticate(string $uname, string ...$passwords)', $this->sourceContent);
        self::assertStringContainsString('function xoops_login_begin_challenge(XoopsUser $user, string $state, string $generation, bool $remember, string $redirect, ?string $method = null): never', $this->sourceContent);
        self::assertStringContainsString('function xoops_login_establish_session(XoopsUser $user, bool $remember, string $redirect, ?string $verifiedGeneration = null, bool $presentedRetired = true): never', $this->sourceContent);
        // Side-effect free: no top-level statements that run on include. Each
        // declaration is removed with the brace walk below; what remains must
        // be the open tag, comments and the access guard only.
        $topLevel = $this->sourceContent;
        foreach (['xoops_login_is_cross_site', 'xoops_login_posted_passwords', 'xoops_login_authenticate', 'xoops_login_remember_not_cleared', 'xoops_login_remember_not_saved', 'xoops_login_begin_challenge', 'xoops_login_establish_session', 'xoops_login_set_session', 'xoops_login_seed_session', 'xoops_login_restore_remembered'] as $name) {
            $start = strpos($topLevel, 'function ' . $name . '(');
            self::assertNotFalse($start);
            $body = $this->functionBody($name);
            $end  = strpos($topLevel, $body, $start) + strlen($body);
            $topLevel = substr($topLevel, 0, $start) . substr($topLevel, $end);
        }
        $topLevel = (string) preg_replace('~/\*.*?\*/~s', '', $topLevel);
        $topLevel = (string) preg_replace('~//[^\n]*~', '', $topLevel);
        self::assertMatchesRegularExpression('~^\s*<\?php\s*(defined\(\'XOOPS_ROOT_PATH\'\)\s*\|\|\s*exit\([^)]*\);)?\s*$~s', $topLevel, 'loginsession.php must declare functions only');
    }

    #[Test]
    public function authenticateDoesNotTouchLastLoginOrTheSession(): void
    {
        $this->loadSourceFile('htdocs/include/loginsession.php');
        $auth = $this->functionBody('xoops_login_authenticate');
        self::assertStringContainsString('XoopsAuthFactory::getAuthConnection(', $auth);
        self::assertStringContainsString("->getVar('level')", $auth);
        self::assertStringContainsString('closesite', $auth);
        self::assertStringNotContainsString('last_login', $auth);
        self::assertStringNotContainsString('insertUser(', $auth);
        self::assertStringNotContainsString('xoopsUserId', $auth);
        self::assertStringNotContainsString('regenerate_id', $auth);
    }

    #[Test]
    public function establishSessionCarriesEverythingThatUsedToFollowThePasswordCheckInOrder(): void
    {
        $this->loadSourceFile('htdocs/include/loginsession.php');
        $body  = $this->functionBody('xoops_login_establish_session');
        $order = [
            'xoops_login_set_session($user, $factorGeneration, null !== $verifiedGeneration)',
            "\$user->setVar('last_login', time());",
            '->insertUser($user)',
            "triggerEvent('core.behavior.user.login', \$user)",
            'XoopsUserUtility::retirePresentedRemember(',
            'XoopsUserUtility::issueRememberCookie($user, $factorGeneration, ',
            '->doLoginMaintenance(',
            "redirect_header(\$url, '' === \$rememberNotice ? 1 : 5, sprintf(_US_LOGGINGU",
        ];
        $last = -1;
        foreach ($order as $needle) {
            $pos = strpos($body, $needle);
            self::assertNotFalse($pos, "missing: $needle");
            self::assertGreaterThan($last, $pos, "out of order: $needle");
            $last = $pos;
        }
        // remember-me is issued only on request; the parameter replaces the POST read
        self::assertStringContainsString('$issued = $retired && $remember && !$factorEnrolled', $body);
        self::assertStringNotContainsString("getString('rememberme'", $body);
        $session = $this->functionBody('xoops_login_set_session');
        self::assertStringContainsString('regenerate_id(true)', $session);
        self::assertStringContainsString('xoops_login_seed_session($user, $factorGeneration, $verified);', $session);
        self::assertStringContainsString("\$_SESSION['xoopsUserId'] = \$user->getVar('uid');", $this->functionBody('xoops_login_seed_session'));
    }

    #[Test]
    public function checkloginOrchestratesAndOwnsNoSessionOrCookieCode(): void
    {
        $this->loadSourceFile('htdocs/include/checklogin.php');
        $src = $this->sourceContent;
        self::assertStringContainsString("require_once \$GLOBALS['xoops']->path('include/loginsession.php');", $src);
        $auth = strpos($src, '$user = xoops_login_authenticate($uname, ...$passwords);');
        // the remember flag keeps master's !empty() reading: a posted "0" is not a request
        $done = strpos($src, 'xoops_login_establish_session($user, !empty($rememberme), $redirect);');
        self::assertNotFalse($auth);
        self::assertNotFalse($done);
        self::assertLessThan($done, $auth);
        foreach (['last_login', 'insertUser(', 'xoopsUserId', 'regenerate_id', 'TokenFactory', 'doLoginMaintenance', 'xoops_setcookie('] as $gone) {
            self::assertStringNotContainsString($gone, $src, "$gone must live in loginsession.php now");
        }
        // the two credential-failure redirects are unchanged
        self::assertStringContainsString("redirect_header(XOOPS_URL . '/user.php', 5, _US_INCORRECTLOGIN);", $src);
        self::assertStringContainsString("redirect_header(XOOPS_URL . '/user.php?xoops_redirect=' . urlencode(\$redirect), 5, _US_INCORRECTLOGIN, false);", $src);
    }

    private function functionBody(string $name): string
    {
        $start = strpos($this->sourceContent, 'function ' . $name . '(');
        self::assertNotFalse($start, "$name not declared");
        $open = strpos($this->sourceContent, '{', $start);
        self::assertNotFalse($open);
        $depth = 0;
        $len   = strlen($this->sourceContent);
        for ($i = $open; $i < $len; $i++) {
            $c = $this->sourceContent[$i];
            if ('{' === $c) {
                $depth++;
            } elseif ('}' === $c && 0 === --$depth) {
                return substr($this->sourceContent, $open, $i - $open + 1);
            }
        }
        self::fail("unbalanced body for $name");
    }
}
