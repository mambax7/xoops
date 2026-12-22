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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class InstallerPasswordToggleTest extends TestCase
{
    public static function labels(): iterable
    {
        yield 'older language pack' => [false, 'Show passwords', 'Hide passwords'];
        yield 'translated labels' => [true, 'Show &lt;both&gt;', 'Hide &quot;both&quot;'];
    }

    #[DataProvider('labels')]
    public function testOneToggleControlsBothHiddenFields(bool $translated, string $show, string $hide): void
    {
        require_once XOOPS_ROOT_PATH . '/install/include/functions.php';
        define('_INSTALL_CHARSET', 'UTF-8');
        define('ADMIN_PASS_LABEL', 'Admin password');
        define('ADMIN_CONFIRMPASS_LABEL', 'Confirm password');
        if ($translated) {
            define('ADMIN_SHOW_PASSWORDS', 'Show <both>');
            define('ADMIN_HIDE_PASSWORDS', 'Hide "both"');
        }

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
        self::assertSame(1, substr_count($html, '<button'));
        self::assertStringContainsString('type="button"', $html);
        self::assertStringContainsString('data-password-toggle="adminpass adminpass2"', $html);
        self::assertStringContainsString('aria-pressed="false"', $html);
        self::assertStringContainsString('data-hide-label="' . $hide . '"', $html);
        self::assertStringContainsString('>' . $show . '</button>', $html);
    }
}
