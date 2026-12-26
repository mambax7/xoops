<?php
/**
 * Unlock a session with the password.
 *
 * include/common.php calls xoops_unlock_session() when the session is locked
 * (class/XoopsSessionLock.php). The page asks for the password and carries the
 * fields of the form that was sent, so that the same request goes on after the
 * right password, as if the time had not ended. This file declares functions
 * only; it has no side effects on include.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package         core
 * @since           2.8.0
 */
declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/** Fields of the password page itself; everything else belongs to the form that was sent. */
const XOOPS_UNLOCK_FIELDS = ['xoops_unlock', 'xoops_unlock_pass', 'xoops_unlock_user', 'xoops_unlock_leave', 'xoops_unlock_form', 'xoops_unlock_files'];

/**
 * Ask for the password where the visitor needs the account, and take the answer.
 *
 * The visitor is a guest on all other pages. Returns when the request can go
 * on: as a guest, or with the unlocked session.
 *
 * @param array<string, mixed> $locked        see XoopsSessionLock::locked()
 * @param XoopsMemberHandler   $memberHandler loads the account
 *
 * @return void
 */
function xoops_unlock_session(array $locked, object $memberHandler): void
{
    // Another site must not answer for the account: no sign-out, no wrong password.
    $answer = 'POST' === \Xmf\Request::getMethod() && \Xmf\Request::hasVar('xoops_unlock', 'POST') && !xoops_login_is_cross_site();
    if (!$answer && !xoops_unlock_is_needed($locked)) {
        return;
    }
    $user = $memberHandler->getUser($locked['uid']);
    if (!($user instanceof XoopsUser) || !$user->isActive() || ($answer && \Xmf\Request::hasVar('xoops_unlock_leave', 'POST'))) {
        $_SESSION = [];
        // A remember-me cookie that could not be checked right now must not sign in later.
        xoops_load('XoopsUserUtility');
        XoopsUserUtility::retirePresentedRemember($locked['uid'], $memberHandler, anyAccount: true);
        XoopsUserUtility::clearRememberCookie();
        header('Location: ' . XOOPS_URL . '/user.php', true, 303);
        exit();
    }
    if (!xoops_unlock_is_page()) {
        // A script of a page cannot show the password page.
        http_response_code(401);
        header('Cache-Control: no-store');
        header('Content-Type: text/plain; charset=UTF-8');
        exit(_US_UNLOCK_SCRIPT);
    }
    $error = '';
    if ($answer) {
        require_once XOOPS_ROOT_PATH . '/include/twofactor.php';
        $authenticated = xoops_2fa_reauthenticate($user, ...xoops_login_posted_passwords('xoops_unlock_pass'));
        if (false !== $authenticated) {
            if (!xoops_unlock_open($locked, $authenticated)) {
                xoops_unlock_page($user, _US_UNLOCK_AGAIN);
            }
            $form = \Xmf\Request::hasVar('xoops_unlock_form', 'POST');
            foreach (XOOPS_UNLOCK_FIELDS as $field) {
                unset($_POST[$field], $_REQUEST[$field]);
            }
            if ($form) {
                return;
            }
            header('Location: ' . xoops_unlock_url(), true, 303);
            exit();
        }
        $_SESSION = XoopsSessionLock::refuse($_SESSION);
        if (null === XoopsSessionLock::locked($_SESSION, time())) {
            redirect_header(XOOPS_URL . '/user.php', 5, _US_INCORRECTLOGIN);
            exit();
        }
        $error = _US_UNLOCK_WRONG;
    }
    xoops_unlock_page($user, $error);
}

/**
 * Whether this request needs the account of the locked session.
 *
 * @param array<string, mixed> $locked see XoopsSessionLock::locked()
 *
 * @return bool true for the administration, the sign-in page, and a form that was open when the time ended
 */
function xoops_unlock_is_needed(array $locked): bool
{
    $script = \Xmf\Request::getString('SCRIPT_NAME', '', 'SERVER');

    return 'admin' === ($GLOBALS['xoopsOption']['pagetype'] ?? '')
        || 1 === preg_match('~/admin(?:/|\.php$)~', $script)
        || ('GET' === \Xmf\Request::getMethod() && str_ends_with($script, '/user.php') && !\Xmf\Request::hasVar('op', 'GET'))
        || ('POST' === \Xmf\Request::getMethod() && XoopsSessionLock::ownsForm($locked, $_POST));
}

/**
 * Whether the browser will show the answer as a page.
 *
 * @return bool
 */
function xoops_unlock_is_page(): bool
{
    if ('xmlhttprequest' === strtolower(\Xmf\Request::getString('HTTP_X_REQUESTED_WITH', '', 'SERVER'))) {
        return false;
    }
    $target = strtolower(\Xmf\Request::getString('HTTP_SEC_FETCH_DEST', '', 'SERVER'));

    return '' === $target || in_array($target, ['document', 'iframe', 'frame'], true);
}

/**
 * Open the locked session for the account that gave its password.
 *
 * include/common.php then makes its usual checks of the account and the
 * second factor, as on every request.
 *
 * @param array<string, mixed> $locked see XoopsSessionLock::locked()
 * @param XoopsUser            $user   the account, as the sign-in returned it
 *
 * @return bool false when the session identifier did not change
 */
function xoops_unlock_open(array $locked, XoopsUser $user): bool
{
    // regenerate_id() reports success without a new identifier when rotation is turned off.
    $previous = session_id();
    if (!$GLOBALS['sess_handler']->regenerate_id(true) || '' === session_id() || session_id() === $previous) {
        return false;
    }
    $_SESSION = XoopsSessionLock::unlock($locked, time());
    // The sign-in can store the password with a newer method, which changes the fingerprint.
    xoops_load('XoopsUserUtility');
    $_SESSION['xoopsUserPfp'] = XoopsUserUtility::sessionFingerprint($user);

    return true;
}

/**
 * The address of this request on this site, whatever host the request named.
 *
 * @return string
 */
function xoops_unlock_url(): string
{
    $site = parse_url(XOOPS_URL);
    $path = '/' . ltrim((string) preg_replace('/[\x00-\x20\x7f]/', '', (string) ($_SERVER['REQUEST_URI'] ?? '')), '/\\');

    return ($site['scheme'] ?? 'http') . '://' . ($site['host'] ?? '') . (isset($site['port']) ? ':' . $site['port'] : '') . $path;
}

/**
 * The fields of the form that was sent, one entry for each value.
 *
 * @param array<array-key, mixed> $fields
 * @param string                  $parent name of the field that has these as its values
 *
 * @return list<array{name: string, value: string}>
 */
function xoops_unlock_fields(array $fields, string $parent = ''): array
{
    $list = [];
    foreach ($fields as $name => $value) {
        if ('' === $parent && in_array($name, XOOPS_UNLOCK_FIELDS, true)) {
            continue;
        }
        $name = '' === $parent ? (string) $name : $parent . '[' . $name . ']';
        $list = [...$list, ...(is_array($value) ? xoops_unlock_fields($value, $name) : [['name' => $name, 'value' => (string) $value]])];
    }

    return $list;
}

/**
 * Show the password page and end the request.
 *
 * @param XoopsUser $user  the account of the locked session
 * @param string    $error text about the last try, or ''
 *
 * @return never
 */
function xoops_unlock_page(XoopsUser $user, string $error): never
{
    // A form of another site must not go on with this account.
    $form = 'POST' === \Xmf\Request::getMethod() && !xoops_login_is_cross_site()
        && (!\Xmf\Request::hasVar('xoops_unlock', 'POST') || \Xmf\Request::hasVar('xoops_unlock_form', 'POST'));
    $files = $form && (\Xmf\Request::hasVar('xoops_unlock_files', 'POST') || array_filter($_FILES, static fn(array $file): bool => [] !== array_filter((array) ($file['name'] ?? []))));

    require_once XOOPS_ROOT_PATH . '/class/template.php';
    $tpl          = new XoopsTpl();
    $tpl->caching = 0;
    $tpl->assign([
        'lang'      => _LANGCODE,
        'direction' => \Xmf\I18n\Direction::isRtl(_LANGCODE) ? 'rtl' : 'ltr',
        'sitename'  => (string) $GLOBALS['xoopsConfig']['sitename'],
        'name'      => (string) ($user->getVar('name', 'n') ?: $user->getVar('uname', 'n')),
        'uname'     => (string) $user->getVar('uname', 'n'),
        'action'    => xoops_unlock_url(),
        'error'     => $error,
        'form'      => $form,
        'files'     => (bool) $files,
        // Exactly as they were typed: the module that gets them filters them, as always.
        'fields'    => $form ? xoops_unlock_fields($_POST) : [],
    ]);
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=UTF-8');
    // The file itself, so that the page works before the System module is updated.
    $tpl->display(XOOPS_ROOT_PATH . '/modules/system/templates/system_unlock.tpl');
    exit();
}
