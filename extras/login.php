<?php
/**
 * Popup login for a site that serves its login form over SSL from a separate directory
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   core
 * @since     2.7.4
 */
// This script displays a login screen in a popupbox when SSL is enabled in the preferences. You should use this script only when your server supports SSL. Place this file under your SSL directory

use Xmf\Request;

// path to your xoops main directory
$path = '/path/to/xoops/directory';

// Keep headers writable until authentication has rotated the session cookie.
ob_start();
include $path . '/mainfile.php';
if (!defined('XOOPS_ROOT_PATH')) {
    exit();
}
include_once XOOPS_ROOT_PATH . '/language/' . $xoopsConfig['language'] . '/user.php';
require_once XOOPS_ROOT_PATH . '/include/twofactor.php';
xoops_2fa_loadLanguage('user2fa');
$op = Request::getString('op', 'login', 'POST') === 'dologin' ? 'dologin' : 'login';

require_once XOOPS_ROOT_PATH . '/include/loginsession.php';
$username = trim(Request::getString('username', '', 'POST'));
// The password as typed (as registration stores it), then the legacy filtered form.
$passwords = xoops_login_posted_passwords('userpass');
if ($username == '' || [] === $passwords) {
    $op = 'login';
}

echo '
<html>
  <head>
    <meta http-equiv="content-type" content="text/html; charset=' . _CHARSET . '" />
    <meta http-equiv="content-language" content="' . _LANGCODE . '" />
    <title>' . $xoopsConfig['sitename'] . '</title>
    <link rel="stylesheet" type="text/css" media="all" href="' . XOOPS_URL . '/xoops.css" />
';
$style = xoops_getcss($xoopsConfig['theme_set']);
if ($style == '') {
    $style = xoops_getcss($xoopsConfig['theme_set']);
}
if ($style != '') {
    echo '<link rel="stylesheet" type="text/css" media="all" href="' . $style . '" />';
}
echo '
  </head>
  <body>
';

if ($op === 'dologin') {
    /** @var \XoopsMemberHandler $member_handler */
    $member_handler = xoops_getHandler('member');
    $myts           = \MyTextSanitizer::getInstance();
    // The site's own sign-in check: the configured provider (LDAP/ADS with
    // its bypass list), the inactive-account and closed-site refusals.
    $user           = xoops_login_authenticate($username, ...$passwords);
    if (is_object($user)) {
        // This popup has no challenge page: an account whose factor must be
        // presented signs in through the site's own login form instead. A
        // copy of an older version of this file on the host stays a bypass
        // there; the release notes say so.
        /** @var XoopsUser2faHandler $factorHandler */
        $factorHandler = xoops_getHandler('user2fa');
        try {
            $factorRow   = $factorHandler->getRow((int) $user->getVar('uid'));
            $factorState = $factorHandler->stateOfRow($factorRow);
        } catch (\Throwable $e) {
            $factorRow   = false;
            $factorState = XoopsUser2faHandler::STATE_UNAVAILABLE;
        }
        if (XoopsUser2faHandler::mustChallenge(XoopsUser2faHandler::policy($xoopsConfig), $factorState)) {
            // The SSL bridge can use a different host; never invent an HTTPS core URL.
            if ('https' !== strtolower((string) parse_url(XOOPS_URL, PHP_URL_SCHEME))) {
                xoops_error(htmlspecialchars(_US_2FA_HTTP_LOGIN, ENT_QUOTES, 'UTF-8'));
                echo '<p><a href="' . htmlspecialchars(XOOPS_URL . '/user.php', ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars(_US_2FA_REQUIRED, ENT_QUOTES, 'UTF-8') . '</a></p>';
                exit();
            }
            redirect_header(XOOPS_URL . '/user.php', 3, _US_2FA_REQUIRED, false);
            exit();
        }
        if (!$GLOBALS['sess_handler']->regenerate_id(true)) {
            // A failed rotation must not keep an earlier session's identity alive.
            $_SESSION = [];
            xoops_error(_US_2FA_STARTAGAIN);
            exit();
        }
        $user->setVar('last_login', time());
        if (!$member_handler->insertUser($user)) {
            // Handle error
        }
        $_SESSION                    = [];
        $_SESSION['xoopsUserId']     = $user->getVar('uid');
        $_SESSION['xoopsUserGroups'] = $user->getGroups();
        xoops_load('XoopsUserUtility');
        $_SESSION['xoopsUserPfp']    = XoopsUserUtility::sessionFingerprint($user);
        // The stamp include/common.php checks on every request: without it an
        // enrolled account signed in while the policy is off loses this
        // session on its next request.
        $_SESSION['xoops2faGeneration'] = is_array($factorRow) ? (string) $factorRow['generation'] : '';
        $_SESSION['xoops2faVerified']   = false;
        if (!empty($xoopsConfig['use_ssl'])) {
            xoops_confirm([$xoopsConfig['sslpost_name'] => session_id()], XOOPS_URL . '/misc.php?action=showpopups&amp;type=ssllogin', _US_PRESSLOGIN, _LOGIN);
        } else {
            echo sprintf(_US_LOGGINGU, $user->getVar('uname'));
            echo '<div style="text-align:center;"><input value="' . _CLOSE . '" type="button" onclick="document.window.opener.location.reload();document.window.close();" /></div>';
        }
    } else {
        xoops_error(_US_INCORRECTLOGIN . '<br><a href="login.php">' . _BACK . '</a>');
    }
}

if ($op === 'login') {
    echo '
    <div style="text-align: center; padding: 5px; margin: 0;">
    <form action="login.php" method="post">
      <table class="outer" width="95%">
        <tr>
          <td class="head">' . _USERNAME . '</td>
          <td class="even"><input type="text" name="username" value="" /></td>
        </tr>
        <tr>
          <td class="head">' . _PASSWORD . '</td>
          <td class="even"><input type="password" name="userpass" value="" /></td>
        </tr>
        <tr>
          <td class="head">&nbsp;</td>
          <td class="even"><input type="hidden" name="op" value="dologin" /><input type="submit" name="submit" value="' . _LOGIN . '" /></td>
        </tr>
      </table>
    </form>
    </div>
    ';
}

echo '
    <script defer src="' . XOOPS_URL . '/include/password-toggle.js"
            data-show="' . htmlspecialchars(defined('_SHOW_PASSWORD') ? _SHOW_PASSWORD : 'Show password', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"
            data-hide="' . htmlspecialchars(defined('_HIDE_PASSWORD') ? _HIDE_PASSWORD : 'Hide password', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"></script>
  </body>
</html>
';
