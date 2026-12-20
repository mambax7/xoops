<?php
/**
 * Notification category lookups when the module is unavailable.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   include
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Covers notification category lookups when the module is unavailable.
 *
 * @category  Xoops
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class NotificationCategoryInfoTest extends TestCase
{
    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function missingModuleReturnsEmptyListOrFalseByReference(): void
    {
        require_once XOOPS_ROOT_PATH . '/include/notification_functions.php';

        $missingModuleId = 123456;
        $categories = &notificationCategoryInfo('', $missingModuleId);
        $category = &notificationCategoryInfo('global', $missingModuleId);

        self::assertSame([], $categories);
        self::assertFalse($category);

        unset($GLOBALS['xoopsModule']);
        $categories = &notificationCategoryInfo();
        $category = &notificationCategoryInfo('global');

        self::assertSame([], $categories);
        self::assertFalse($category);
    }
}
