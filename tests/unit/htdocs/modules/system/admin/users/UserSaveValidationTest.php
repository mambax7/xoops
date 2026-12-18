<?php
/**
 * Validation errors when adding or editing a user in System administration.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   system
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace modulessystem\admin\users\save;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\System\SourceFileTestTrait;

require_once dirname(__DIR__, 2) . '/SourceFileTestTrait.php';
require_once XOOPS_ROOT_PATH . '/include/notification_constants.php';
require_once XOOPS_ROOT_PATH . '/kernel/user.php';
require_once XOOPS_ROOT_PATH . '/class/model/write.php';

const _AM_SYSTEM_USERS_CNRNU = 'Registration failed';
const _AM_SYSTEM_DBERROR = 'Update failed';

function xoops_error(string $message): void
{
    echo $message;
}

final class UserSaveValidationTest extends TestCase
{
    use SourceFileTestTrait;

    public static function forms(): array
    {
        return [
            'add'  => ['newuser', 0],
            'edit' => ['edituser', 42],
        ];
    }

    #[DataProvider('forms')]
    public function testInvalidFieldsStopTheSaveEvenWhenTheWriterReturnsTheUid(string $form, int $uid): void
    {
        $user = new \XoopsUser(['uid' => $uid]);
        $user->setVar('name', str_repeat('a', 61));
        $user->setVar('url', str_repeat('b', 101));
        self::assertFalse((new \XoopsModelWrite())->cleanVars($user));
        self::assertSame([
            sprintf(_XOBJ_ERR_SHORTERTHAN, 'name', 60),
            sprintf(_XOBJ_ERR_SHORTERTHAN, 'url', 100),
        ], $user->getErrors());
        self::assertSame($user->getHtmlErrors(), $this->save($form, $user, $uid));
    }

    #[DataProvider('forms')]
    public function testSaveWithoutFieldErrors(string $form, int $uid): void
    {
        $user = new \XoopsUser(['uid' => $uid]);
        $fallback = $uid ? _AM_SYSTEM_DBERROR : _AM_SYSTEM_USERS_CNRNU;
        self::assertSame($fallback, $this->save($form, $user, false));
        self::assertSame('continued', $this->save($form, $user, 42));
    }

    /** Execute the page's save check up to the first post-save action. */
    private function save(string $form, \XoopsUser $user, int|false $result): string
    {
        $this->loadSourceFile('htdocs/modules/system/admin/users/main.php');
        $start = strpos($this->sourceContent, 'if (!$member_handler->insertUser($' . $form . ')');
        self::assertNotFalse($start);
        $end = strpos($this->sourceContent, $form === 'edituser' ? 'xoops_load(' : '$groups_failed =', $start);
        self::assertNotFalse($end);
        $check = substr($this->sourceContent, $start, $end - $start);
        $member_handler = new class ($result) {
            public function __construct(private int|false $result) {}

            public function insertUser(\XoopsUser $user): int|false
            {
                return $this->result;
            }
        };
        $newuser = $edituser = $user;
        ob_start();
        try {
            eval('namespace ' . __NAMESPACE__ . '; switch (1) { case 1: ' . $check . ' echo "continued"; }');

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
