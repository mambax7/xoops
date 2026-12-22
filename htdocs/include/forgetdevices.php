<?php
/**
 * "Forget remembered devices": user.php?op=forgetall, shared by user.php and the profile module's user.php.
 *
 * Stops every remember-me cookie of the signed-in account from signing in
 * again, on every device, and removes this browser's cookie. The session
 * that asks stays signed in, and sessions those cookies already opened keep
 * their normal lifetime. A GET shows a confirmation; only a POST whose body
 * carries a valid token acts, the rule logout follows
 * (xoops_logout_request_is_confirmed()). The form posts to core user.php,
 * which the profile module's preload lets through, so one handler serves
 * both routes.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category        Xoops
 * @package         core
 * @author          XOOPS Development Team
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link            https://xoops.org
 * @since           2.7.5
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

// Translation packs that predate 2.7.5 lack these; an undefined constant is a fatal Error on PHP 8.
defined('_US_FORGETDEVICES') || define('_US_FORGETDEVICES', 'Forget remembered devices');
defined('_US_FORGETDEVICES_CONFIRM') || define('_US_FORGETDEVICES_CONFIRM', 'Stop every device that remembers this account from signing in automatically? Each one will ask for your password next time. Sessions already open on other devices stay open until they end; change your password to end them as well.');
defined('_US_FORGETDEVICES_DONE') || define('_US_FORGETDEVICES_DONE', 'Your remembered devices have been forgotten. Each one will ask for your password next time.');
defined('_US_FORGETDEVICES_FAILED') || define('_US_FORGETDEVICES_FAILED', 'Your remembered devices could not be forgotten. Please try again later.');

if (!is_object($GLOBALS['xoopsUser'] ?? null)) {
    header('Location: ' . XOOPS_URL . '/user.php');
    exit();
}

require_once XOOPS_ROOT_PATH . '/include/logout.php';
if (!xoops_logout_request_is_confirmed()) {
    include $GLOBALS['xoops']->path('header.php');
    xoops_confirm(['op' => 'forgetall'], XOOPS_URL . '/user.php', _US_FORGETDEVICES_CONFIRM, _US_FORGETDEVICES);
    include $GLOBALS['xoops']->path('footer.php');
    exit();
}

/** @var XoopsMemberHandler $member_handler */
$member_handler = xoops_getHandler('member');
$forgotten = $member_handler->forgetRememberedDevices((int) $GLOBALS['xoopsUser']->getVar('uid'));
xoops_load('XoopsUserUtility');
XoopsUserUtility::clearRememberCookie();
redirect_header(
    XOOPS_URL . '/edituser.php',
    $forgotten ? 3 : 5,
    $forgotten ? _US_FORGETDEVICES_DONE : _US_FORGETDEVICES_FAILED
);
exit();
