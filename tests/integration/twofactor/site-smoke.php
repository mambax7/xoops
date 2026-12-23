<?php
/**
 * Two-factor site smoke: installed HTTP flows against a seeded site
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
/** Full installed-site HTTP smoke, using only explicitly disposable database settings. */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require dirname(__DIR__) . '/site/InstalledSite.php';

function siteCheck(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function siteSession(InstalledSite $site, array $cookies): array
{
    $data = $site->session($cookies);
    siteCheck(is_array($data), 'HTTP session was not persisted by XOOPS');
    return $data;
}

$site = new InstalledSite('twofactor');
$status = 0;
try {
    $site->start(['xmlrpc_enabled' => true]);
    $db = $site->db();
    $prefix = $site->prefix;
    $cookies = [];
    $page = $site->request('/user.php', $cookies);
    siteCheck(str_contains($page['body'], 'uname'), 'Installed login page did not render: ' . substr(strip_tags($page['body']), 0, 1500));
    siteCheck(str_contains(strtolower($page['headers']), 'x-content-type-options: nosniff'), 'A page was sent without X-Content-Type-Options: nosniff');
    // A sign-in link that carries the current page wraps the form's own address on the form, one layer per visit.
    // The form answers a wrapped target with one redirect to itself carrying the page it wraps, and renders that.
    $guest = [];
    $page = $site->request('/user.php?xoops_redirect=/user.php?xoops_redirect=/user.php?xoops_redirect=/index.php', $guest);
    siteCheck($page['status'] === 302 && $page['location'] === $site->url . '/user.php?xoops_redirect=%2Findex.php', 'A wrapped sign-in target was not unwrapped: ' . $page['headers']);
    $page = $site->request('/user.php?xoops_redirect=%2Findex.php', $guest);
    siteCheck($page['status'] === 200 && preg_match('/name=["\']xoops_redirect["\'][^>]*value=["\']\/index\.php["\']/', $page['body']) === 1, 'The sign-in form did not keep its unwrapped target: ' . $page['headers']);
    $page = $site->request('/user.php?xoops_redirect=%2Fuser.php', $guest);
    siteCheck($page['status'] === 200, 'A sign-in form whose target is the bare form was redirected: ' . $page['headers']);
    // browse.php never serves PHP source, whatever the spelling of the extension, and serves an HTML file sandboxed.
    file_put_contents($site->docroot . '/uploads/smoke-page.html', '<html><body><script>document.title = "ran"</script>smoke page</body></html>');
    file_put_contents($site->docroot . '/uploads/smoke-source.phtml', '<?php echo "smoke source";');
    file_put_contents($site->docroot . '/uploads/smoke-upper.PHP', '<?php echo "smoke source";');
    file_put_contents($site->docroot . '/uploads/smoke-empty.css', '');
    foreach (['smoke-source.phtml', 'smoke-upper.PHP', 'smoke-upper.php', 'index.php'] as $name) {
        $asset = $site->request('/browse.php?www/uploads/' . $name, $cookies);
        siteCheck(str_contains($asset['headers'], ' 404') && !str_contains($asset['body'], '<?php'), "browse.php served PHP source: $name: " . $asset['headers']);
    }
    $asset = $site->request('/browse.php?www/uploads/smoke-page.html', $cookies);
    // The whole header value is "sandbox": an "allow-scripts" after it would let the scripts run.
    siteCheck(str_contains($asset['body'], 'smoke page') && preg_match('/^content-security-policy:\s*sandbox\s*$/mi', $asset['headers']) === 1, 'browse.php served an HTML file without a full sandbox: ' . $asset['headers']);
    // An empty stylesheet is served empty, not as a server error (request() refuses a 5xx).
    $asset = $site->request('/browse.php?www/uploads/smoke-empty.css', $cookies);
    siteCheck(str_contains($asset['headers'], ' 200') && $asset['body'] === '', 'browse.php did not serve an empty stylesheet: ' . $asset['headers']);
    $asset = $site->request('/browse.php?Frameworks/jquery/jquery.js', $cookies);
    siteCheck(str_contains(strtolower($asset['headers']), 'content-type: application/x-javascript') && str_contains(strtolower($asset['headers']), 'x-content-type-options: nosniff'), 'browse.php served a script without its type or without nosniff: ' . $asset['headers']);
    $search = $site->request('/search.php', $cookies);
    siteCheck(preg_match('/name=["\']query["\']/', $search['body']) === 1, 'Search form did not render: ' . substr(strip_tags($search['body']), 0, 1500));
    siteCheck(!str_contains($search['body'], 'XOOPS_TOKEN'), 'The GET search form carries a security token');
    $page = $site->request('/user.php', $cookies, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
    $page = $site->request('/user.php?op=2fa_manage', $cookies);
    siteCheck(str_contains($page['body'], 'Your current password'), 'Management labels did not render');
    siteCheck(str_contains(strtolower($page['headers']), 'cache-control: no-store') && str_contains(strtolower($page['headers']), 'x-frame-options: deny'), 'Missing sensitive-page headers');
    $page = $site->request('/user.php', $cookies, ['op' => '2fa_setup', 'action' => 'begin', 'password' => 'test-password-only']);
    siteCheck(!isset(siteSession($site, $cookies)['xoops2faSetup']), 'Missing CSRF began enrolment');
    $page = $site->request('/user.php', $cookies, $site->token($page) + ['op' => '2fa_setup', 'action' => 'begin', 'password' => 'wrong-password']);
    siteCheck(str_contains($page['body'], 'password was not accepted') && !isset(siteSession($site, $cookies)['xoops2faSetup']), 'Wrong password began enrolment');
    $page = $site->request('/user.php', $cookies, $site->token($page) + ['op' => '2fa_setup', 'action' => 'begin', 'password' => 'test-password-only']);
    siteCheck(preg_match('/<code[^>]*>([A-Z2-7]{32})<\/code>/', $page['body'], $match) === 1, 'Manual enrolment secret did not render');
    $secret = $match[1];
    $pending = siteSession($site, $cookies);
    siteCheck(isset($pending['xoops2faSetup']['blob']) && !str_contains(serialize($pending), $secret), 'Setup session contains plaintext secret');
    $oldSessionId = $cookies['PHPSESSID'];
    define('XOOPS_ROOT_PATH', $site->source);
    require $site->source . '/class/XoopsTotp.php';
    $page = $site->request('/user.php', $cookies, $site->token($page) + ['op' => '2fa_setup', 'action' => 'confirm', 'code' => XoopsTotp::codeAt($secret, XoopsTotp::stepAt(time()))]);
    siteCheck(str_contains($page['body'], 'Save these recovery codes now'), 'Confirmation did not display recovery codes');
    preg_match_all('/<code[^>]*>([A-Z2-7 ]{26,40})<\/code>/', $page['body'], $matches);
    $codes = array_map(static fn ($code) => str_replace(' ', '', $code), $matches[1]);
    siteCheck(count($codes) === 10, 'Expected ten rendered recovery codes');
    $session = siteSession($site, $cookies);
    siteCheck($cookies['PHPSESSID'] !== $oldSessionId && ($session['xoops2faVerified'] ?? false) === true && !isset($session['xoops2faSetup']), 'Confirmation did not rotate and verify the session');
    $page = $site->request('/user.php?op=2fa_manage', $cookies);
    siteCheck(!str_contains($page['body'], $codes[0]) && str_contains($page['body'], 'An authenticator is enrolled'), 'Recovery codes replayed or enrolled session lost');
    echo "PASS: full mainfile/common boot, password login, real CSRF, setup/confirmation and rendered codes\n";
    $site->setModuleActive('profile', true);
    $page = $site->request('/modules/profile/user.php?op=2fa_manage', $cookies);
    siteCheck(str_contains($page['body'], 'An authenticator is enrolled'), 'Profile management route failed');
    $page = $site->request('/user.php?op=2fa_manage', $cookies);
    siteCheck(str_contains($page['body'], 'An authenticator is enrolled'), 'Profile preload hijacked core management');
    echo "PASS: Profile enabled route and core preload exemption\n";
    // With the profile module active, user.php hands every sign-in to the profile form (a relative Location),
    // which answers the wrapped target with one redirect to itself carrying the page it wraps. The chain is
    // followed up to that address only: the profile templates are not installed here, so the form cannot render.
    $guest = [];
    $path = '/user.php?xoops_redirect=/modules/profile/user.php?xoops_redirect=/modules/profile/user.php?xoops_redirect=/index.php';
    $profileForm = '/modules/profile/user.php?xoops_redirect=%2Findex.php';
    $chain = [];
    for ($hops = 0; $hops < 4 && $path !== $profileForm; $hops++) {
        $page = $site->request($path, $guest);
        $chain[] = $page['status'] . ' ' . $path;
        $location = (string) $page['location'];
        if ($page['status'] !== 302 || $location === '') {
            break;
        }
        $path = str_starts_with($location, $site->url) ? substr($location, strlen($site->url)) : '/' . ltrim((string) preg_replace('#^\./#', '', $location), '/');
    }
    siteCheck($path === $profileForm && $hops === 2, 'The profile sign-in form did not unwrap its target in two hops: ' . implode(' -> ', $chain) . ' -> ' . $path);
    // from=profile exempts core user.php from the profile preload; the redirect keeps it, and the core form renders.
    $page = $site->request('/user.php?from=profile&xoops_redirect=%2Fuser.php%3Fxoops_redirect%3D%2Findex.php', $guest);
    siteCheck($page['status'] === 302 && $page['location'] === $site->url . '/user.php?xoops_redirect=%2Findex.php&from=profile', 'The core redirect dropped from=profile: ' . $page['headers']);
    $page = $site->request('/user.php?xoops_redirect=%2Findex.php&from=profile', $guest);
    siteCheck($page['status'] === 200 && preg_match('/name=["\']xoops_redirect["\'][^>]*value=["\']\/index\.php["\']/', $page['body']) === 1, 'The core sign-in form with from=profile did not render its target: ' . $page['headers']);
    echo "PASS: both sign-in forms unwrap a target that wraps the form\n";
    // A separate client must cross the real pending/challenge session boundary.
    $challengeCookies = [];
    $site->request('/user.php', $challengeCookies, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
    $session = siteSession($site, $challengeCookies);
    siteCheck(isset($session['xoops2faPending']) && !isset($session['xoopsUserId']), 'Password step authenticated before second factor');
    $challenge = $site->request('/user.php?op=2fa', $challengeCookies);
    $challenge = $site->request('/user.php?op=2fa', $challengeCookies, $site->token($challenge) + ['xoops_2fa' => '1', 'recovery' => $codes[0]]);
    $page = $site->request('/user.php?op=2fa_manage', $challengeCookies);
    siteCheck(str_contains($page['body'], 'An authenticator is enrolled'), 'Separate real HTTP recovery challenge failed');
    // A visitor with a pending challenge may sign out to abandon it, on the
    // Profile route and with the confirmation posted to core user.php.
    foreach (['/modules/profile/user.php', '/user.php'] as $logoutTarget) {
        $abandon = [];
        $site->request('/user.php', $abandon, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
        siteCheck(isset(siteSession($site, $abandon)['xoops2faPending']), 'Password step did not leave a pending challenge');
        $page = $site->request('/modules/profile/user.php?op=logout', $abandon);
        $site->request($logoutTarget, $abandon, $site->token($page) + ['op' => 'logout']);
        // The emptied session may not be stored at all.
        $session = $site->session($abandon) ?? [];
        siteCheck(!isset($session['xoops2faPending']) && !isset($session['xoopsUserId']), "Sign-out through $logoutTarget did not abandon the pending challenge");
    }
    echo "PASS: sign-out abandons a pending challenge\n";
    $db->query("UPDATE `{$prefix}_config` SET conf_value='1' WHERE conf_name='closesite'");
    $closedCookies = [];
    $site->request('/user.php', $closedCookies, ['xoops_login' => '1', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
    $page = $site->request('/user.php?op=2fa', $closedCookies);
    siteCheck(preg_match('/name=.recovery./', $page['body']) === 1, 'Closed site blocked administrator challenge');
    // A pending challenge can be abandoned on a closed site too, on both routes,
    // through a confirmation that shows nothing of the closed site.
    foreach (['/user.php', '/modules/profile/user.php'] as $logoutRoute) {
        $abandon = [];
        $site->request('/user.php', $abandon, ['xoops_login' => '1', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
        siteCheck(isset(siteSession($site, $abandon)['xoops2faPending']), 'Closed-site password step did not leave a pending challenge');
        $page = $site->request($logoutRoute . '?op=logout', $abandon);
        siteCheck($page['status'] === 200 && str_contains($page['body'], 'Are you sure you want to log out?'), "Closed site did not confirm the sign-out on $logoutRoute: " . substr(strip_tags($page['body']), 0, 300));
        $forms = InstalledSite::parse($page['body'])->getElementsByTagName('form');
        siteCheck($forms->length === 1 && $forms->item(0)->getAttribute('action') === $site->url . '/user.php' && strtolower($forms->item(0)->getAttribute('method')) === 'post', "Closed-site sign-out confirmation on $logoutRoute is not one form posting to user.php");
        siteCheck(!str_contains($page['body'], '/modules/') && preg_match('/^Cache-Control:.*no-store/mi', $page['headers']) === 1, "Closed-site sign-out confirmation on $logoutRoute shows more than the confirmation, or may be cached");
        $token = $site->token($page);
        siteCheck(isset(siteSession($site, $abandon)['xoops2faPending']), "A GET on $logoutRoute abandoned the pending challenge");
        $site->request($logoutRoute, $abandon, ['op' => 'logout']);
        siteCheck(isset(siteSession($site, $abandon)['xoops2faPending']), "A POST with no token on $logoutRoute abandoned the pending challenge");
        $site->request($logoutRoute . '?' . http_build_query($token), $abandon, ['op' => 'logout']);
        siteCheck(isset(siteSession($site, $abandon)['xoops2faPending']), "A token in the query string on $logoutRoute abandoned the pending challenge");
        $page = $site->request('/user.php', $abandon, $token + ['op' => 'logout']);
        // redirect_header() answers with a redirect page, or with redirect_message_ajax on, a Location to the home page.
        $sentHome = $page['status'] === 302 && $page['location'] === $site->url . '/';
        if (!$sentHome && $page['status'] === 200 && str_contains($page['body'], 'You are now logged out')) {
            foreach (InstalledSite::parse($page['body'])->getElementsByTagName('meta') as $meta) {
                if (strtolower($meta->getAttribute('http-equiv')) === 'refresh' && preg_match('/;\s*url=(.+)$/i', $meta->getAttribute('content'), $refresh) === 1) {
                    $sentHome = trim($refresh[1]) === $site->url . '/';
                }
            }
        }
        siteCheck($sentHome, "Confirmed sign-out from $logoutRoute did not send the visitor home: " . $page['status'] . ' ' . $page['location']);
        $session = $site->session($abandon) ?? [];
        siteCheck(!isset($session['xoops2faPending']) && !isset($session['xoopsUserId']), "Confirmed sign-out from $logoutRoute did not abandon the pending challenge on a closed site");
        $page = $site->request('/user.php?op=2fa', $abandon);
        siteCheck(preg_match('/name=.recovery./', $page['body']) !== 1, "The challenge is still served after sign-out from $logoutRoute");
    }
    $visitor = [];
    $page = $site->request('/user.php?op=logout', $visitor);
    siteCheck(str_contains($page['body'], 'name="xoops_login"') && !str_contains($page['body'], 'XOOPS_TOKEN'), 'A visitor with no session was not shown the plain closed-site page');
    $db->query("UPDATE `{$prefix}_config` SET conf_value='0' WHERE conf_name='closesite'");
    echo "PASS: separate HTTP challenge, real session transport, closed-site challenge and sign-out\n";
    $page = $site->request('/modules/system/admin.php?fct=users&op=users_2fa_reset&uid=1', $cookies);
    siteCheck(str_contains($page['body'], 'administrator password'), 'Users-admin reset did not render');
    // A new password holding a NUL byte is refused with a message and no account: password_hash() throws on one, and request() refuses a 5xx.
    $refused = $site->request('/modules/system/admin.php?fct=users', $cookies, $site->token($page) + ['op' => 'users_save', 'uname' => 'smokenul', 'email' => 'smokenul@example.com', 'password' => "smoke\0password", 'pass2' => "smoke\0password"]);
    siteCheck(str_contains($refused['body'], 'character that cannot be used') && $db->query("SELECT uid FROM `{$prefix}_users` WHERE uname='smokenul'")->num_rows === 0, 'A password holding a NUL byte was not refused: ' . substr(strip_tags($refused['body']), 0, 800));
    $page = $site->request('/modules/system/admin.php?fct=users&op=users_2fa_reset&uid=1', $cookies);
    $page = $site->request('/modules/system/admin.php?fct=users', $cookies, $site->token($page) + ['op' => 'users_2fa_reset', 'uid' => 1, 'action' => 'reset', 'password' => 'test-password-only']);
    siteCheck(str_contains($page['body'], 'authentication was reset'), 'Password-confirmed administrator reset failed');
    $factor = $db->query("SELECT state FROM `{$prefix}_user_2fa` WHERE uid=1")->fetch_assoc();
    siteCheck($factor['state'] === 'disabled', 'Admin reset did not persist');
    $page = $site->request('/user.php?op=2fa_manage', $challengeCookies);
    siteCheck(str_contains($page['body'], 'Set up an authenticator'), 'Reset unexpectedly logged out an existing session');
    $sessions = $db->query("SELECT COUNT(*) AS n FROM `{$prefix}_session`")->fetch_assoc();
    siteCheck((int) $sessions['n'] > 0, 'Real XOOPS database sessions were not persisted');
    echo "PASS: real users-admin permissions/password/CSRF/reset and MySQL session persistence\n";

    $db->query("INSERT INTO `{$prefix}_users` (uid, uname, email, level) VALUES
        (101, '1932', 'rename-first@example.invalid', 1),
        (102, '01932', 'rename-second@example.invalid', 1),
        (103, 'CaseName', 'rename-third@example.invalid', 1)");
    $adminUsers = '/modules/system/admin.php?fct=users';
    $userEditDefaults = [
        'timezone_offset' => '0',
        'notify_method' => '1',
        'notify_mode' => '0',
        'uorder' => '0',
    ];
    foreach ([
        [101, '01932', 'rename-first@example.invalid', '1932'],
        [103, 'casename', 'rename-third@example.invalid', 'casename'],
    ] as [$targetUid, $newName, $email, $expectedName]) {
        $form = $site->request($adminUsers . '&op=users_edit&uid=' . $targetUid, $cookies);
        $saved = $site->request($adminUsers, $cookies, $site->token($form) + [
            'op' => 'users_save', 'uid' => $targetUid, 'uname' => $newName, 'email' => $email,
        ] + $userEditDefaults);
        $storedName = $db->execute_query("SELECT uname FROM `{$prefix}_users` WHERE uid=?", [$targetUid])->fetch_row()[0];
        siteCheck($storedName === $expectedName, 'Users admin saved the wrong name for account ' . $targetUid);
        if ($newName !== $expectedName) {
            siteCheck(str_contains($saved['body'], 'User name ' . $newName . ' already exists'), 'Users admin omitted the duplicate-name error');
        }
    }
    echo "PASS: admin username edits respect duplicate text names and permit case-only changes\n";

    $form = $site->request($adminUsers . '&op=users_edit&uid=103', $cookies);
    $passwordBefore = $db->query("SELECT pass FROM `{$prefix}_users` WHERE uid=103")->fetch_row()[0];
    $response = $site->request($adminUsers, $cookies, $site->token($form) + [
        'op' => 'users_save', 'uid' => 103, 'uname' => 'casename', 'email' => 'rename-third@example.invalid',
        'password' => '73100621', 'pass2' => '073100621',
    ] + $userEditDefaults);
    siteCheck(str_contains($response['body'], 'the new passwords do not match'), 'Users admin omitted the password mismatch error');
    siteCheck(
        $db->query("SELECT pass FROM `{$prefix}_users` WHERE uid=103")->fetch_row()[0] === $passwordBefore,
        'Users admin accepted different password and confirmation strings'
    );
    echo "PASS: admin password confirmation compares the full text\n";

    $db->query("INSERT INTO `{$prefix}_config` (conf_modid, conf_catid, conf_name, conf_title, conf_value, conf_formtype, conf_valuetype)
        VALUES (0, 1, 'smoke_text_value', 'Text value', '0012', 'textbox', 'text')");
    $configId = $db->insert_id;
    $preferences = '/modules/system/admin.php?fct=preferences';
    $form = $site->request($preferences . '&op=show&confcat_id=1', $cookies);
    $site->request($preferences, $cookies, $site->token($form) + [
        'op' => 'save', 'conf_ids' => [$configId], 'smoke_text_value' => '12',
    ]);
    $savedValue = $db->execute_query("SELECT conf_value FROM `{$prefix}_config` WHERE conf_id=?", [$configId])->fetch_row()[0];
    siteCheck($savedValue === '12', 'System Preferences discarded a leading-zero change to a text value');
    echo "PASS: preferences save distinct text values\n";

    $availableModule = $site->docroot . '/modules/releasefixture';
    mkdir($availableModule);
    file_put_contents($availableModule . '/xoops_version.php', "<?php\n" . '$modversion = ' . var_export([
        'name' => 'Release fixture', 'dirname' => 'releasefixture', 'version' => '1.0.0',
        'module_github_repository' => 'fixture/..',
    ], true) . ';');
    $modulesAdmin = '/modules/system/admin.php?fct=modulesadmin';
    foreach ([$modulesAdmin, $modulesAdmin . '&op=installlist'] as $list) {
        $page = $site->request($list, $cookies);
        $token = (new DOMXPath(InstalledSite::parse($page['body'])))
            ->query('//input[@name="XOOPS_MODULE_RELEASES_REQUEST"]')->item(0);
        siteCheck($token instanceof DOMElement, 'The module list did not render a release check token');
        $refresh = $site->request($list, $cookies, [
            'refresh_module_releases' => '1', 'XOOPS_MODULE_RELEASES_REQUEST' => $token->getAttribute('value'),
        ]);
        siteCheck($refresh['status'] === 303 && $refresh['location'] === $site->url . $list, 'The release check did not redirect back to its module list with HTTP 303');
        $page = $site->request($list, $cookies);
        siteCheck($page['status'] === 200 && str_contains($page['body'], 'Latest on GitHub'), 'The module list did not render after the redirect');

        $refused = $site->request($list, $cookies, ['refresh_module_releases' => '1']);
        $noticePrefix = $site->url . $list . '&release_error=';
        siteCheck($refused['status'] === 303 && str_starts_with($refused['location'], $noticePrefix), 'The refused release check did not redirect back to its module list');
        $page = $site->request($list, $cookies);
        siteCheck(!str_contains($page['body'], 'Try checking GitHub releases again.'), 'An unrelated request displayed the token error');
        $noticePath = substr($refused['location'], strlen($site->url));
        $page = $site->request($noticePath, $cookies);
        siteCheck(str_contains($page['body'], 'Try checking GitHub releases again.'), 'The refused release check lost its error after the redirect');
        $page = $site->request($noticePath, $cookies);
        siteCheck(!str_contains($page['body'], 'Try checking GitHub releases again.'), 'Reloading the list repeated the token error');
        $releaseCursor = '7-' . str_repeat('a', 64);
        $page = $site->request($list . '&release_cursor=' . $releaseCursor, $cookies);
        siteCheck(str_contains($page['body'], 'name="module_release_cursor" value="' . $releaseCursor . '"'), 'The rendered form lost the continuation cursor');
    }
    echo "PASS: module release checks redirect to reloadable lists\n";

    // Uninstalling a module deletes its rows from the tables of the XMF permission pages, leaves the rows of
    // other modules, and never drops a table that all modules share. The tables may not exist yet.
    $sharedTables = ['xmf_permission_assignments', 'xmf_permission_scopes', 'xmf_versions'];
    $fixture = $site->docroot . '/modules/uninstallfixture';
    mkdir($fixture);
    file_put_contents($fixture . '/xoops_version.php', "<?php\n" . '$modversion = ' . var_export([
        'name' => 'Uninstall fixture', 'dirname' => 'uninstallfixture', 'version' => '1.0.0',
        'tables' => [...$sharedTables, 'XMF_Versions', 'uninstallfixture_items'],
    ], true) . ';');
    try {
        foreach ([false, true] as $withTables) {
            $db->query("INSERT INTO `{$prefix}_modules` (name, dirname, isactive) VALUES ('Uninstall fixture', 'uninstallfixture', 1)");
            $moduleId = (int) $db->insert_id;
            $db->query("CREATE TABLE `{$prefix}_uninstallfixture_items` (id INT NOT NULL)");
            if ($withTables) {
                foreach ($sharedTables as $table) {
                    $db->query("CREATE TABLE `{$prefix}_{$table}` (module_id INT NOT NULL)");
                    $db->query("INSERT INTO `{$prefix}_{$table}` VALUES ($moduleId), ($moduleId), (1)");
                }
            }
            $form = $site->request($modulesAdmin . '&op=uninstall&module=uninstallfixture', $cookies);
            $page = $site->request('/modules/system/admin.php', $cookies, $site->token($form) + [
                'fct' => 'modulesadmin', 'op' => 'uninstall_ok', 'module' => 'uninstallfixture',
            ]);
            $label = $withTables ? 'with' : 'without';
            siteCheck($db->query("SELECT mid FROM `{$prefix}_modules` WHERE mid=$moduleId")->num_rows === 0, "The module was not uninstalled $label the XMF tables: " . substr(strip_tags($page['body']), 0, 800));
            siteCheck(str_contains($page['body'], 'Group permissions deleted'), "The uninstall log $label the XMF tables does not report the deleted permissions");
            siteCheck($db->query("SHOW TABLES LIKE '{$prefix}\\_uninstallfixture\\_items'")->num_rows === 0, 'The module kept its own table');
        }
        $modulesIn = static fn (string $table): array => array_column($db->query("SELECT DISTINCT module_id FROM `{$prefix}_{$table}` ORDER BY module_id")->fetch_all(), 0);
        foreach (['xmf_permission_assignments', 'xmf_permission_scopes'] as $table) {
            siteCheck(array_map('intval', $modulesIn($table)) === [1], "Uninstalling left the wrong rows in $table");
        }
        siteCheck(count($modulesIn('xmf_versions')) === 2, 'Uninstalling a module changed the version table that all modules share');
    } finally {
        foreach ([...$sharedTables, 'uninstallfixture_items'] as $table) {
            $db->query("DROP TABLE IF EXISTS `{$prefix}_{$table}`");
        }
    }
    echo "PASS: uninstalling a module deletes its user permissions and keeps shared tables\n";

    $realName = "O'Neil Smoke";
    $db->execute_query("UPDATE `{$prefix}_users` SET name=? WHERE uid=103", [$realName]);
    $results = $site->request($adminUsers . '&op=list&user_name_match=2&user_name=' . rawurlencode($realName), $cookies);
    siteCheck(
        str_contains($results['body'], 'casename') && !str_contains($results['body'], '01932'),
        'Users admin did not find the exact name containing an apostrophe'
    );
    echo "PASS: Users admin finds text containing an apostrophe\n";
    // This site cannot create xoops_data/configs/textsanitizer/config.php: a page with the DHTML editor still renders, on the shipped defaults.
    // Profile goes off again first: active, it takes /edituser.php over, and its tables are not installed here.
    $site->setModuleActive('profile', false);
    $page = $site->request('/edituser.php', $cookies);
    // xoopsCodeYoutube is the button of an extension the shipped defaults enable: an empty configuration would not show it.
    siteCheck(!is_dir($site->temp . '/data/configs/textsanitizer') && str_contains($page['body'], 'xoopsCodeUrl') && str_contains($page['body'], 'xoopsCodeYoutube'), 'Edit Profile did not render its editor toolbar with the default extensions: ' . substr(strip_tags($page['body']), 0, 400));
    echo "PASS: DHTML editor without a writable textsanitizer config\n";
    // XML-RPC, enabled in this site's xoopsconfig.php: the body is parsed and the call reaches its API class.
    $rpcCall = static fn (string $method): string => '<?xml version="1.0"?><methodCall><methodName>' . $method . '</methodName><params>' . str_repeat('<param><value><string>wrong</string></value></param>', 4) . '</params></methodCall>';
    $rpcFault = static fn (array $page): string => preg_match('~<name>faultCode</name><value>(\d+)</value>~', $page['body'], $match) === 1 ? $match[1] : 'none: ' . substr($page['body'], 0, 300);
    $rpcCookies = [];
    $page = $site->request('/xmlrpc.php', $rpcCookies, $rpcCall('blogger.getUsersBlogs'));
    siteCheck($rpcFault($page) === '110', 'XML-RPC did not parse the request (expected fault 110, no news module): ' . $rpcFault($page));
    $db->query("INSERT INTO `{$prefix}_modules` (name, dirname, isactive) VALUES ('News', 'news', 1)");
    foreach (['blogger.getUsersBlogs', 'metaWeblog.getRecentPosts', 'xoops.getCategories'] as $method) {
        $page = $site->request('/xmlrpc.php', $rpcCookies, $rpcCall($method));
        siteCheck($rpcFault($page) === '104', "XML-RPC $method did not reach its credential check (expected fault 104): " . $rpcFault($page));
    }
    foreach (['xoops._checkAdmin', 'blogger.__construct', 'xoops.noSuchMethod', 'getPost'] as $method) {
        $page = $site->request('/xmlrpc.php', $rpcCookies, $rpcCall($method));
        siteCheck($rpcFault($page) === '107', "XML-RPC $method was not refused (expected fault 107): " . $rpcFault($page));
    }
    echo "PASS: XML-RPC request parsing, dispatch to each API class, refusal of non-API methods\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, substr($site->serverLog(), -6000));
} finally {
    $site->stop();
}
exit($status);
