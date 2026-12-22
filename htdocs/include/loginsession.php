<?php
/**
 * Password login helpers: authenticate, then establish the session.
 *
 * Split out of include/checklogin.php so that a second authentication factor
 * can sit between the two steps. This file declares functions only; it has no
 * side effects on include.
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
 * @package             core
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Whether the sign-in POST came from another site (login CSRF).
 *
 * Browser-set headers decide, so login forms need no token and themes and
 * modules need no change. Sec-Fetch-Site first (pages cannot set it); then
 * Origin, where "null" (sandboxed frame, data: URL, opaque redirect) is
 * cross-site; then Referer. Every modern browser sends Origin on a cross-site
 * POST, so a request with none of the three is not a browser's forged login.
 *
 * @return bool
 */
function xoops_login_is_cross_site(): bool
{
    $fetchSite = strtolower(\Xmf\Request::getString('HTTP_SEC_FETCH_SITE', '', 'SERVER'));
    if ('' !== $fetchSite) {
        return !in_array($fetchSite, ['same-origin', 'none'], true);
    }
    $origin = \Xmf\Request::getString('HTTP_ORIGIN', '', 'SERVER');
    if ('' !== $origin) {
        return 'null' === $origin || !$GLOBALS['xoopsSecurity']->isSameOrigin($origin);
    }
    $referer = \Xmf\Request::getString('HTTP_REFERER', '', 'SERVER');

    return '' !== $referer && !$GLOBALS['xoopsSecurity']->isSameOrigin($referer);
}

/**
 * The password posted in a field, in the forms an account may have stored.
 *
 * Registration, lost password, profile and install store the password exactly
 * as typed. Login used to read it with getString(), which trims it and strips
 * markup, so an account whose hash came from that form keeps working: it is
 * the second candidate whenever it differs. PHP 8.6 also trims a form feed,
 * which made the filtered form differ from a stored password that has one.
 *
 * A password holding a NUL byte gives no candidate at all. No stored password
 * has one (password_hash() refuses it), bcrypt verification stops reading at
 * one, and a directory bind throws on one. Its filtered form is not tried
 * either: the first candidate must always be the password as typed, because
 * that is the one a directory provider is asked with.
 *
 * @param string $field POST field holding the password
 * @return string[] the password as typed, then the legacy filtered form;
 *                  empty when the field is missing, empty, not a string
 *                  or holds a NUL byte
 */
function xoops_login_posted_passwords(string $field): array
{
    $typed = \Xmf\Request::getVar($field, '', 'POST', 'string', \Xmf\Request::MASK_ALLOW_RAW | \Xmf\Request::MASK_NO_TRIM);
    if (!is_string($typed) || '' === $typed || str_contains($typed, "\0")) {
        return [];
    }
    $legacy = \Xmf\Request::getString($field, '', 'POST');

    return ('' === $legacy || $legacy === $typed) ? [$typed] : [$typed, $legacy];
}

/**
 * Check the credentials and the account's right to log in.
 *
 * Redirects and exits when the account is inactive or the site is closed to
 * its groups, as the inline code did. Writes no session or login state:
 * last_login, the session and the remember-me cookie belong to
 * xoops_login_establish_session(). The adapter itself may still write, as it
 * always has: the native adapter persists a rehashed password on a
 * successful check, and LDAP provisioning may create or update the account.
 *
 * Several passwords are the candidates from xoops_login_posted_passwords(),
 * tried in order. Only the first goes to a directory provider (LDAP/ADS): the
 * legacy form exists for hashes stored by XOOPS itself, and a second failed
 * bind would count against the directory's lockout.
 *
 * @param string $uname        posted user name
 * @param string ...$passwords posted password, or its candidate forms
 * @return XoopsUser|false the authenticated account, or false
 */
function xoops_login_authenticate(string $uname, string ...$passwords)
{
    global $xoopsConfig;

    if (xoops_login_is_cross_site()) {
        return false;
    }

    include_once $GLOBALS['xoops']->path('class/auth/authfactory.php');
    xoops_loadLanguage('auth');
    // The bypass list is matched against the same name authenticate() uses; the
    // factory compares it as a string and never puts it into SQL.
    $xoopsAuth = XoopsAuthFactory::getAuthConnection($uname);
    $user      = false;
    foreach (array_values($passwords) as $index => $pass) {
        if ($index > 0 && !($xoopsAuth instanceof XoopsAuthXoops)) {
            break;
        }
        $user = $xoopsAuth->authenticate($uname, $pass);
        if (false !== $user) {
            break;
        }
    }
    if (false === $user) {
        return false;
    }
    if (0 == $user->getVar('level')) {
        redirect_header(XOOPS_URL . '/index.php', 5, _US_NOACTTPADM);
    }
    if ($xoopsConfig['closesite'] == 1) {
        $allowed = false;
        foreach ($user->getGroups() as $group) {
            if (in_array($group, $xoopsConfig['closesite_okgrp']) || XOOPS_GROUP_ADMIN == $group) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            redirect_header(XOOPS_URL . '/index.php', 1, _NOPERM);
        }
    }

    return $user;
}

/**
 * The notice for a remember-me cookie whose retirement the server could not confirm.
 *
 * Read with a fallback: a translation pack from before 2.7.5 lacks the constant.
 *
 * @return string
 */
function xoops_login_remember_not_cleared(): string
{
    return defined('_US_REMEMBER_NOT_CLEARED')
        ? constant('_US_REMEMBER_NOT_CLEARED')
        : 'A remembered sign-in on this device could not be cleared on the server. Its owner can stop it with "Forget remembered devices" in their account settings.';
}

/**
 * The notice for a "remember me" request the server could not honor.
 *
 * Read with a fallback: a translation pack from before 2.7.5 lacks the constant.
 *
 * @return string
 */
function xoops_login_remember_not_saved(): string
{
    return defined('_US_REMEMBER_NOT_SAVED')
        ? _US_REMEMBER_NOT_SAVED
        : 'You are signed in, but this device could not be remembered. You will be asked for your password next time.';
}

/**
 * Park an authenticated login behind the second factor.
 *
 * The session is regenerated and emptied so nothing of a previous session
 * survives, and only the pending record is written: no xoopsUserId, so the
 * visitor stays anonymous to every other page until the challenge completes.
 * The password digest lets the challenge notice a password change; the
 * expiry is the time to open an authenticator app, not a security boundary.
 *
 * @param XoopsUser $user       the authenticated account
 * @param string    $state      the factor state the gate found
 * @param string    $generation the row generation the gate found ('' when none)
 * @param bool      $remember   whether the visitor asked to be remembered
 * @param string      $redirect the posted xoops_redirect value, or ''
 * @param string|null $method   the factor's method, which sets how long the record lives
 * @return never
 */
function xoops_login_begin_challenge(XoopsUser $user, string $state, string $generation, bool $remember, string $redirect, ?string $method = null): never
{
    xoops_load('XoopsUserUtility');
    // The cookie this browser presents is retired before it is removed, as a
    // sign-in without a challenge does: the completion no longer sees it.
    // Whether that was confirmed travels with the pending login, so the
    // completion can say so.
    /** @var XoopsMemberHandler $memberHandler */
    $memberHandler    = xoops_getHandler('member');
    $presentedRetired = XoopsUserUtility::retirePresentedRemember((int) $user->getVar('uid'), $memberHandler, anyAccount: true);
    XoopsUserUtility::clearRememberCookie();
    if (!$GLOBALS['sess_handler']->regenerate_id(true)) {
        $_SESSION = [];
        redirect_header(XOOPS_URL . '/user.php', $presentedRetired ? 3 : 5, _US_2FA_UNAVAILABLE . ($presentedRetired ? '' : '<br>' . xoops_login_remember_not_cleared()), false);
        exit();
    }
    $_SESSION                    = [];
    $_SESSION['xoops2faPending'] = [
        'uid'        => (int) $user->getVar('uid'),
        'state'      => $state,
        'generation' => $generation,
        'passdigest' => hash('sha256', (string) $user->getVar('pass', 'n')),
        // An e-mail code is valid for EMAIL_TTL; the pending login must outlive it.
        'expires'    => time() + (XoopsUser2faHandler::METHOD_EMAIL === $method ? max(300, XoopsUser2faHandler::EMAIL_TTL) : 300),
        // When the password was accepted: a resend may extend this record, never past PENDING_MAX from here.
        'started'    => time(),
        'remember'   => $remember,
        'redirect'   => $redirect,
        'retired'    => $presentedRetired,
    ];
    // A failed retirement is said by the challenge page, on every view of it,
    // and again on completion: a visitor may never complete the challenge, and
    // a closed site's standalone page shows no stored redirect message.
    redirect_header(XOOPS_URL . '/user.php?op=2fa', 1, _US_2FA_PROMPT, false);
    exit();
}

/**
 * Establish the session for an authenticated account and redirect.
 *
 * Everything that used to follow the password check: last_login, the session,
 * the login event, the remember-me cookie, notification maintenance and the
 * redirect. A second factor, when one is configured, runs before this.
 *
 * @param XoopsUser   $user               the authenticated account
 * @param bool        $remember           whether the visitor asked to be remembered
 * @param string      $redirect           the posted xoops_redirect value, or ''
 * @param string|null $verifiedGeneration the generation a completed challenge verified against, or null for a password-only login
 * @param bool        $presentedRetired   false when the challenge could not confirm that the cookie it removed was retired
 * @return never
 */
function xoops_login_establish_session(XoopsUser $user, bool $remember, string $redirect, ?string $verifiedGeneration = null, bool $presentedRetired = true): never
{
    global $xoopsConfig;

    // When the challenge could not confirm that the presented cookie was
    // retired, every way out says so, not only success.
    $pendingNotice = $presentedRetired ? '' : '<br>' . xoops_login_remember_not_cleared();

    // The factor row decides the session stamp and remember-me eligibility.
    // A completed challenge passes the generation it verified against, and
    // the row must still carry it: a reset between code consumption and this
    // point changes the generation, and the completion is refused rather
    // than adopted. A lookup failure here establishes nothing.
    /** @var XoopsUser2faHandler $factorHandler */
    $factorHandler = xoops_getHandler('user2fa');
    try {
        $factorRow = $factorHandler->getRow((int) $user->getVar('uid'));
    } catch (\Throwable $e) {
        redirect_header(XOOPS_URL . '/user.php', 3, _US_2FA_UNAVAILABLE . $pendingNotice);
        exit();
    }
    $factorGeneration = is_array($factorRow) ? (string) $factorRow['generation'] : '';
    // "Enrolled" here is any present row that is not disabled: a row this
    // code cannot check is a factor too, and refuses a cookie just the same.
    $factorEnrolled   = is_array($factorRow) && XoopsUser2faHandler::ROW_DISABLED !== $factorRow['state'];
    if (null !== $verifiedGeneration && (!$factorEnrolled || !hash_equals($factorGeneration, $verifiedGeneration))) {
        redirect_header(XOOPS_URL . '/user.php', 3, _US_2FA_STARTAGAIN . $pendingNotice);
        exit();
    }

    try {
        xoops_login_set_session($user, $factorGeneration, null !== $verifiedGeneration);
    } catch (\RuntimeException $e) {
        redirect_header(XOOPS_URL . '/user.php', 3, _US_2FA_UNAVAILABLE . $pendingNotice, false);
        exit();
    }

    /** @var XoopsMemberHandler $member_handler */
    $member_handler = xoops_getHandler('member');
    $user->setVar('last_login', time());
    if (!$member_handler->insertUser($user)) {
    }
    $xoopsPreload = XoopsPreload::getInstance();
    $xoopsPreload->triggerEvent('core.behavior.user.login', $user);
    // Set cookie for rememberme
    $rememberNotice = '';
    if (!empty($GLOBALS['xoopsConfig']['usercookie'])) {
        // The remember-me cookie this browser presents is retired first,
        // ticked or not and whichever account it names, so a sign-in replaces
        // it instead of leaving it live beside the new one or behind a cookie
        // the browser no longer has. When that cannot be confirmed
        // no new cookie is issued, the old one is removed here, and the
        // visitor is told; the password sign-in itself stands.
        // The fingerprint of the stored hash lets a later password change
        // revoke a token; $user already carries a rehashed password when
        // loginUser() rehashed it. The key is read only on request: reading
        // it creates the key file. An enrolled account never receives a
        // cookie in this phase, whatever the policy; a cookie for any other
        // account carries the row's generation so a later enrolment or reset
        // revokes it.
        xoops_load('XoopsUserUtility');
        $retired = XoopsUserUtility::retirePresentedRemember((int) $user->getVar('uid'), $member_handler, anyAccount: true)
            && $presentedRetired;
        $issued = $retired && $remember && !$factorEnrolled
            && XoopsUserUtility::issueRememberCookie($user, $factorGeneration, $member_handler);
        if (!$issued) {
            XoopsUserUtility::clearRememberCookie();
        }
        if (!$retired) {
            $rememberNotice = '<br>' . xoops_login_remember_not_cleared();
        } elseif ($remember && !$factorEnrolled && !$issued) {
            // Asked for and allowed, but the token store could not record the device.
            $rememberNotice = '<br>' . xoops_login_remember_not_saved();
        }
    }

    // One same-site policy for every redirect target (include/file_safety.php).
    // XOOPS_ROOT_PATH rather than __DIR__, so the include also resolves when
    // the unit tests evaluate this file in a sandbox.
    require_once XOOPS_ROOT_PATH . '/include/file_safety.php';
    $url = xoops_postLoginRedirectUrl($redirect);

    // RMV-NOTIFY
    // Perform some maintenance of notification records
    /** @var \XoopsNotificationHandler $notification_handler */
    $notification_handler = xoops_getHandler('notification');
    $notification_handler->doLoginMaintenance($user->getVar('uid'));

    redirect_header($url, '' === $rememberNotice ? 1 : 5, sprintf(_US_LOGGINGU, $user->getVar('uname')) . $rememberNotice, false);
    exit();
}

/**
 * Establish fresh session state after login or committed enrolment, without redirecting.
 *
 * @param XoopsUser $user             the authenticated account
 * @param string    $factorGeneration the factor row's generation ('' when none)
 * @param bool      $verified         whether a completed challenge or enrolment verified the factor
 *
 * @return void
 * @throws \RuntimeException when the session identifier cannot be replaced
 */
function xoops_login_set_session(XoopsUser $user, string $factorGeneration, bool $verified): void
{
    if (!$GLOBALS['sess_handler']->regenerate_id(true)) {
        $_SESSION = [];
        throw new \RuntimeException('Session rotation failed');
    }
    xoops_login_seed_session($user, $factorGeneration, $verified);
}

/**
 * Replace the session's contents with a signed-in account's state.
 *
 * Shared by password sign-in and the remember-me restore, so both stamp the
 * same keys. Nothing of the previous contents survives (form tokens, a
 * pending challenge, anonymous state). The caller rotates the session
 * identifier first.
 *
 * @param XoopsUser $user             the account
 * @param string    $factorGeneration the factor row's generation ('' when none)
 * @param bool      $verified         whether a completed challenge or enrolment verified the factor
 *
 * @return void
 */
function xoops_login_seed_session(XoopsUser $user, string $factorGeneration, bool $verified): void
{
    $_SESSION = [];
    $_SESSION['xoopsUserId'] = $user->getVar('uid');
    $_SESSION['xoopsUserGroups'] = $user->getGroups();
    xoops_load('XoopsUserUtility');
    $_SESSION['xoopsUserPfp'] = XoopsUserUtility::sessionFingerprint($user);
    $_SESSION['xoops2faGeneration'] = $factorGeneration;
    $_SESSION['xoops2faVerified'] = $verified;
    $theme = xoops_validateThemeName((string) $user->getVar('theme', 'n'));
    if ('' !== $theme && in_array($theme, $GLOBALS['xoopsConfig']['theme_set_allowed'], true)) {
        $_SESSION['xoopsUserTheme'] = $theme;
    }
}

/**
 * Sign in from the remember-me cookie when the session holds no account.
 *
 * Runs from include/common.php on every request. It does nothing (and reads
 * no key) when the session is signed in, a second-factor challenge is
 * pending, the feature is disabled or no cookie was sent.
 *
 * The cookie's own checks are XoopsUserUtility::rememberedUser(). Then the
 * factor: only an account with no row or a disabled one restores from a
 * cookie (an enrolled row, or one this code cannot check, refuses), and the
 * token's factor generation must be the row's, so a cookie issued before the
 * last factor change is refused. Then its device credential must be a live
 * token row (XoopsTokenHandler::isLive()). The session identifier must then change
 * before the account is attached, so an identifier someone else chose (a
 * planted cookie, the SSL bridge's posted identifier) never becomes a signed-in
 * session, and the session starts empty, as a password sign-in does.
 *
 * The cookie is removed only when it is refused. When the check cannot be
 * made right now (no signing key, a failed factor or token lookup, a session
 * identifier that did not change) the visitor stays anonymous and the cookie
 * is kept for a later request. The cookie is never renewed here: it expires
 * 30 days after the password sign-in that issued it.
 *
 * @param XoopsMemberHandler $memberHandler loads the claimed account
 *
 * @return string 'none', 'restored', 'rejected' (cookie removed) or 'unavailable' (cookie kept)
 */
function xoops_login_restore_remembered(object $memberHandler): string
{
    xoops_load('XoopsUserUtility');
    $name = XoopsUserUtility::rememberCookieName();
    if (!empty($_SESSION['xoopsUserId']) || isset($_SESSION['xoops2faPending']) || '' === $name) {
        return 'none';
    }
    // A token is base64url and dots, which the string filter leaves as it is;
    // a cookie that is not a string reads as ''.
    $token = \Xmf\Request::getString($name, '', 'COOKIE');
    if ('' === $token) {
        return 'none';
    }
    $found = XoopsUserUtility::rememberedUser($token, $memberHandler);
    if (null === $found) {
        return 'unavailable';
    }
    if (false === $found) {
        XoopsUserUtility::clearRememberCookie();

        return 'rejected';
    }
    $user = $found['user'];
    try {
        $row = xoops_getHandler('user2fa')->getRow((int) $user->getVar('uid'));
    } catch (\Throwable $e) {
        return 'unavailable';
    }
    $generation = is_array($row) ? (string) $row['generation'] : '';
    if ((is_array($row) && XoopsUser2faHandler::ROW_DISABLED !== $row['state']) || !hash_equals($generation, $found['fgen'])) {
        XoopsUserUtility::clearRememberCookie();

        return 'rejected';
    }
    // The device credential must still be live: logout, "forget remembered
    // devices", a newer sign-in in the same browser and a change of the
    // account's level retire it. Checked without using it up, so the cookie
    // keeps working until then; a store that cannot be read keeps it too.
    $tokens = $memberHandler->getTokenHandler();
    $live = null === $tokens ? null : $tokens->isLive((int) $user->getVar('uid'), XoopsMemberHandler::REMEMBER_SCOPE, $found['rt']);
    if (null === $live) {
        return 'unavailable';
    }
    if (false === $live) {
        XoopsUserUtility::clearRememberCookie();

        return 'rejected';
    }
    // regenerate_id() reports success without rotating when rotation is
    // turned off, so the identifier itself is compared. A failing session
    // store may also throw, under an error handler that turns its warning
    // into an exception.
    $previousId = session_id();
    try {
        $rotated = $GLOBALS['sess_handler']->regenerate_id(true) && '' !== session_id() && session_id() !== $previousId;
    } catch (\Throwable $e) {
        $rotated = false;
    }
    if (!$rotated) {
        return 'unavailable';
    }
    xoops_login_seed_session($user, $generation, false);

    return 'restored';
}
