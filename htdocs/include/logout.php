<?php
/**
 * Logout helpers shared by user.php and the profile module's user.php.
 *
 * Both routes confirm a logout the same way and end the session the same way,
 * so neither can drift from the other. This file declares functions only; it
 * has no side effects on include.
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

/**
 * Whether this request has a session a logout could end: an account is
 * signed in, or a second-factor challenge is pending, which a logout abandons.
 *
 * Any other visitor is sent to the home page without a confirmation form, so
 * a crawler following a logout link is not handed a security token.
 *
 * @return bool
 */
function xoops_logout_has_session(): bool
{
    return is_object($GLOBALS['xoopsUser'] ?? null) || isset($_SESSION['xoops2faPending']);
}

/**
 * Whether this request confirms the logout.
 *
 * Only a POST whose body carries a valid XOOPS token qualifies. The token is
 * read from the body, and an empty one, or one that is not a string, is
 * refused before the check: given no
 * token, or an empty one, XoopsSecurity::check() reads the token from the
 * query string, so a link that carried a token, or a form whose action URL
 * carried one, would otherwise confirm.
 *
 * @param object|null $security XoopsSecurity instance, defaults to the global one
 *
 * @return bool
 */
function xoops_logout_request_is_confirmed(?object $security = null): bool
{
    if ('POST' !== strtoupper(\Xmf\Request::getString('REQUEST_METHOD', 'GET', 'SERVER'))) {
        return false;
    }
    // Read as sent: a string filter would turn an array into "Array" with a warning.
    $token = \Xmf\Request::getVar('XOOPS_TOKEN_REQUEST', '', 'POST', 'none', \Xmf\Request::MASK_ALLOW_RAW);
    if (!is_string($token) || '' === $token) {
        return false;
    }
    $security ??= $GLOBALS['xoopsSecurity'] ?? null;
    if (!is_object($security)) {
        return false;
    }

    return true === $security->check(true, $token);
}

/**
 * The confirmation question, with a fallback for translation packs that
 * predate 2.7.3 Final and lack the constant (an undefined constant is a fatal
 * Error on PHP 8).
 *
 * Each route renders the confirmation page itself, at file scope: header.php
 * and the profile module's header and footer share variables ($xoTheme,
 * $xoopsTpl, $xoBreadcrumbs) that a function would not see.
 *
 * @return string
 */
function xoops_logout_confirm_message(): string
{
    return defined('_US_SURETOLOGOUT') ? (string) constant('_US_SURETOLOGOUT') : 'Are you sure you want to log out?';
}

/**
 * End the current session and send the visitor to the home page.
 *
 * Call only after xoops_logout_request_is_confirmed() returned true.
 *
 * @return never
 */
function xoops_logout_perform(): never
{
    // capture the account before the session is cleared
    $uid = is_object($GLOBALS['xoopsUser'] ?? null) ? (int) $GLOBALS['xoopsUser']->getVar('uid') : 0;

    // The remember-me cookie this browser presents is retired on the server
    // too, so a copy of it stops working. This device is logged out either
    // way; when the server could not confirm it, the visitor is told.
    xoops_load('XoopsUserUtility');
    /** @var XoopsMemberHandler $memberHandler */
    $memberHandler = xoops_getHandler('member');
    $retired       = XoopsUserUtility::retirePresentedRemember($uid, $memberHandler);

    // Regenerate a new session id and destroy old session
    $GLOBALS['sess_handler']->regenerate_id(true);
    $_SESSION = [];
    XoopsUserUtility::clearRememberCookie();
    // clear entry from online users table
    if ($uid > 0) {
        /** @var XoopsOnlineHandler $online_handler */
        $online_handler = xoops_getHandler('online');
        $online_handler->destroy($uid);
    }
    XoopsPreload::getInstance()->triggerEvent('core.behavior.user.logout');
    $message = $retired ? _US_THANKYOUFORVISIT : (defined('_US_LOGOUT_UNCONFIRMED')
        ? constant('_US_LOGOUT_UNCONFIRMED')
        : 'This device is logged out, but the site could not confirm that its remembered sign-in was cancelled. If you think the cookie was copied, use "Forget remembered devices" or change your password.');
    redirect_header(XOOPS_URL . '/', $retired ? 1 : 5, _US_LOGGEDOUT . '<br>' . $message);
    exit();
}
