<?php
/**
 * Remembered devices over HTTP: each remember-me cookie is one server-side credential
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
/** Logout, "forget remembered devices", replacement, expiry, storage failure and reactivation, with several cookie jars. */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require __DIR__ . '/helpers.php';

/**
 * Whether a client holding only this remember-me cookie is signed in by it, and as whom.
 */
function devicesRestoresAs(InstalledSite $site, string $cookieName, string $cookie): ?int
{
    $jar = [$cookieName => $cookie];
    $site->request('/user.php', $jar);

    return authUid($site, $jar);
}

/**
 * The browser comes back after its PHP session ended: it keeps only its remember-me cookie.
 */
function devicesNewVisit(array &$jar): void
{
    unset($jar['PHPSESSID']);
}

/**
 * The message the last redirect left in the jar's session (redirect_message_ajax is on in the seed).
 */
function devicesNotice(InstalledSite $site, array $jar): string
{
    return (string) ($site->session($jar)['redirect_message'] ?? '');
}

/**
 * The live rememberme rows of an account.
 */
function devicesLiveRows(InstalledSite $site, int $uid): int
{
    $row = $site->db()->execute_query(
        "SELECT COUNT(*) AS n FROM `{$site->prefix}_tokens` WHERE uid=? AND scope='rememberme' AND used_at=0 AND expires_at>?",
        [$uid, time()]
    )->fetch_assoc();

    return (int) $row['n'];
}

/**
 * The claims of a JWT, decoded without checking it: the server checks the signature.
 */
function devicesClaims(string $token): array
{
    $parts = explode('.', $token);
    authCheck(count($parts) === 3, 'The remember-me cookie is not a JWT');

    return (array) json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
}

/**
 * Asks to forget the account's remembered devices from a signed-in jar and
 * fails unless only the confirmation form's POST, with the token in its body,
 * does it, and the jar stays signed in without its own remember-me cookie.
 *
 * @throws RuntimeException naming the step that failed
 */
function devicesForgetAll(InstalledSite $site, array &$jar, string $path, string $cookieName, string $route): void
{
    $uid = authUid($site, $jar);
    authCheck($uid !== null, $route . ': the client is not signed in');
    // Counted before the first GET, which must forget nothing either.
    $before = devicesLiveRows($site, $uid);
    authCheck($before > 0, $route . ': no remembered device to forget');
    $presented = $jar[$cookieName] ?? null;
    [$page, $at] = authFollow($site, $jar, $path);
    authCheck(devicesLiveRows($site, $uid) === $before, $route . ': the GET that asks for confirmation forgot a device');
    authCheck(($jar[$cookieName] ?? null) === $presented, $route . ': the GET that asks for confirmation changed this client\'s remember-me cookie');
    $form = authTokenForm($page);
    authCheck(($form['fields']['op'] ?? '') === 'forgetall', $route . ': a GET did not ask for confirmation: ' . substr(strip_tags($page['body']), 0, 500));
    $token = array_filter($form['fields'], static fn ($name) => str_starts_with($name, 'XOOPS_TOKEN'), ARRAY_FILTER_USE_KEY);
    $tokenless = array_diff_key($form['fields'], $token);

    authFollow($site, $jar, authWithQuery($path, $token));
    authCheck(devicesLiveRows($site, $uid) === $before, $route . ': a GET carrying a valid token forgot the devices');
    // The form posts where its action says; the route under test also takes the POST itself.
    $targets = array_unique([authResolve($site, $at, $form['action']), authResolve($site, $at, strtok($path, '?'))]);
    foreach ($targets as $target) {
        $site->request(authWithQuery($target, $token), $jar, $tokenless);
        authCheck(devicesLiveRows($site, $uid) === $before, $route . ': a POST to ' . $target . ' with its token only in the query string forgot the devices');
    }

    $target = end($targets);
    $site->request($target, $jar, $form['fields']);
    authCheck(devicesLiveRows($site, $uid) === 0, $route . ': the confirmed POST left a remembered device');
    authCheck(authUid($site, $jar) === $uid, $route . ': forgetting the devices signed this client out');
    authCheck(!isset($jar[$cookieName]), $route . ': this client kept its remember-me cookie');
}

$site = new InstalledSite('auth');
$status = 0;
try {
    $site->start([], true);
    mkdir($site->temp . '/data/configs/textsanitizer', 0700);
    mkdir($site->temp . '/data/configs/captcha', 0700);
    $cookieName = (string) ($site->db()->query("SELECT conf_value FROM `{$site->prefix}_config` WHERE conf_modid=0 AND conf_name='usercookie'")->fetch_assoc()['conf_value'] ?? '');
    authCheck($cookieName !== '', 'The seeded site has no remember-me cookie name');
    // A second, ordinary account (Registered Users), for the account switch and reactivation.
    $site->db()->execute_query(
        "INSERT INTO `{$site->prefix}_users` (uid, uname, name, email, pass, level, user_regdate, user_sig, bio) VALUES (2, 'devuser', '', 'dev@example.invalid', ?, 1, ?, '', '')",
        [password_hash('dev-password-only', PASSWORD_DEFAULT), time()]
    );
    $site->db()->query("INSERT INTO `{$site->prefix}_groups_users_link` (groupid, uid) VALUES (2, 2)");

    // One deadline: the row, the token's exp and the cookie's expiry are the same second.
    $deviceA = [];
    $sentAt = time();
    $response = authSignIn($site, $deviceA, true);
    $receivedAt = time();
    $issued = authIssued($response, $cookieName);
    authCheck(count($issued) === 1 && authUid($site, $deviceA) === 1, 'Remembered sign-in did not issue one cookie: ' . $response['headers']);
    $claims = devicesClaims($deviceA[$cookieName]);
    authCheck(is_string($claims['rt'] ?? null) && preg_match('/^[A-Za-z0-9_-]{43}$/D', $claims['rt']) === 1, 'The remember-me token carries no credential: ' . json_encode(array_keys($claims)));
    $row = $site->db()->execute_query(
        "SELECT expires_at FROM `{$site->prefix}_tokens` WHERE uid=1 AND scope='rememberme' AND hash=?",
        [hash('sha256', $claims['rt'])]
    )->fetch_assoc();
    authCheck(is_array($row), 'The remembered sign-in stored no row for its credential');
    // The cookie's Expires attribute is the server's deadline; a browser counts Max-Age from when the
    // response arrives, so its own expiry can lag by the request's duration.
    $cookieExpires = preg_match('/;\s*Expires=([^;]+)/i', $issued[0]['line'], $found) === 1 ? strtotime(trim($found[1])) : false;
    authCheck((int) $row['expires_at'] === $claims['exp'] && $cookieExpires === $claims['exp'], 'Row, token and cookie expire at different seconds: row ' . $row['expires_at'] . ', exp ' . $claims['exp'] . ', cookie ' . $issued[0]['line']);
    // PHP computes Max-Age when setcookie() runs and the client adds it to the time of receipt, so the
    // client's expiry trails the deadline by at most the sign-in's duration (one second each side for rounding).
    authCheck(
        $issued[0]['expires'] >= $claims['exp'] - 1 && $issued[0]['expires'] <= $claims['exp'] + ($receivedAt - $sentAt) + 1,
        'The cookie\'s Max-Age does not end at the deadline: ' . $issued[0]['line']
    );
    authQuiet($site, 'Remembered sign-in');
    echo "PASS: one remembered sign-in stores one credential with one deadline\n";

    // Two devices; one logs out; only its own cookie stops working.
    $deviceB = [];
    authSignIn($site, $deviceB, true);
    $cookieA = $deviceA[$cookieName];
    $cookieB = $deviceB[$cookieName];
    authConfirmedSignOut($site, $deviceA, '/user.php?op=logout', $cookieName, 'Device A sign-out');
    authCheck(devicesRestoresAs($site, $cookieName, $cookieA) === null, 'A copy of the signed-out device\'s cookie still signs in');
    authCheck(devicesRestoresAs($site, $cookieName, $cookieB) === 1, 'Signing out one device stopped the other one\'s cookie');
    authQuiet($site, 'Per-device sign-out');
    echo "PASS: logout revokes the presented cookie only\n";

    // Logout after the PHP session expired: the confirmation page restores, the POST revokes.
    $expired = [$cookieName => $cookieB];
    $site->request('/user.php', $expired);
    $site->db()->execute_query("DELETE FROM `{$site->prefix}_session` WHERE sess_id=?", [$expired['PHPSESSID']]);
    authCheck(authUid($site, $expired) === null, 'The session row was not deleted');
    authCheck(authSignOut($site, $expired, '/user.php?op=logout'), 'The sign-out link did not restore and ask for confirmation after the session expired');
    authCheck(authUid($site, $expired) === null && !isset($expired[$cookieName]), 'Sign-out after the session expired did not end the session and remove the cookie');
    authCheck(devicesRestoresAs($site, $cookieName, $cookieB) === null, 'A cookie signed out after its session expired still signs in');
    authQuiet($site, 'Sign-out after the session expired');
    echo "PASS: logout after the PHP session expired revokes the cookie\n";

    // A second remembered sign-in in the same browser retires the first cookie; so does one without "remember me".
    $browser = [];
    authSignIn($site, $browser, true);
    $first = $browser[$cookieName];
    devicesNewVisit($browser);
    authSignIn($site, $browser, true);
    authCheck(isset($browser[$cookieName]) && $browser[$cookieName] !== $first, 'The second remembered sign-in issued no new cookie');
    authCheck(devicesRestoresAs($site, $cookieName, $first) === null, 'The replaced cookie still signs in');
    $second = $browser[$cookieName];
    devicesNewVisit($browser);
    $response = authSignIn($site, $browser, false);
    authCheck(authUid($site, $browser) === 1 && !isset($browser[$cookieName]), 'Sign-in without "remember me" kept or issued a cookie: ' . $response['headers']);
    authCheck(devicesRestoresAs($site, $cookieName, $second) === null, 'A cookie the browser presented to a sign-in without "remember me" still signs in');
    authQuiet($site, 'Replacement');
    echo "PASS: a new sign-in in the same browser retires the cookie it presented\n";

    // An account switch retires the cookie the browser presented, whichever account it names: the browser
    // loses it to the new sign-in. Only that one row: the first account's other devices stay remembered.
    $elsewhere = [];
    authSignIn($site, $elsewhere, true);
    $adminCookie = $elsewhere[$cookieName];
    $userCookie = '';
    foreach ([[true, 'with'], [false, 'without']] as [$remember, $label]) {
        $shared = [];
        authSignIn($site, $shared, true);
        $presented = $shared[$cookieName];
        devicesNewVisit($shared);
        $response = authSignIn($site, $shared, $remember, '/user.php', 'devuser', 'dev-password-only');
        authCheck(authUid($site, $shared) === 2, 'The second account did not sign in ' . $label . ' "remember me": ' . $response['headers']);
        authCheck(devicesRestoresAs($site, $cookieName, $presented) === null, 'Signing in as another account ' . $label . ' "remember me" left the presented cookie live');
        authCheck($remember === isset($shared[$cookieName]), 'Signing in as another account ' . $label . ' "remember me" got the wrong cookie: ' . $response['headers']);
        if ($remember) {
            $userCookie = $shared[$cookieName];
        }
    }
    authCheck(devicesRestoresAs($site, $cookieName, $adminCookie) === 1, 'An account switch retired another device of the first account');
    authCheck(devicesRestoresAs($site, $cookieName, $userCookie) === 2, 'The second account\'s new cookie does not sign in');
    authQuiet($site, 'Account switch');
    echo "PASS: an account switch retires the presented cookie only, with and without \"remember me\"\n";

    // Forget all: every remembered device of the account, from a signed-in client.
    $phone = [];
    authSignIn($site, $phone, true);
    $laptop = [];
    authSignIn($site, $laptop, true);
    $phoneCookie = $phone[$cookieName];
    $laptopCookie = $laptop[$cookieName];
    // Restored before the request: that session keeps its normal lifetime.
    $openSession = [$cookieName => $phoneCookie];
    $site->request('/user.php', $openSession);
    authCheck(authUid($site, $openSession) === 1, 'The phone cookie did not restore');
    devicesForgetAll($site, $laptop, '/user.php?op=forgetall', $cookieName, 'Forget all');
    authCheck(devicesRestoresAs($site, $cookieName, $phoneCookie) === null && devicesRestoresAs($site, $cookieName, $laptopCookie) === null, 'A forgotten device still signs in');
    $site->request('/user.php', $openSession);
    authCheck(authUid($site, $openSession) === 1, 'Forgetting the devices ended a session that was already open');
    authCheck(devicesRestoresAs($site, $cookieName, $adminCookie) === null, 'An older remembered device of the account survived forget all');
    authCheck(devicesRestoresAs($site, $cookieName, $userCookie) === 2, 'Forget all reached another account');
    authQuiet($site, 'Forget all');
    echo "PASS: forget all stops every remembered device of the account and only that account\n";

    $visitor = [];
    $response = $site->request('/user.php?op=forgetall', $visitor);
    authCheck(authUid($site, $visitor) === null && authTokenForm($response) === null, 'A visitor was offered to forget devices');
    authQuiet($site, 'Forget all for a visitor');
    echo "PASS: a visitor cannot forget devices\n";

    // The core Edit Profile link (the seed has no Profile tables, so Profile's own
    // edit page cannot be loaded here). With Profile on, both routes post the
    // confirmation to core user.php, which Profile's preload must let through.
    $editor = [];
    authSignIn($site, $editor, false);
    [$page] = authFollow($site, $editor, '/edituser.php');
    authCheck(str_contains($page['body'], 'user.php?op=forgetall'), 'Edit Profile has no "Forget remembered devices" link: ' . substr(strip_tags($page['body']), 0, 500));
    $site->setModuleActive('profile', true);
    try {
        foreach (['/user.php?op=forgetall' => 'Forget all through the core link with Profile on', '/modules/profile/user.php?op=forgetall' => 'Forget all through Profile'] as $path => $route) {
            $other = [];
            authSignIn($site, $other, true, '/modules/profile/user.php');
            $otherCookie = $other[$cookieName];
            $client = [];
            authSignIn($site, $client, true, '/modules/profile/user.php');
            devicesForgetAll($site, $client, $path, $cookieName, $route);
            authCheck(devicesRestoresAs($site, $cookieName, $otherCookie) === null, $route . ': a forgotten device still signs in');
        }
        authQuiet($site, 'Forget all with Profile on');
    } finally {
        $site->setModuleActive('profile', false);
    }
    echo "PASS: Edit Profile links to forget all, and both routes forget with Profile on\n";

    // Protector's ban saves through the member handler, so it forgets the account's devices too.
    // (Covered by the insertUser() unit tests; here the call site is checked.)
    $protector = (string) file_get_contents(dirname(__DIR__, 3) . '/htdocs/xoops_lib/modules/protector/class/protector.php');
    authCheck(preg_match('/function deactivateCurrentUser\(\).*?\$memberHandler->insertUser\(\$xoopsUser\);/s', $protector) === 1, 'Protector deactivates an account without the member handler');

    // Storage unavailable: restore stays anonymous and keeps the cookie; logout and replacement say so.
    $tablet = [];
    authSignIn($site, $tablet, true);
    $tabletCookie = $tablet[$cookieName];
    $site->db()->query("RENAME TABLE `{$site->prefix}_tokens` TO `{$site->prefix}_tokens_off`");
    try {
        $waiting = [$cookieName => $tabletCookie];
        $site->request('/user.php', $waiting);
        authCheck(authUid($site, $waiting) === null && ($waiting[$cookieName] ?? '') === $tabletCookie, 'With the token store unavailable, a restore signed in or removed the cookie');
        $site->request('/user.php', $tablet);
        authCheck(authUid($site, $tablet) === 1, 'The tablet session ended');
        [$page, $at] = authFollow($site, $tablet, '/user.php?op=logout');
        $form = authTokenForm($page);
        $site->request(authResolve($site, $at, $form['action']), $tablet, $form['fields']);
        authCheck(authUid($site, $tablet) === null && !isset($tablet[$cookieName]), 'With the token store unavailable, logout did not end this device\'s session');
        authCheck(str_contains(devicesNotice($site, $tablet), 'could not confirm'), 'Logout did not say that revocation was unconfirmed: ' . devicesNotice($site, $tablet));
        $presenting = [$cookieName => $tabletCookie];
        $response = authSignIn($site, $presenting, true);
        authCheck(authUid($site, $presenting) === 1, 'With the token store unavailable, a password sign-in failed: ' . $response['headers']);
        authCheck(!isset($presenting[$cookieName]) && authIssued($response, $cookieName) === [], 'A sign-in that could not retire the presented cookie issued one: ' . $response['headers']);
        authCheck(str_contains(devicesNotice($site, $presenting), 'could not be cleared'), 'The sign-in did not say the presented cookie was not cleared: ' . devicesNotice($site, $presenting));
    } finally {
        $site->db()->query("RENAME TABLE `{$site->prefix}_tokens_off` TO `{$site->prefix}_tokens`");
        $site->newProblems();
    }
    authCheck(devicesRestoresAs($site, $cookieName, $tabletCookie) === 1, 'The kept cookie did not restore once the token store returned');
    authQuiet($site, 'The restore after the token store returned');
    echo "PASS: an unavailable token store keeps cookies, and logout and sign-in report it\n";

    // Deactivation and reactivation outside activateUser(): System, Users, activate.
    $member = [];
    authSignIn($site, $member, true, '/user.php', 'devuser', 'dev-password-only');
    $memberCookie = $member[$cookieName];
    $site->db()->query("UPDATE `{$site->prefix}_users` SET level=0 WHERE uid=2");
    authCheck(devicesRestoresAs($site, $cookieName, $memberCookie) === null, 'An inactive account was restored');
    $admin = [];
    authSignIn($site, $admin, false);
    [$page] = authFollow($site, $admin, '/modules/system/admin.php?fct=users&user_type=inactv');
    authCheck(preg_match('~admin\.php\?fct=users&amp;op=users_active&amp;uid=2&amp;XOOPS_TOKEN_REQUEST=([^"&]+)~', $page['body'], $link) === 1, 'System, Users offered no activate link for the inactive account: ' . substr(strip_tags($page['body']), 0, 500));
    $site->request('/modules/system/admin.php?fct=users&op=users_active&uid=2&XOOPS_TOKEN_REQUEST=' . $link[1], $admin);
    authCheck((int) $site->db()->query("SELECT level FROM `{$site->prefix}_users` WHERE uid=2")->fetch_assoc()['level'] === 1, 'System, Users did not activate the account');
    authCheck(devicesRestoresAs($site, $cookieName, $memberCookie) === null, 'Reactivating the account revived its old remember-me cookie');
    authQuiet($site, 'Reactivation');
    echo "PASS: reactivation does not revive an old remember-me cookie\n";

    // The cleanup's statement (XoopsTokenHandler::purgeScope(), unit-tested) reads through an index on the real schema.
    // The tabular plan: MySQL 8.3+ may default to a tree or JSON format that cannot explain a DELETE,
    // and MariaDB does not know the FORMAT=TRADITIONAL keyword. A tiny table may still be scanned,
    // so a usable key is enough.
    $statement = "DELETE FROM `{$site->prefix}_tokens` WHERE issued_at < " . (time() - 30 * 86400) . " AND scope = 'rememberme' LIMIT 500";
    try {
        $plan = $site->db()->query('EXPLAIN FORMAT=TRADITIONAL ' . $statement);
    } catch (mysqli_sql_exception $e) {
        $plan = false;
    }
    $plan = ($plan ?: $site->db()->query('EXPLAIN ' . $statement))->fetch_assoc();
    authCheck(str_contains(($plan['key'] ?? '') . ',' . ($plan['possible_keys'] ?? ''), 'idx_scope_issued'), 'The cleanup cannot use the scope and issued_at index: ' . json_encode($plan));
    $parts = $site->db()->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS parts FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$site->prefix}_tokens' AND INDEX_NAME = 'idx_scope_issued'")->fetch_assoc()['parts'] ?? '';
    authCheck('scope,issued_at' === $parts, 'idx_scope_issued does not cover (scope, issued_at): ' . $parts);
    echo "PASS: the cleanup statement can use the scope and issued_at index\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, substr($site->serverLog(), -6000));
} finally {
    $site->stop();
}
exit($status);
