<?php
/**
 * Protector cold-cache precheck: Protector's precheck runs on a cold-cache request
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
 * @since     2.7.5
 */
/**
 * Builds a disposable site the same way as cold-cache.php (the two-factor site
 * fixture), installs Protector through the System module installer, then asks a
 * probe page of the disposable copy whether Protector's precheck and postcheck
 * ran during its boot:
 *
 * 1. on a warm cache both run (the probe sees the fixture working);
 * 2. on a cold cache (xoops_cache emptied) both still run, and the request
 *    after it is warm again.
 *
 * Pass --ipv6 to exercise a fresh installation on IPv6 loopback beyond the F5 limit.
 * Uses only explicitly disposable database settings (XOOPS_2FA_TEST_*).
 */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
foreach (['mysqli', 'dom'] as $extension) {
    if (!extension_loaded($extension)) {
        throw new RuntimeException("Missing extension: $extension");
    }
}

const COLD_TIMEOUT = 20;

function coldCheck(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function coldCopy(string $source, string $target): void
{
    mkdir($target, 0700);
    foreach (new DirectoryIterator($source) as $file) {
        if ($file->isDot() || $file->isLink()) { continue; }
        $name = $file->getFilename();
        if (in_array($name, ['xoops_lib', 'xoops_data', 'upgrade', '.git', 'node_modules', 'vendor', 'mainfile.php'], true)) { continue; }
        if ($file->isDir()) {
            coldCopy($file->getPathname(), $target . '/' . $name);
        } elseif (in_array(strtolower($file->getExtension()), ['php', 'tpl', 'html', 'css', 'sql', 'json', 'txt'], true)) {
            coldCheck(copy($file->getPathname(), $target . '/' . $name), 'Cannot copy fixture file');
        }
    }
}
function coldRemove(string $path, string $root): void
{
    $real = realpath($path);
    coldCheck($real !== false && ($real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR)), 'Cleanup escaped temporary root');
    foreach (new DirectoryIterator($path) as $file) {
        if ($file->isDot()) { continue; }
        if ($file->isDir() && !$file->isLink()) { coldRemove($file->getPathname(), $root); }
        else { chmod($file->getPathname(), 0600); unlink($file->getPathname()); }
    }
    rmdir($path);
}
/** @return array{status: int, body: string} */
function coldRequest(string $url, array &$cookies, ?array $post = null): array
{
    $headers = ['Connection: close', 'Referer: ' . $GLOBALS['siteUrl'] . '/'];
    if ($cookies !== []) { $headers[] = 'Cookie: ' . implode('; ', array_map(static fn ($k, $v) => $k . '=' . $v, array_keys($cookies), $cookies)); }
    if ($post !== null) { $headers[] = 'Content-Type: application/x-www-form-urlencoded'; }
    $context = stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => implode("\r\n", $headers), 'content' => $post === null ? '' : http_build_query($post), 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => COLD_TIMEOUT]]);
    $started = microtime(true);
    $body = @file_get_contents($url, false, $context);
    // PHP 8.5 deprecates $http_response_header; its replacement exists from PHP 8.4.
    $responseHeaders = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    coldCheck(is_string($body) && isset($responseHeaders[0]), sprintf('No response within %d s from %s (took %.1f s)', COLD_TIMEOUT, $url, microtime(true) - $started));
    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $header, $match)) { $cookies[$match[1]] = $match[2]; }
    }
    preg_match('/^HTTP\/\S+ (\d{3})/', $responseHeaders[0], $status);
    return ['status' => (int) ($status[1] ?? 0), 'body' => $body];
}
function coldToken(array $page): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML($page['body']);
    $token = [];
    foreach ($dom->getElementsByTagName('input') as $input) {
        $name = $input->getAttribute('name');
        if (str_starts_with($name, 'XOOPS_TOKEN')) { $token[$name] = $input->getAttribute('value'); }
    }
    coldCheck($token !== [], 'CSRF fields missing from rendered page: ' . substr(strip_tags($page['body']), 0, 500));
    return $token;
}
function coldEmptyCache(string $temp): void
{
    foreach (glob($temp . '/data/caches/xoops_cache/*') as $file) {
        if (is_file($file) && basename($file) !== 'index.php') { unlink($file); }
    }
    coldCheck(glob($temp . '/data/caches/xoops_cache/*system_modules_active*') === [], 'The active-module cache entry survived the cache clear');
}
function coldPageIsClean(array $page, string $what): void
{
    coldCheck($page['status'] === 200, "$what: HTTP {$page['status']}: " . substr(strip_tags($page['body']), 0, 800));
    foreach (['Fatal error', 'Uncaught', 'unknown modifier', 'Syntax error in template', 'Unable to load template'] as $needle) {
        coldCheck(stripos($page['body'], $needle) === false, "$what: page contains \"$needle\": " . substr(strip_tags($page['body']), 0, 800));
    }
}

$source = dirname(__DIR__, 3) . '/htdocs';
$seedScript = dirname(__DIR__) . '/site/seed.php';
// seed.php accepts only a docroot named like this.
$prefix = 'twofactor_http_' . bin2hex(random_bytes(8));
$temp = str_replace('\\', '/', sys_get_temp_dir()) . '/' . $prefix;
$server = null;
$db = null;
$status = 0;
try {
    coldCheck(is_file($seedScript), 'Missing site fixture: ' . $seedScript);
    mkdir($temp, 0700);
    $docroot = $temp . '/htdocs';
    coldCopy($source, $docroot);
    foreach (['data', 'data/data', 'data/configs', 'data/caches', 'data/caches/smarty_compile', 'data/caches/smarty_cache', 'data/caches/xoops_cache', 'data/logs', 'data/protector'] as $dir) { mkdir($temp . '/' . $dir, 0700); }
    copy($source . '/install/include/license.dist.php', $temp . '/data/data/license.php');
    $ipv6 = in_array('--ipv6', $argv, true);
    $socket = stream_socket_server($ipv6 ? 'tcp://[::1]:0' : 'tcp://127.0.0.1:0', $errno, $error);
    coldCheck(is_resource($socket), 'Cannot reserve HTTP port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $siteUrl = 'http://' . $address;
    $main = file_get_contents($source . '/mainfile.dist.php');
    foreach (['XOOPS_ROOT_PATH' => $docroot, 'XOOPS_PATH' => str_replace('\\', '/', realpath($source . '/xoops_lib')), 'XOOPS_VAR_PATH' => $temp . '/data', 'XOOPS_URL' => $siteUrl] as $key => $value) {
        $main = preg_replace('/define\(\'' . $key . '\', \'[^\']*\'\);/', 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ');', $main);
    }
    file_put_contents($docroot . '/mainfile.php', $main);
    $secure = "<?php\ndefine('XOOPS_DB_PASS', (string) getenv('XOOPS_2FA_TEST_PASSWORD'));\n";
    foreach (['XOOPS_DB_TYPE' => 'mysql', 'XOOPS_DB_CHARSET' => 'utf8mb4', 'XOOPS_DB_PREFIX' => $prefix, 'XOOPS_DB_HOST' => (getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1') . ':' . (getenv('XOOPS_2FA_TEST_PORT') ?: '3306'), 'XOOPS_DB_USER' => getenv('XOOPS_2FA_TEST_USER') ?: 'root', 'XOOPS_DB_NAME' => getenv('XOOPS_2FA_TEST_DATABASE'), 'XOOPS_DB_PCONNECT' => 0] as $key => $value) {
        $secure .= 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ");\n";
    }
    file_put_contents($temp . '/data/data/secure.php', $secure);
    // The precheck probe: a page of this disposable copy only, booted like any front page.
    // Protector's precheck and postcheck each define a marker constant when they run.
    file_put_contents($docroot . '/precheck-probe.php', <<<'PROBE'
        <?php
        require __DIR__ . '/mainfile.php';
        echo 'REMOTE[' . $_SERVER['REMOTE_ADDR'] . ']';
        echo 'PROBE[' . (defined('PROTECTOR_PRECHECK_INCLUDED') ? 'pre' : '-') . '|' . (defined('PROTECTOR_POSTCHECK_INCLUDED') ? 'post' : '-') . ']';
        PROBE);
    putenv('XOOPS_HTTP_SITE_ROOT=' . $docroot);
    $db = new mysqli(getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1', getenv('XOOPS_2FA_TEST_USER') ?: 'root', getenv('XOOPS_2FA_TEST_PASSWORD') ?: '', (string) getenv('XOOPS_2FA_TEST_DATABASE'), (int) (getenv('XOOPS_2FA_TEST_PORT') ?: 3306));
    $db->set_charset('utf8mb4');
    $seed = proc_open([PHP_BINARY, $seedScript], [['pipe', 'r'], ['file', $temp . '/seed.log', 'w'], ['file', $temp . '/seed.log', 'a']], $pipes, $docroot, null, ['create_no_window' => true]);
    coldCheck(is_resource($seed), 'Could not start installer seed');
    fclose($pipes[0]);
    coldCheck(proc_close($seed) === 0 && str_contains(file_get_contents($temp . '/seed.log'), 'Installed shipped schema and seed data'), 'Seed failed: ' . file_get_contents($temp . '/seed.log'));
    $server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=' . $temp . '/php-error.log', '-d', 'memory_limit=256M', '-d', 'max_execution_time=' . COLD_TIMEOUT, '-d', 'disable_functions=mail,popen', '-S', $address, '-t', $docroot], [['pipe', 'r'], ['file', $temp . '/server.log', 'a'], ['file', $temp . '/server.log', 'a']], $pipes, $docroot, null, ['create_no_window' => true]);
    coldCheck(is_resource($server), 'Could not start HTTP server');
    fclose($pipes[0]);
    for ($i = 0; $i < 100; ++$i) {
        $ready = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($ready) { fclose($ready); break; }
        usleep(50000);
    }

    // Install Protector the way an administrator does.
    $cookies = [];
    coldRequest($siteUrl . '/user.php', $cookies);
    coldRequest($siteUrl . '/user.php', $cookies, ['op' => 'login', 'uname' => 'smokeadmin', 'pass' => 'test-password-only']);
    $confirm = coldRequest($siteUrl . '/modules/system/admin.php?fct=modulesadmin&op=install&module=protector', $cookies);
    coldPageIsClean($confirm, 'Protector install confirmation');
    $done = coldRequest($siteUrl . '/modules/system/admin.php', $cookies, coldToken($confirm) + ['module' => 'protector', 'op' => 'install_ok', 'fct' => 'modulesadmin']);
    coldPageIsClean($done, 'Protector install');
    $row = $db->query("SELECT isactive FROM `{$prefix}_modules` WHERE dirname='protector'")->fetch_assoc();
    coldCheck(is_array($row) && (int) $row['isactive'] === 1, 'Protector is not installed and active: ' . substr(strip_tags($done['body']), 0, 800));
    // The installer empties the cache at the end of its request; this request rebuilds it.
    $guest = [];
    coldRequest($siteUrl . '/precheck-probe.php', $guest);
    coldCheck(glob($temp . '/data/caches/xoops_cache/*system_modules_active*') !== [], 'The active-module cache was not rebuilt');

    // 1. Warm cache: the probe sees both Protector stages.
    $page = coldRequest($siteUrl . '/precheck-probe.php', $guest);
    coldPageIsClean($page, 'Warm probe with Protector active');
    coldCheck(str_contains($page['body'], 'PROBE[pre|post]'), 'Warm request: Protector did not run both stages: ' . substr(strip_tags($page['body']), 0, 800));
    echo "PASS: on a warm cache Protector's precheck and postcheck run\n";

    // 2. Cold cache: one guest request, then the next (warm again).
    coldEmptyCache($temp);
    $page = coldRequest($siteUrl . '/precheck-probe.php', $guest);
    coldPageIsClean($page, 'Cold probe with Protector active');
    coldCheck(str_contains($page['body'], 'PROBE[pre|post]'), 'Cold request: Protector did not run both stages: ' . substr(strip_tags($page['body']), 0, 800));
    $page = coldRequest($siteUrl . '/precheck-probe.php', $guest);
    coldCheck(str_contains($page['body'], 'PROBE[pre|post]'), 'Request after the cold one: Protector did not run both stages: ' . substr(strip_tags($page['body']), 0, 800));
    echo "PASS: on a cold cache Protector's precheck and postcheck run\n";

    if ($ipv6) {
        $settings = $db->query("SELECT c.conf_name, c.conf_value FROM `{$prefix}_config` c
            JOIN `{$prefix}_modules` m ON m.mid = c.conf_modid WHERE m.dirname = 'protector'
            AND c.conf_name IN ('reliable_ips', 'dos_f5count', 'dos_expire', 'dos_f5action', 'global_disabled')");
        $conf = array_column($settings->fetch_all(MYSQLI_ASSOC), 'conf_value', 'conf_name');
        $ips = unserialize($conf['reliable_ips'], ['allowed_classes' => false]);
        coldCheck($ips === ['^192\.168\.', '127.0.0.1', '::1'], 'Unexpected reliable IP defaults');
        $limit = (int) $conf['dos_f5count'];
        coldCheck(!$conf['global_disabled'] && $limit > 0 && $conf['dos_f5action'] === 'exit', 'F5 protection is inactive');
        $log = $temp . '/php-error.log';
        $before = is_file($log) ? hash_file('sha256', $log) : null;
        $start = microtime(true);
        for ($i = 0; $i < $limit + 2; ++$i) {
            $page = coldRequest($siteUrl . '/precheck-probe.php', $guest);
            coldPageIsClean($page, 'IPv6 loopback');
            coldCheck(str_contains($page['body'], 'REMOTE[::1]PROBE[pre|post]'), 'IPv6 request did not finish both checks');
            coldCheck(!preg_match('/(?:Warning|Notice|Deprecated|Fatal error|Parse error)(?:<\/b>)?:/i', $page['body']), 'PHP diagnostic on IPv6 request');
        }
        coldCheck(microtime(true) - $start < (int) $conf['dos_expire'], 'Requests exceeded the F5 window');
        coldCheck($before === (is_file($log) ? hash_file('sha256', $log) : null), 'IPv6 requests changed the PHP log');
        echo "PASS: fresh Protector installation served $i IPv6 loopback requests beyond the limit of $limit\n";
    }
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    // XOOPS shows guests a generic error page and writes the detail to the PHP error log.
    if (is_file($temp . '/php-error.log')) { fwrite(STDERR, "PHP error log:\n" . substr(file_get_contents($temp . '/php-error.log'), -4000) . "\n"); }
    if (is_file($temp . '/server.log')) { fwrite(STDERR, substr(file_get_contents($temp . '/server.log'), -6000)); }
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if ($db instanceof mysqli) {
        $db->query('SET FOREIGN_KEY_CHECKS=0');
        $tables = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($prefix) . "\\_%'");
        foreach ($tables ? $tables->fetch_all() : [] as [$table]) { $db->query('DROP TABLE IF EXISTS `' . $table . '`'); }
        $db->close();
    }
    if (is_dir($temp)) { coldRemove($temp, realpath($temp)); }
}
exit($status);
