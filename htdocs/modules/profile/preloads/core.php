<?php
/**
 * Extended User Profile
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             profile
 * @since               2.4.0
 * @author              trabis <lusopoemas@gmail.com>
 */

use Xmf\Request;

//if (!defined('XOOPS_ROOT_PATH')) {
//    throw new \RuntimeException('XOOPS root path not defined');
//}

/**
 * Profile core preloads
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author              trabis <lusopoemas@gmail.com>
 */
class ProfileCorePreload extends XoopsPreloadItem
{
    /**
     * The current request's query string, rebuilt for safe reflection into a
     * redirect Location target, '?' included — or '' when there is nothing
     * usable. One shared implementation: see xoops_rebuildQueryString() in
     * include/file_safety.php for the threat model.
     *
     * @return string
     */
    private static function filteredQueryString()
    {
        require_once XOOPS_ROOT_PATH . '/include/file_safety.php';

        return xoops_rebuildQueryString($_SERVER['QUERY_STRING'] ?? '');
    }

    /**
     * @param $args
     */
    public static function eventCoreUserStart($args)
    {
        $op = 'main';
        if (Request::hasVar('op', 'POST')) {
            $op = Request::getString('op', '', 'POST');
        } elseif (Request::hasVar('op', 'GET')) {
            $op = Request::getString('op', '', 'GET');
        }
        $from = Request::getString('from', '', 'GET');
        // A logout confirmation is a POST, and the redirect below keeps only
        // the query string: it would drop the form body and its token. Both
        // routes end the session through include/logout.php, so core can
        // process it.
        $logoutPost = 'logout' === $op
            && 'POST' === strtoupper(Request::getString('REQUEST_METHOD', 'GET', 'SERVER'));
        // "Forget remembered devices" posts its confirmation to core user.php as well.
        if (!$logoutPost && !in_array($op, ['login', '2fa', '2fa_setup', '2fa_manage', 'forgetall'], true) && $from !== 'profile') {
            header('location: ./modules/profile/user.php' . self::filteredQueryString());
            exit();
        }
    }

    /**
     * @param $args
     */
    public static function eventCoreEdituserStart($args)
    {
        header('location: ./modules/profile/edituser.php' . self::filteredQueryString());
        exit();
    }

    /**
     * @param $args
     */
    public static function eventCoreLostpassStart($args)
    {
        // Disabled: profile module's lostpass used a weak md5-based token.
        // All password resets now go through the secure core flow (htdocs/lostpass.php)
        // which uses random, one-time, expiring tokens via XoopsTokenHandler.
        return;
    }

    /**
     * @param $args
     */
    public static function eventCoreRegisterStart($args)
    {
        header('location: ./modules/profile/register.php' . self::filteredQueryString());
        exit();
    }

    /**
     * @param $args
     */
    public static function eventCoreUserinfoStart($args)
    {
        header('location: ./modules/profile/userinfo.php' . self::filteredQueryString());
        exit();
    }

    /**
     * An account was deleted: remove its row of profile field values.
     * XoopsMemberHandler::deleteUser() raises the event for every delete path
     * (own account, system and profile administration) once the account is
     * gone, so a failure here is reported and never undoes the delete. A row
     * that stays is removed by cleanOrphan() on the next module update.
     * admin/user.php also calls this directly, for a module that is inactive
     * and has no listener; a second run finds no row.
     *
     * @param mixed $args the deleted XoopsUser
     * @return void
     */
    public static function eventCoreBehaviorUserDelete($args)
    {
        $uid = $args instanceof XoopsUser ? (int) $args->getVar('uid') : 0;
        if ($uid <= 0) {
            return;
        }
        try {
            $handler = static::profileHandler();
            $removed = is_object($handler) && false !== $handler->deleteAll(new Criteria('profile_id', $uid));
        } catch (\Throwable) {
            $removed = false;
        }
        if (!$removed) {
            trigger_error(sprintf('User %d deleted; its profile row could not be removed', $uid), E_USER_WARNING);
        }
    }

    /**
     * @return ProfileProfileHandler|false
     */
    protected static function profileHandler()
    {
        return xoops_getModuleHandler('profile', basename(dirname(__DIR__)), true);
    }
}
