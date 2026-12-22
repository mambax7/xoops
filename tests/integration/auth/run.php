<?php
/**
 * Sign-in and sign-out over HTTP against an installed, seeded site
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
/** Account sign-in, "remember me" restore and sign-out flows, using only explicitly disposable database settings. */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require __DIR__ . '/helpers.php';

$site = new InstalledSite('auth');
$status = 0;
try {
    // Errors are recorded, so each step can require a quiet log. The two
    // configuration directories a shipped install has are created first: the
    // fixture omits them, and the code that writes into them would warn.
    $site->start([], true);
    mkdir($site->temp . '/data/configs/textsanitizer', 0700);
    mkdir($site->temp . '/data/configs/captcha', 0700);
    $cookieName = (string) ($site->db()->query("SELECT conf_value FROM `{$site->prefix}_config` WHERE conf_modid=0 AND conf_name='usercookie'")->fetch_assoc()['conf_value'] ?? '');
    authCheck($cookieName !== '', 'The seeded site has no remember-me cookie name');

    $visitor = [];
    $page = $site->request('/user.php', $visitor);
    authCheck(preg_match('/name=["\']rememberme["\']/', $page['body']) === 1, 'The login form has no "remember me" choice: ' . substr(strip_tags($page['body']), 0, 500));

    $plain = [];
    $response = authSignIn($site, $plain, false);
    authCheck(authUid($site, $plain) === 1, 'Sign-in without "remember me" did not sign in: ' . $response['headers']);
    // On any path, not only the '/' the jar models.
    authCheck(!isset($plain[$cookieName]) && authIssued($response, $cookieName) === [], 'Sign-in without "remember me" stored a remember-me cookie: ' . $response['headers']);

    $remembered = [];
    $response = authSignIn($site, $remembered, true);
    $issued = authIssued($response, $cookieName);
    authCheck(authUid($site, $remembered) === 1 && isset($remembered[$cookieName]), 'Sign-in with "remember me" did not sign in with a cookie: ' . $response['headers']);
    authCheck(count($issued) === 1 && stripos($issued[0]['line'], 'httponly') !== false && $issued[0]['path'] === '/', 'The remember-me cookie is not one site-wide HttpOnly cookie: ' . implode(' | ', array_column($issued, 'line')));
    authCheck(($issued[0]['expires'] ?? 0) > time(), 'The remember-me cookie ends with the browser session: ' . $issued[0]['line']);
    authQuiet($site, 'Sign-in');
    echo "PASS: sign-in with and without \"remember me\"\n";

    // A second client holding only the remember-me cookie: no session yet.
    $restored = [$cookieName => $remembered[$cookieName]];
    $response = $site->request('/user.php', $restored);
    authCheck(authUid($site, $restored) === 1 && isset($restored['PHPSESSID']) && $restored['PHPSESSID'] !== $remembered['PHPSESSID'], 'The remember-me cookie did not restore a session of its own: ' . $response['headers']);
    // Not renewed: the cookie expires 30 days after the password sign-in.
    authCheck(authCookies($response, $cookieName) === [] && $restored[$cookieName] === $remembered[$cookieName], 'The restore renewed or removed the remember-me cookie: ' . $response['headers']);
    $sessionId = $restored['PHPSESSID'];
    $response = $site->request('/user.php', $restored);
    authCheck(authUid($site, $restored) === 1 && $restored['PHPSESSID'] === $sessionId, 'The restored session did not hold on the next request: ' . $response['headers']);
    authQuiet($site, 'The restore');
    echo "PASS: restore from the remember-me cookie in a separate client\n";

    // A token whose header names its algorithm with no string: before XMF
    // 1.3.4 RC5 the JWT library threw a TypeError on it, and the request
    // ended in the error page instead of reading the token as invalid.
    $segment = static fn (array $data): string => rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    $malformed = $segment(['typ' => 'JWT', 'alg' => ['HS256']]) . '.' . $segment(['uid' => 1, 'exp' => time() + 3600]) . '.' . $segment(['sig']);
    $forged = [$cookieName => $malformed];
    $site->request('/user.php', $forged);
    authCheck(authUid($site, $forged) === null, 'A malformed remember-me cookie signed a client in');
    $upload = [];
    $response = $site->request('/ajaxfineupload.php', $upload, ['Authorization' => $malformed]);
    authCheck($response['status'] === 403 && str_contains($response['body'], 'Invalid request token'), 'ajaxfineupload.php did not refuse a malformed token: ' . $response['headers'] . "\n" . substr($response['body'], 0, 500));
    authQuiet($site, 'Malformed tokens');
    echo "PASS: a malformed remember-me cookie and upload token are refused\n";

    authConfirmedSignOut($site, $restored, '/user.php?op=logout', $cookieName, 'Core sign-out');
    $site->request('/user.php', $restored);
    authCheck(authUid($site, $restored) === null, 'The signed-out client was signed in again');
    authQuiet($site, 'Core sign-out');
    echo "PASS: core sign-out with Profile off ends the session only on a confirmed POST\n";

    // A visitor has no session to end: no form, and no token stored for it.
    authVisitorSignOut($site, '/user.php?op=logout', 'Core sign-out link for a visitor');
    authQuiet($site, 'Core sign-out link for a visitor');
    echo "PASS: a visitor following the core sign-out link goes home\n";

    // The sign-out above cancelled that cookie on the server, also for the
    // first client, which holds the same value (devices.php covers it). The
    // steps below need a remembered sign-in that is still live.
    $remembered = [];
    authSignIn($site, $remembered, true);
    authCheck(isset($remembered[$cookieName]), 'A second remembered sign-in issued no cookie');

    // Nothing of an anonymous session survives a restore into it.
    $stale = [];
    $site->request('/user.php', $stale);
    $anonymousId = $stale['PHPSESSID'] ?? '';
    $data = $site->session($stale);
    authCheck(is_array($data) && authUid($site, $stale) === null, 'The visit did not open an anonymous session');
    $data['authStaleMarker'] = 'anonymous';
    $site->db()->execute_query("UPDATE `{$site->prefix}_session` SET sess_data=? WHERE sess_id=?", [serialize($data), $anonymousId]);
    $stale[$cookieName] = $remembered[$cookieName];
    $response = $site->request('/user.php', $stale);
    $data = $site->session($stale);
    authCheck(authUid($site, $stale) === 1 && $stale['PHPSESSID'] !== $anonymousId, 'The restore did not move the anonymous session to a new ID: ' . $response['headers']);
    authCheck(!array_key_exists('authStaleMarker', $data) && authUid($site, ['PHPSESSID' => $anonymousId]) === null, 'The restore kept data of the anonymous session: ' . implode(', ', array_keys($data)));
    authQuiet($site, 'The restore into an anonymous session');
    echo "PASS: a restore starts from an empty session\n";

    $tampered = [$cookieName => $remembered[$cookieName] . 'x'];
    $response = $site->request('/user.php', $tampered);
    authCheck(authUid($site, $tampered) === null && !isset($tampered[$cookieName]), 'A tampered remember-me cookie was not refused and removed: ' . $response['headers']);
    authQuiet($site, 'The tampered cookie');
    echo "PASS: a tampered remember-me cookie is removed\n";

    // A key that cannot be read refuses nobody: the cookie waits for it.
    $keyFiles = glob($site->temp . '/data/data/*-key-rememberme.php');
    authCheck(count($keyFiles) === 1, 'Expected one remember-me key file: ' . implode(', ', $keyFiles));
    $keyFile = $keyFiles[0];
    $keyBytes = (string) file_get_contents($keyFile);
    unlink($keyFile);
    mkdir($keyFile);
    authAfterKeyFileChange();
    $waiting = [$cookieName => $remembered[$cookieName]];
    $response = $site->request('/user.php', $waiting);
    authCheck(authUid($site, $waiting) === null && ($waiting[$cookieName] ?? '') === $remembered[$cookieName], 'An unreadable key removed the remember-me cookie: ' . $response['headers']);
    $problems = $site->newProblems();
    authCheck(count($problems) === 1 && str_contains($problems[0], 'Remember-me signing key: no signing bytes'), 'An unreadable key was not reported once: ' . implode(' | ', $problems));
    rmdir($keyFile);
    file_put_contents($keyFile, $keyBytes);
    authAfterKeyFileChange();
    $response = $site->request('/user.php', $waiting);
    authCheck(authUid($site, $waiting) === 1, 'The kept cookie did not restore once the key was readable: ' . $response['headers']);
    authQuiet($site, 'The restore after the key returned');
    echo "PASS: an unreadable key keeps the remember-me cookie\n";

    // A damaged key is replaced once; cookies signed with it are refused.
    file_put_contents($keyFile, '');
    // Older than opcache.file_update_protection, so a server with OPcache caches
    // the damaged copy, and the repair must not read that copy back.
    touch($keyFile, time() - 60);
    authAfterKeyFileChange();
    $damaged = [$cookieName => $remembered[$cookieName]];
    $response = $site->request('/user.php', $damaged);
    authCheck(authUid($site, $damaged) === null && !isset($damaged[$cookieName]), 'A cookie signed with the replaced key was not refused and removed: ' . $response['headers']);
    $problems = $site->newProblems();
    authCheck(count($problems) === 1 && str_contains($problems[0], 'NOTICE') && str_contains($problems[0], 'has been replaced'), 'The replaced key was not reported once: ' . implode(' | ', $problems));
    authCheck(preg_match('/^[0-9a-f]{64,}$/D', (string) include $keyFile) === 1, 'The damaged key file was not replaced with a valid key');
    $fresh = [];
    authSignIn($site, $fresh, true);
    $again = [$cookieName => $fresh[$cookieName] ?? ''];
    $response = $site->request('/user.php', $again);
    authCheck(authUid($site, $again) === 1, 'A cookie signed with the replacement key did not restore: ' . $response['headers']);
    authQuiet($site, 'The replacement key');
    echo "PASS: a damaged key is replaced once\n";

    $site->setModuleActive('profile', true);
    $profile = [];
    $response = authSignIn($site, $profile, true, '/modules/profile/user.php');
    authCheck(authUid($site, $profile) === 1 && isset($profile[$cookieName]), 'Sign-in through Profile with "remember me" failed: ' . $response['headers']);
    authConfirmedSignOut($site, $profile, '/modules/profile/user.php?op=logout', $cookieName, 'Profile sign-out');
    authQuiet($site, 'Profile sign-out');
    echo "PASS: Profile sign-in, and sign-out that ends the session only on a confirmed POST\n";

    $core = [];
    authSignIn($site, $core, true);
    // Profile redirects the core link to its own route, which asks for confirmation.
    authConfirmedSignOut($site, $core, '/user.php?op=logout', $cookieName, 'Core sign-out link with Profile on');
    // A theme's own form may post the confirmation to core user.php. Profile
    // must not redirect that POST: the redirect would drop its body and token.
    $themed = [];
    authSignIn($site, $themed, true);
    authConfirmedSignOut($site, $themed, '/user.php?op=logout', $cookieName, 'Confirmation posted to core user.php with Profile on', '/user.php');
    authQuiet($site, 'Core sign-out with Profile on');
    echo "PASS: core sign-out link, and a confirmation posted to core user.php, with Profile on\n";

    authVisitorSignOut($site, '/user.php?op=logout', 'Core sign-out link for a visitor with Profile on');
    authVisitorSignOut($site, '/modules/profile/user.php?op=logout', 'Profile sign-out link for a visitor');
    authQuiet($site, 'Sign-out links for a visitor with Profile on');
    echo "PASS: a visitor following either sign-out link with Profile on goes home\n";

    // Remember-me disabled: the cookie name is empty, and setcookie() refuses an empty name.
    $site->db()->execute_query("UPDATE `{$site->prefix}_config` SET conf_value='' WHERE conf_modid=0 AND conf_name='usercookie'");
    $site->setModuleActive('profile', false);
    $off = [];
    $response = authSignIn($site, $off, true);
    authCheck(authUid($site, $off) === 1 && authCookies($response, $cookieName) === [], 'With remember-me disabled, sign-in failed or wrote a remember-me cookie: ' . $response['headers']);
    $sessionId = $off['PHPSESSID'];
    // A cookie that restores with remember-me on (signed with the replacement key).
    $leftover = [$cookieName => $fresh[$cookieName]];
    $response = $site->request('/user.php', $leftover);
    authCheck(authUid($site, $leftover) === null && authCookies($response, $cookieName) === [] && ($leftover[$cookieName] ?? null) === $fresh[$cookieName], 'With remember-me disabled, an old cookie signed in or was touched: ' . $response['headers']);
    authCheck(authSignOut($site, $off, '/user.php?op=logout'), 'With remember-me disabled, sign-out did not ask for confirmation');
    authCheck(authUid($site, $off) === null && authUid($site, ['PHPSESSID' => $sessionId]) === null, 'With remember-me disabled, sign-out did not end the session');
    authQuiet($site, 'Remember-me disabled');
    echo "PASS: sign-in, an old cookie and sign-out with remember-me disabled\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, substr($site->serverLog(), -6000));
} finally {
    $site->stop();
}
exit($status);
