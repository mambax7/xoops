<?php
/**
 * Banner client sign-in, sign-out and statistics mail over HTTP against an installed, seeded site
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
/** banners.php client area flows, using only explicitly disposable database settings. */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require dirname(__DIR__) . '/site/InstalledSite.php';

const BANNER_LOGIN    = 'smokeclnt';
const BANNER_PASSWORD = 'client-password-only';
const BANNER_URL      = 'https://example.invalid/landing';

/**
 * @throws RuntimeException when the condition is false
 */
function bannerCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * The banner client a jar's session is signed in as, or null.
 */
function bannerClient(InstalledSite $site, array $jar): ?int
{
    $session = $site->session($jar);

    return isset($session['banner_client_id']) ? (int) $session['banner_client_id'] : null;
}

/**
 * The site account a jar's session is signed in as, or null for a visitor.
 */
function bannerSiteUid(InstalledSite $site, array $jar): ?int
{
    $session = $site->session($jar);

    return isset($session['xoopsUserId']) ? (int) $session['xoopsUserId'] : null;
}

/**
 * The message redirect_header() stored for the jar's next page, or ''.
 */
function bannerMessage(InstalledSite $site, array $jar): string
{
    return (string) ($site->session($jar)['redirect_message'] ?? '');
}

/**
 * The POST form on a page that posts the given op and carries a security token:
 * its action and the fields a browser submits.
 *
 * @return array{action:string, fields:array<string,string>}|null
 */
function bannerForm(array $page, string $op): ?array
{
    foreach (InstalledSite::parse($page['body'])->getElementsByTagName('form') as $form) {
        if (strtolower($form->getAttribute('method')) !== 'post') {
            continue;
        }
        $fields = [];
        foreach ($form->getElementsByTagName('input') as $input) {
            $name = $input->getAttribute('name');
            if ($name !== '' && in_array(strtolower($input->getAttribute('type')), ['hidden', 'submit', 'text', 'password', ''], true)) {
                $fields[$name] = $input->getAttribute('value');
            }
        }
        if (($fields['op'] ?? null) === $op && ($fields['XOOPS_TOKEN_REQUEST'] ?? '') !== '') {
            return ['action' => $form->getAttribute('action'), 'fields' => $fields];
        }
    }

    return null;
}

/**
 * The form action as a path on the site. Every banners.php form must post back
 * to banners.php itself, by a relative name or a URL on this site.
 *
 * @throws RuntimeException for any other target
 */
function bannerAction(InstalledSite $site, array $form): string
{
    $action = html_entity_decode($form['action'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (str_starts_with($action, $site->url . '/')) {
        $action = substr($action, strlen($site->url));
    }
    bannerCheck(preg_match('~^/?banners\.php(?:\?[^#]*)?$~', $action) === 1, 'A banner form does not post to banners.php: ' . $form['action']);

    return '/' . ltrim($action, '/');
}

/**
 * The named security-token fields on a page (BANNER_LOGIN_REQUEST, BANNER_EDIT_REQUEST, ...).
 *
 * @return array<string,string>
 */
function bannerTokens(array $page, string $name): array
{
    $tokens = [];
    foreach (InstalledSite::parse($page['body'])->getElementsByTagName('input') as $input) {
        if ($input->getAttribute('name') === $name . '_REQUEST') {
            $tokens[$name . '_REQUEST'] = $input->getAttribute('value');
        }
    }
    bannerCheck($tokens !== [], "The page renders no $name token: " . substr(strip_tags($page['body']), 0, 500));

    return $tokens;
}

/**
 * Signs a jar in to the banner client area through its login form.
 *
 * @return array the statistics page
 */
function bannerSignIn(InstalledSite $site, array &$jar): array
{
    $page = $site->request('/banners.php', $jar);
    $post = ['op' => 'Ok', 'login' => BANNER_LOGIN, 'pass' => BANNER_PASSWORD] + bannerTokens($page, 'BANNER_LOGIN');

    return $site->request('/banners.php', $jar, $post);
}

/**
 * Fails when the server logged a PHP error, warning, notice or deprecation since the last call.
 *
 * @throws RuntimeException naming the logged lines
 */
function bannerQuiet(InstalledSite $site, string $step): void
{
    $problems = $site->newProblems();
    bannerCheck($problems === [], $step . ' logged PHP problems: ' . implode(' | ', $problems));
}

$site = new InstalledSite('banners');
$status = 0;
try {
    // Errors are recorded, so each step can require a quiet log. The
    // configuration directories a shipped install has are created first.
    $site->start([], true);
    mkdir($site->temp . '/data/configs/textsanitizer', 0700);
    mkdir($site->temp . '/data/configs/captcha', 0700);
    // A client without an email address: a confirmed statistics request then
    // ends in a message that proves it got through, and no mail is sent.
    $db = $site->db();
    $db->execute_query("INSERT INTO `{$site->prefix}_bannerclient` (name, contact, email, login, passwd, extrainfo) VALUES ('Smoke client', 'Smoke', '', ?, ?, '')", [BANNER_LOGIN, password_hash(BANNER_PASSWORD, PASSWORD_DEFAULT)]);
    $cid = (int) $db->insert_id;
    $db->execute_query("INSERT INTO `{$site->prefix}_banner` (cid, imptotal, impmade, clicks, imageurl, clickurl, date, htmlbanner, htmlcode) VALUES (?, 100, 0, 0, 'https://example.invalid/b.png', ?, ?, 0, '')", [$cid, BANNER_URL, time()]);
    $bid = (int) $db->insert_id;
    bannerCheck($cid > 0 && $bid > 0, 'The banner fixture was not stored');

    $jar = [];
    $site->request('/user.php', $jar, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
    bannerCheck(bannerSiteUid($site, $jar) === 1, 'The site account did not sign in');
    $stats = bannerSignIn($site, $jar);
    bannerCheck(bannerClient($site, $jar) === $cid && bannerSiteUid($site, $jar) === 1, 'The banner client did not sign in alongside the site account: ' . $stats['headers']);
    $signOut = bannerForm($stats, 'logout');
    bannerCheck($signOut !== null, 'The statistics page has no sign-out button: ' . substr(strip_tags($stats['body']), 0, 500));
    $change = bannerTokens($stats, 'BANNER_EDIT');
    bannerQuiet($site, 'Banner sign-in');
    echo "PASS: banner client sign-in shows a sign-out button\n";

    $page = $site->request('/banners.php?op=logout', $jar);
    $confirm = bannerForm($page, 'logout');
    bannerCheck($confirm !== null && $page['location'] === null, 'Opening the sign-out link did not ask for confirmation: ' . substr(strip_tags($page['body']), 0, 500));
    bannerCheck(bannerClient($site, $jar) === $cid, 'Opening the sign-out link signed the client out');
    $token = $confirm['fields']['XOOPS_TOKEN_REQUEST'];
    $site->request('/banners.php?op=logout&XOOPS_TOKEN_REQUEST=' . rawurlencode($token), $jar);
    bannerCheck(bannerClient($site, $jar) === $cid, 'A token in the link signed the client out');
    $site->request('/banners.php?op=logout&XOOPS_TOKEN_REQUEST=' . rawurlencode($token), $jar, ['op' => 'logout']);
    bannerCheck(bannerClient($site, $jar) === $cid, 'A POST whose token was only in the address signed the client out');
    $site->request('/banners.php', $jar, ['op' => 'logout']);
    bannerCheck(bannerClient($site, $jar) === $cid, 'A POST without a token signed the client out');
    $site->request('/banners.php', $jar, ['op' => 'logout', 'XOOPS_TOKEN_REQUEST' => strrev($token)]);
    bannerCheck(bannerClient($site, $jar) === $cid, 'A POST with a wrong token signed the client out');
    $site->request('/banners.php', $jar, ['op' => 'logout', 'XOOPS_TOKEN_REQUEST' => [$token]]);
    bannerCheck(bannerClient($site, $jar) === $cid, 'A POST whose token was a list signed the client out');
    bannerQuiet($site, 'Refused banner sign-outs');
    echo "PASS: a link, an address token, a missing, wrong or list token do not sign the client out\n";

    $page = $site->request(bannerAction($site, $signOut), $jar, $signOut['fields']);
    bannerCheck($page['location'] !== null && bannerClient($site, $jar) === null, 'The sign-out button did not sign the client out: ' . $page['headers']);
    bannerCheck(bannerSiteUid($site, $jar) === 1, 'Banner sign-out signed the site account out');
    bannerCheck(str_contains(bannerMessage($site, $jar), 'logged out'), 'Banner sign-out did not say so: ' . bannerMessage($site, $jar));
    bannerQuiet($site, 'Banner sign-out');
    echo "PASS: the sign-out button ends the banner client session and keeps the site account\n";

    $page = $site->request('/banners.php?op=Ok', $jar);
    bannerCheck(bannerForm($page, 'logout') === null && $page['location'] !== null, 'The statistics page still opens after sign-out');
    // The edit token is still valid, so this reaches the client check: a refused
    // token would leave its error as the message, the client check leaves none.
    $site->request('/banners.php', $jar, ['op' => 'Change', 'url' => 'https://example.invalid/other', 'bid' => (string) $bid, 'cid' => (string) $cid] + $change);
    $url = $db->execute_query("SELECT clickurl FROM `{$site->prefix}_banner` WHERE bid=?", [$bid])->fetch_assoc()['clickurl'] ?? '';
    bannerCheck($url === BANNER_URL && bannerMessage($site, $jar) === '', 'A banner URL change after sign-out was not refused by the client check: ' . $url . ' / ' . bannerMessage($site, $jar));
    $page = $site->request("/banners.php?op=EmailStats&cid=$cid&bid=$bid", $jar);
    bannerCheck(bannerForm($page, 'EmailStats') === null && $page['location'] !== null, 'The statistics mail is offered after sign-out');
    $visitor = [];
    $page = $site->request('/banners.php?op=logout', $visitor);
    bannerCheck($page['location'] !== null && bannerForm($page, 'logout') === null, 'A visitor without a banner session was asked to sign out');
    bannerQuiet($site, 'After banner sign-out');
    echo "PASS: after sign-out the client area is closed, and visitors are not asked to sign out\n";

    $client = [];
    bannerSignIn($site, $client);
    bannerCheck(bannerClient($site, $client) === $cid, 'The banner client did not sign in on its own');
    $page = $site->request("/banners.php?op=EmailStats&cid=$cid&bid=$bid", $client);
    $mail = bannerForm($page, 'EmailStats');
    bannerCheck($mail !== null && $page['location'] === null, 'The statistics link did not ask for confirmation: ' . substr(strip_tags($page['body']), 0, 500));
    bannerCheck(($mail['fields']['cid'] ?? '') === (string) $cid && ($mail['fields']['bid'] ?? '') === (string) $bid, 'The statistics confirmation does not carry the client and banner: ' . json_encode($mail['fields']));
    bannerCheck(!str_contains(bannerMessage($site, $client), 'no email'), 'Opening the statistics link went on to send');
    $tokenless = array_filter($mail['fields'], static fn ($name) => !str_starts_with($name, 'XOOPS_TOKEN'), ARRAY_FILTER_USE_KEY);
    $site->request(bannerAction($site, $mail), $client, $tokenless);
    bannerCheck(!str_contains(bannerMessage($site, $client), 'no email'), 'A statistics request without a token went on to send');
    $site->request(bannerAction($site, $mail), $client, $mail['fields']);
    bannerCheck(str_contains(bannerMessage($site, $client), 'no email'), 'The confirmed statistics request did not reach the mail step: ' . bannerMessage($site, $client));
    bannerQuiet($site, 'Statistics mail');
    echo "PASS: the statistics mail step is reached only after a confirmation with its token\n";

    $page = $site->request('/banners.php?op=logout', $client);
    $confirm = bannerForm($page, 'logout');
    bannerCheck($confirm !== null, 'The sign-out link did not ask the client for confirmation');
    $site->request(bannerAction($site, $confirm), $client, $confirm['fields']);
    bannerCheck(bannerClient($site, $client) === null, 'The sign-out confirmation did not sign the client out');
    bannerQuiet($site, 'Confirmed sign-out');
    echo "PASS: the sign-out confirmation signs the client out\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, substr($site->serverLog(), -6000));
} finally {
    $site->stop();
}
exit($status);
