<?php
/**
 * Installer password visibility for current and older language packs.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   install
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace install;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InstallerPasswordToggleTest extends TestCase
{
    public function testTheScriptFindsBothFields(): void
    {
        require_once XOOPS_ROOT_PATH . '/install/include/functions.php';
        define('_INSTALL_CHARSET', 'UTF-8');
        define('ADMIN_PASS_LABEL', 'Admin password');
        define('ADMIN_CONFIRMPASS_LABEL', 'Confirm password');

        ob_start();
        try {
            xoAdminPasswordFields();
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertSame(2, substr_count($html, 'type="password"'));
        self::assertStringContainsString('id="adminpass"', $html);
        self::assertStringContainsString('id="adminpass2"', $html);
        self::assertStringNotContainsString('<button', $html);
        self::assertStringContainsString('../include/password-toggle.js', (string) file_get_contents(XOOPS_ROOT_PATH . '/install/include/install_tpl.php'));
    }
}
