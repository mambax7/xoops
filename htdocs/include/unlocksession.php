<?php
/**
 * Unlock the session of an administrator with the password.
 *
 * include/common.php calls xoops_unlock_session() when the session is locked
 * (class/XoopsAdminSession.php). The page asks for the password and carries the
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
 * @param array<string, mixed> $locked        see XoopsAdminSession::locked()
 * @param XoopsMemberHandler   $memberHandler loads the account
 *
 * @return void
 */
function xoops_unlock_session(array $locked, object $memberHandler): void
{
    // Another site must not answer for the administrator: no sign-out, no wrong password.
    $answer = 'POST' === \Xmf\Request::getMethod() && isset($_POST['xoops_unlock']) && !xoops_login_is_cross_site();
    if (!$answer && !xoops_unlock_is_needed($locked)) {
        return;
    }
    $user = $memberHandler->getUser($locked['uid']);
    if (!($user instanceof XoopsUser) || !$user->isActive() || ($answer && isset($_POST['xoops_unlock_leave']))) {
        $_SESSION = [];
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
            $form = isset($_POST['xoops_unlock_form']);
            foreach (XOOPS_UNLOCK_FIELDS as $field) {
                unset($_POST[$field], $_REQUEST[$field]);
            }
            if ($form) {
                return;
            }
            header('Location: ' . xoops_unlock_url(), true, 303);
            exit();
        }
        $_SESSION = XoopsAdminSession::refuse($_SESSION);
        if (null === XoopsAdminSession::locked($_SESSION, time())) {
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
 * @param array<string, mixed> $locked see XoopsAdminSession::locked()
 *
 * @return bool true for the administration, and for a form that was open when the time ended
 */
function xoops_unlock_is_needed(array $locked): bool
{
    $script = \Xmf\Request::getString('SCRIPT_NAME', '', 'SERVER');

    return 'admin' === ($GLOBALS['xoopsOption']['pagetype'] ?? '')
        || 1 === preg_match('~/admin(?:/|\.php$)~', $script)
        || ('POST' === \Xmf\Request::getMethod() && XoopsAdminSession::ownsForm($locked, $_POST));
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
 * @param array<string, mixed> $locked see XoopsAdminSession::locked()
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
    $_SESSION = XoopsAdminSession::unlock($locked, time());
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
 * The fields of the form that was sent, as hidden fields.
 *
 * @param array<array-key, mixed> $fields
 * @param string                  $parent name of the field that has these as its values
 *
 * @return string HTML
 */
function xoops_unlock_hidden_fields(array $fields, string $parent = ''): string
{
    $html = '';
    foreach ($fields as $name => $value) {
        if ('' === $parent && in_array($name, XOOPS_UNLOCK_FIELDS, true)) {
            continue;
        }
        $name = '' === $parent ? (string) $name : $parent . '[' . $name . ']';
        $html .= is_array($value)
            ? xoops_unlock_hidden_fields($value, $name)
            : '<input type="hidden" name="' . xoops_unlock_escape($name) . '" value="' . xoops_unlock_escape((string) $value) . "\">\n";
    }

    return $html;
}

/**
 * @param string $text
 *
 * @return string text for HTML
 */
function xoops_unlock_escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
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
        && (!isset($_POST['xoops_unlock']) || isset($_POST['xoops_unlock_form']));
    $files = $form && (isset($_POST['xoops_unlock_files']) || array_filter($_FILES, static fn(array $file): bool => [] !== array_filter((array) ($file['name'] ?? []))));
    $name  = (string) ($user->getVar('name', 'n') ?: $user->getVar('uname', 'n'));
    $e     = xoops_unlock_escape(...);
    $rtl   = \Xmf\I18n\Direction::isRtl(_LANGCODE) ? 'rtl' : 'ltr';
    $site  = (string) $GLOBALS['xoopsConfig']['sitename'];

    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html>
<html lang="' . $e(_LANGCODE) . '" dir="' . $rtl . '">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>' . $e(_US_UNLOCK_TITLE . ' - ' . $site) . '</title>
<style>
:root { color-scheme: light dark; --page: #f4f6fa; --card: #fff; --text: #1a2233; --muted: #55607a; --line: #c9d1e0; --main: #1d54a8; --on: #fff; --bad: #a3241c; }
@media (prefers-color-scheme: dark) { :root { --page: #0f1522; --card: #182233; --text: #e8edf7; --muted: #a4b0c8; --line: #3a475f; --main: #8ab6f9; --on: #0f1522; --bad: #ff9d94; } }
* { box-sizing: border-box; }
body { display: grid; min-height: 100vh; margin: 0; padding: 16px; place-items: center; background: var(--page); color: var(--text); font: 16px/1.5 system-ui, sans-serif; }
main { width: 100%; max-width: 420px; padding: 28px; border: 1px solid var(--line); border-radius: 12px; background: var(--card); }
h1 { margin: 0 0 8px; font-size: 22px; line-height: 1.3; }
p { margin: 0 0 14px; }
.site { margin: 0 0 4px; color: var(--muted); font-size: 14px; }
.note { color: var(--muted); font-size: 14px; }
.error { color: var(--bad); font-weight: 600; }
label { display: block; margin: 0 0 4px; font-weight: 600; }
input[type="password"] { width: 100%; margin: 0 0 16px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; background: var(--page); color: var(--text); font: inherit; }
.user { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.buttons { display: flex; flex-wrap: wrap; gap: 10px; }
button { padding: 10px 18px; border: 1px solid var(--main); border-radius: 8px; background: var(--main); color: var(--on); font: inherit; font-weight: 600; cursor: pointer; }
button[name] { background: none; color: var(--main); }
:is(input, button):focus-visible { outline: 3px solid var(--main); outline-offset: 2px; }
</style>
</head>
<body>
<main>
<p class="site">' . $e($site) . '</p>
<h1>' . sprintf($e(_US_UNLOCK_HELLO), '<bdi>' . $e($name) . '</bdi>') . '</h1>
<p id="why">' . $e($form ? _US_UNLOCK_FORM : _US_UNLOCK_PAGE) . '</p>
' . ($files ? '<p class="note">' . $e(_US_UNLOCK_FILES) . '</p>' : '') . '
' . ('' !== $error ? '<p class="error" role="alert">' . $e($error) . '</p>' : '') . '
<form method="post" action="' . $e(xoops_unlock_url()) . '">
<input type="hidden" name="xoops_unlock" value="1">
<input class="user" type="text" name="xoops_unlock_user" value="' . $e((string) $user->getVar('uname', 'n')) . '" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
<label for="pass">' . $e(_US_PASSWORD) . '</label>
<input id="pass" type="password" name="xoops_unlock_pass" autocomplete="current-password" aria-describedby="why" autofocus>
<div class="buttons">
<button type="submit">' . $e(_US_UNLOCK_CONTINUE) . '</button>
<button type="submit" name="xoops_unlock_leave" value="1">' . $e(_US_UNLOCK_LEAVE) . '</button>
</div>
' . ($form ? "<input type=\"hidden\" name=\"xoops_unlock_form\" value=\"1\">\n" : '') . ($files ? "<input type=\"hidden\" name=\"xoops_unlock_files\" value=\"1\">\n" : '') . ($form ? xoops_unlock_hidden_fields($_POST) : '') . '</form>
</main>
</body>
</html>
';
    exit();
}
