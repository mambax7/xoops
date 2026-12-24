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

/**
 * An update of the System module stores the right of the webmasters group for
 * System > Languages.
 *
 * @category  Test
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class SystemLanguagesPermissionSeedTest extends TestCase
{
    #[Test]
    public function theStoredRowIsCheckedBeforeTheRightIsSeeded(): void
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/modules/system/include/update.php');
        $start  = strpos($source, 'function system_languages_seed_admin_permission');
        self::assertIsInt($start);

        // Without the fifth argument checkRight() says yes for webmasters and the row is never written.
        self::assertStringContainsString('checkRight(\'system_admin\', $category, $groupId, $moduleId, false)', substr($source, $start, 900));
    }
}
