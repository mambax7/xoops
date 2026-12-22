<?php
/**
 * Helpers shared by the harnesses that sign in and out of an installed, seeded site over HTTP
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
/** Requests, cookie jars and confirmation forms for the auth harnesses. */
declare(strict_types=1);

require_once dirname(__DIR__) . '/site/InstalledSite.php';

/**
 * @throws RuntimeException when the condition is false
 */
function authCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * The account a jar's session is signed in as, or null for a visitor.
 */
function authUid(InstalledSite $site, array $jar): ?int
{
    $session = $site->session($jar);

    return isset($session['xoopsUserId']) ? (int) $session['xoopsUserId'] : null;
}

/**
 * Posts an account's credentials to a login route, by default the seeded administrator's.
 *
 * @param string $path the route the login form posts to
 */
function authSignIn(InstalledSite $site, array &$jar, bool $remember, string $path = '/user.php', string $uname = 'smokeadmin', string $pass = 'test-password-only'): array
{
    $post = ['op' => 'login', 'uname' => $uname, 'pass' => $pass];
    if ($remember) {
        $post['rememberme'] = 'On';
    }

    return $site->request($path, $jar, $post);
}

/**
 * A redirect or form target as a path on the site, relative to the page it came from.
 *
 * @throws RuntimeException for a target on another host
 */
function authResolve(InstalledSite $site, string $from, string $target): string
{
    if (str_starts_with($target, $site->url . '/')) {
        return substr($target, strlen($site->url));
    }
    authCheck(preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $target) !== 1, 'Redirect or form target leaves the site: ' . $target);
    if (str_starts_with($target, '/')) {
        return $target;
    }
    // An empty target is the page itself; a query-only one replaces its query.
    if ($target === '' || str_starts_with($target, '?')) {
        return (string) parse_url($from, PHP_URL_PATH) . $target;
    }
    $directory = rtrim(dirname((string) parse_url($from, PHP_URL_PATH)), '/\\');
    while (str_starts_with($target, './')) {
        $target = substr($target, 2);
    }

    return $directory . '/' . $target;
}

/**
 * The first POST form on a page that carries a security token: its action and the fields a browser submits.
 *
 * @return array{action:string, fields:array<string,string>}|null
 */
function authTokenForm(array $page): ?array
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
        foreach (array_keys($fields) as $name) {
            if (str_starts_with($name, 'XOOPS_TOKEN')) {
                return ['action' => $form->getAttribute('action'), 'fields' => $fields];
            }
        }
    }

    return null;
}

/**
 * GETs a page and follows same-site redirects, as a browser does.
 *
 * @return array{0:array, 1:string} the final response and the path it came from
 *
 * @throws RuntimeException when the redirects do not end
 */
function authFollow(InstalledSite $site, array &$jar, string $path): array
{
    $page = $site->request($path, $jar);
    for ($hops = 0; $page['location'] !== null; ++$hops) {
        authCheck($hops < 3, 'Redirects did not end: ' . $page['location']);
        $path = authResolve($site, $path, $page['location']);
        $page = $site->request($path, $jar);
    }

    return [$page, $path];
}

/**
 * A path with the given fields added to its query string.
 *
 * @param array<string,string> $fields
 */
function authWithQuery(string $path, array $fields): string
{
    return $path . (str_contains($path, '?') ? '&' : '?') . http_build_query($fields);
}

/**
 * Signs a remembered jar out through a sign-out link, requiring that only the
 * confirmation form's POST, with the token in its body, ends the session.
 *
 * The same token is presented by a GET and then by a POST that carries it in
 * its query string only. Both must leave the account signed in, and the form
 * submitted last still works with that token: neither earlier request reached
 * the token check, which would have used it up.
 *
 * @param string      $path     the sign-out link
 * @param string|null $submitTo where the confirmation is posted; null for the form's own action
 *
 * @throws RuntimeException naming the route and the step that failed
 */
function authConfirmedSignOut(InstalledSite $site, array &$jar, string $path, string $cookieName, string $route, ?string $submitTo = null): void
{
    authCheck(authUid($site, $jar) === 1 && isset($jar[$cookieName]), $route . ': the client is not signed in with a remember-me cookie');
    $sessionId = $jar['PHPSESSID'];

    [$page, $at] = authFollow($site, $jar, $path);
    $form = authTokenForm($page);
    authCheck(($form['fields']['op'] ?? '') === 'logout' && authUid($site, $jar) === 1 && isset($jar[$cookieName]), $route . ': a plain GET did not ask for confirmation: ' . substr(strip_tags($page['body']), 0, 500));
    $token = array_filter($form['fields'], static fn ($name) => str_starts_with($name, 'XOOPS_TOKEN'), ARRAY_FILTER_USE_KEY);
    $tokenless = array_diff_key($form['fields'], $token);

    $cookie = $jar[$cookieName];

    [$page] = authFollow($site, $jar, authWithQuery($path, $token));
    authCheck(authUid($site, $jar) === 1 && isset($jar[$cookieName]) && (authTokenForm($page)['fields']['op'] ?? '') === 'logout', $route . ': a GET carrying a valid token signed the account out');
    authCheck(authRestoredBy($site, $cookieName, $cookie) === 1, $route . ': a GET carrying a valid token retired the remember-me cookie on the server');

    $target = $submitTo ?? authResolve($site, $at, $form['action']);
    $page = $site->request(authWithQuery($target, $token), $jar, $tokenless);
    authCheck(authUid($site, $jar) === 1 && isset($jar[$cookieName]), $route . ': a POST with its token only in the query string signed the account out');
    authCheck((authTokenForm($page)['fields']['op'] ?? '') === 'logout', $route . ': the refused confirmation did not ask again: ' . $page['headers']);
    authCheck(authRestoredBy($site, $cookieName, $cookie) === 1, $route . ': a POST with its token only in the query string retired the remember-me cookie on the server');

    $site->request($target, $jar, $form['fields']);
    authSignedOut($site, $jar, $sessionId, $cookieName, $route);
    authCheck(authRestoredBy($site, $cookieName, $cookie) === null, $route . ': a copy of the remember-me cookie still signs in after the sign-out');
}

/**
 * The account a remember-me cookie alone signs in, presented by a fresh client
 * with no session: a copy of the cookie, as another browser would hold it.
 * A restore checks the device row without using it up, so asking does not
 * change the answer.
 */
function authRestoredBy(InstalledSite $site, string $cookieName, string $cookie): ?int
{
    $copy = [$cookieName => $cookie];
    $site->request('/user.php', $copy);

    return authUid($site, $copy);
}

/**
 * Fails unless a visitor following a sign-out link is sent to the home page
 * without a confirmation form and without a security token in its session.
 *
 * @throws RuntimeException naming the route
 */
function authVisitorSignOut(InstalledSite $site, string $path, string $route): void
{
    $jar = [];
    $page = $site->request($path, $jar);
    for ($hops = 0; $page['location'] !== null && $page['location'] !== $site->url . '/'; ++$hops) {
        authCheck($hops < 3 && authTokenForm($page) === null, $route . ': redirects did not reach the home page: ' . $page['location']);
        $path = authResolve($site, $path, $page['location']);
        $page = $site->request($path, $jar);
    }
    authCheck($page['location'] === $site->url . '/' && authTokenForm($page) === null, $route . ': a visitor was not sent to the home page: ' . $page['headers'] . "\n" . substr(strip_tags($page['body']), 0, 300));
    authCheck(!isset($site->session($jar)['XOOPS_TOKEN_SESSION']), $route . ': a visitor was given a security token');
}

/**
 * Signs a jar out the way a browser does from a sign-out link: it follows
 * same-site redirects and, where the route asks for confirmation, submits the
 * confirmation form it rendered.
 *
 * @param string $path the sign-out link
 *
 * @return bool whether a confirmation was asked for
 */
function authSignOut(InstalledSite $site, array &$jar, string $path): bool
{
    [$page, $path] = authFollow($site, $jar, $path);
    $form = authTokenForm($page);
    if ($form === null) {
        return false;
    }
    $site->request(authResolve($site, $path, $form['action']), $jar, $form['fields']);

    return true;
}

/**
 * Fails when the server logged a PHP error, warning, notice or deprecation since the last call.
 *
 * @throws RuntimeException naming the logged lines
 */
function authQuiet(InstalledSite $site, string $step): void
{
    $problems = $site->newProblems();
    authCheck($problems === [], $step . ' logged PHP problems: ' . implode(' | ', $problems));
}

/**
 * The response's cookies of that name that are stored, not deleted.
 *
 * @return list<array{name:string, value:string, deleted:bool, expires:?int, path:string, line:string}>
 */
function authIssued(array $response, string $name): array
{
    return array_values(array_filter(authCookies($response, $name), static fn ($cookie) => !$cookie['deleted']));
}

/**
 * Waits until a server with OPcache can tell the key file changed.
 *
 * This run changes the key file behind the server's back, as an
 * administrator would. InstalledSite starts the server with OPcache checking
 * timestamps on every request, and a timestamp counts whole seconds, so one
 * second is enough.
 */
function authAfterKeyFileChange(): void
{
    sleep(1);
}

/**
 * Every cookie of that name the response set, stored or deleted.
 *
 * @return list<array{name:string, value:string, deleted:bool, expires:?int, path:string, line:string}>
 */
function authCookies(array $response, string $name): array
{
    return array_values(array_filter($response['cookies'], static fn ($cookie) => $cookie['name'] === $name));
}

/**
 * Fails unless a sign-out ended the session: the jar is a visitor without the
 * remember-me cookie, and the session ID it held before signs nobody in.
 *
 * @throws RuntimeException naming the route
 */
function authSignedOut(InstalledSite $site, array $jar, string $previousSessionId, string $cookieName, string $route): void
{
    authCheck(authUid($site, $jar) === null && !isset($jar[$cookieName]), $route . ' did not end the session and remove the cookie');
    authCheck(authUid($site, ['PHPSESSID' => $previousSessionId]) === null, $route . ' left the previous session signed in');
}
