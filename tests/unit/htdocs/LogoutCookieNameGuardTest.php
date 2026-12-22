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

namespace Tests\Unit\Htdocs;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\System\SourceFileTestTrait;

require_once __DIR__ . '/modules/system/SourceFileTestTrait.php';

/**
 * user.php's logout cleared the remember-me cookie with the configured name
 * unconditionally. That name is a site setting and is empty when remember-me
 * is disabled, and setcookie() rejects an empty name on PHP 8, so every logout
 * on such a site failed after the session had already been cleared (#191).
 * Every place that removes the cookie now goes through
 * XoopsUserUtility::clearRememberCookie(), which skips an empty name. Both
 * logout routes end the session through xoops_logout_perform() in
 * include/logout.php; the HTTP run in tests/integration/auth signs out of a
 * site with the feature disabled.
 *
 * @category  XoopsTest
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class LogoutCookieNameGuardTest extends TestCase
{
    use SourceFileTestTrait;

    /**
     * Both logout entry points: the core one and the profile module's own,
     * which is reached directly at modules/profile/user.php?op=logout.
     *
     * @return array<string, array{string}>
     */
    public static function logoutPages(): array
    {
        return [
            'core user.php'           => ['htdocs/user.php'],
            'profile module user.php' => ['htdocs/modules/profile/user.php'],
        ];
    }

    #[Test]
    public function theSharedTeardownClearsTheRememberMeCookieThroughTheGuardedHelper(): void
    {
        $this->loadSourceFile('htdocs/include/logout.php');
        $start = strpos($this->sourceContent, 'function xoops_logout_perform(): never');
        self::assertNotFalse($start);
        $logout = substr($this->sourceContent, $start);

        self::assertStringContainsString('XoopsUserUtility::clearRememberCookie();', $logout);
        self::assertStringNotContainsString('xoops_setcookie(', $this->sourceContent, 'no inline cookie write that could skip the name check');
    }

    #[Test]
    #[DataProvider('logoutPages')]
    public function bothLogoutPagesEndTheSessionThroughTheSharedTeardown(string $file): void
    {
        $this->loadSourceFile($file);
        $start = strpos($this->sourceContent, "if (\$op === 'logout') {");
        self::assertNotFalse($start);
        $end = strpos($this->sourceContent, "\n}\n", $start);
        self::assertNotFalse($end);
        $logout = substr($this->sourceContent, $start, $end - $start);

        self::assertStringContainsString('xoops_logout_perform();', $logout);
        self::assertStringNotContainsString('xoops_setcookie(', $logout, 'no inline cookie write that could skip the name check');
    }
}
