<?php
/**
 * Language switcher smoke: a language set from request text during boot stays a language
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
 * Builds a disposable site (the two-factor site fixture) and adds, to the
 * disposable copy only, a System preload that does what third-party language
 * switchers do: on core.include.common.language it sets the site language from
 * the `setlang` request parameter (`lang` belongs to the core). Then, on a warm cache (so preloads load):
 *
 * 1. a probe page reports the language core settled on: an existing language
 *    folder is kept, anything else becomes english;
 * 2. the front page (the theme loads its language file from the site language)
 *    does not include a file outside the language folders;
 * 3. the language of the browser counts only while System > Languages allows it, only for
 *    enabled languages, and never against a language that was chosen before.
 *
 * Uses only explicitly disposable database settings (XOOPS_2FA_TEST_*).
 */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
foreach (['mysqli'] as $extension) {
    if (!extension_loaded($extension)) {
        throw new RuntimeException("Missing extension: $extension");
    }
}

const LANG_TIMEOUT = 20;
const OUTSIDE_MARKER = 'LANGUAGE-TEST-OUTSIDE-FILE-INCLUDED';

function langCheck(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function langCopy(string $source, string $target): void
{
    mkdir($target, 0700);
    foreach (new DirectoryIterator($source) as $file) {
        if ($file->isDot() || $file->isLink()) { continue; }
        $name = $file->getFilename();
        if (in_array($name, ['xoops_lib', 'xoops_data', 'upgrade', '.git', 'node_modules', 'vendor', 'mainfile.php'], true)) { continue; }
        if ($file->isDir()) {
            langCopy($file->getPathname(), $target . '/' . $name);
        } elseif (in_array(strtolower($file->getExtension()), ['php', 'tpl', 'html', 'css', 'sql', 'json', 'txt'], true)) {
            langCheck(copy($file->getPathname(), $target . '/' . $name), 'Cannot copy fixture file');
        }
    }
}
function langRemove(string $path, string $root): void
{
    $real = realpath($path);
    langCheck($real !== false && ($real === $root || str_starts_with($real, $root . DIRECTORY_SEPARATOR)), 'Cleanup escaped temporary root');
    foreach (new DirectoryIterator($path) as $file) {
        if ($file->isDot()) { continue; }
        if ($file->isDir() && !$file->isLink()) { langRemove($file->getPathname(), $root); }
        else { chmod($file->getPathname(), 0600); unlink($file->getPathname()); }
    }
    rmdir($path);
}
/**
 * @param list<string> $headers
 * @return array{status: int, body: string, headers: list<string>}
 */
function langRequest(string $url, array $headers = []): array
{
    $context = stream_context_create(['http' => ['method' => 'GET', 'header' => implode("\r\n", [...$headers, 'Connection: close']), 'ignore_errors' => true, 'follow_location' => 1, 'max_redirects' => 3, 'timeout' => LANG_TIMEOUT]]);
    $body = @file_get_contents($url, false, $context);
    // PHP 8.5 deprecates $http_response_header; its replacement exists from PHP 8.4.
    $responseHeaders = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    langCheck(is_string($body) && isset($responseHeaders[0]), sprintf('No response within %d s from %s', LANG_TIMEOUT, $url));
    // The core redirects once to remember a changed language: the last status line counts.
    $statusLines = preg_grep('/^HTTP\/\S+ \d{3}/', $responseHeaders);
    preg_match('/^HTTP\/\S+ (\d{3})/', (string) end($statusLines), $status);
    return ['status' => (int) ($status[1] ?? 0), 'body' => $body, 'headers' => $responseHeaders];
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
    langCheck(is_file($seedScript), 'Missing site fixture: ' . $seedScript);
    mkdir($temp, 0700);
    $docroot = $temp . '/htdocs';
    langCopy($source, $docroot);
    foreach (['data', 'data/data', 'data/configs', 'data/caches', 'data/caches/smarty_compile', 'data/caches/smarty_cache', 'data/caches/xoops_cache', 'data/logs'] as $dir) { mkdir($temp . '/' . $dir, 0700); }
    copy($source . '/install/include/license.dist.php', $temp . '/data/data/license.php');
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    langCheck(is_resource($socket), 'Cannot reserve HTTP port');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $siteUrl = 'http://' . $address;
    $main = file_get_contents($source . '/mainfile.dist.php');
    foreach (['XOOPS_ROOT_PATH' => $docroot, 'XOOPS_PATH' => str_replace('\\', '/', realpath($source . '/xoops_lib')), 'XOOPS_VAR_PATH' => $temp . '/data', 'XOOPS_URL' => $siteUrl] as $key => $value) {
        $main = preg_replace('/define\(\'' . $key . '\', \'[^\']*\'\);/', 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ');', $main);
    }
    file_put_contents($docroot . '/mainfile.php', $main);
    $secure = "<?php\n";
    foreach (['XOOPS_DB_TYPE' => 'mysql', 'XOOPS_DB_CHARSET' => 'utf8mb4', 'XOOPS_DB_PREFIX' => $prefix, 'XOOPS_DB_HOST' => (getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1') . ':' . (getenv('XOOPS_2FA_TEST_PORT') ?: '3306'), 'XOOPS_DB_USER' => getenv('XOOPS_2FA_TEST_USER') ?: 'root', 'XOOPS_DB_PASS' => getenv('XOOPS_2FA_TEST_PASSWORD') ?: '', 'XOOPS_DB_NAME' => getenv('XOOPS_2FA_TEST_DATABASE'), 'XOOPS_DB_PCONNECT' => 0] as $key => $value) {
        $secure .= 'define(' . var_export($key, true) . ', ' . var_export($value, true) . ");\n";
    }
    file_put_contents($temp . '/data/data/secure.php', $secure);

    // Disposable copy only: a stand-in for a third-party language switcher, a second
    // language folder, a probe page, and a file outside every language folder.
    file_put_contents($docroot . '/modules/system/preloads/langswitchtest.php', <<<'PRELOAD'
        <?php
        defined('XOOPS_ROOT_PATH') || exit('Restricted access');
        class SystemLangswitchtestPreload extends XoopsPreloadItem
        {
            public static function eventCoreIncludeCommonLanguage($args)
            {
                if (isset($_GET['setlang']) && is_string($_GET['setlang'])) {
                    $GLOBALS['xoopsConfig']['language'] = $_GET['setlang'];
                }
            }
        }
        PRELOAD);
    foreach (['testlang', 'french', 'german'] as $folder) {
        mkdir($docroot . '/language/' . $folder, 0700);
        foreach (new DirectoryIterator($docroot . '/language/english') as $file) {
            if ($file->isFile()) { copy($file->getPathname(), $docroot . '/language/' . $folder . '/' . $file->getFilename()); }
        }
    }
    file_put_contents($docroot . '/language-probe.php', "<?php\nrequire __DIR__ . '/mainfile.php';\necho 'LANG[' . \$GLOBALS['xoopsConfig']['language'] . ']';\n");
    mkdir($docroot . '/outside', 0700);
    file_put_contents($docroot . '/outside/main.php', "<?php\necho '" . OUTSIDE_MARKER . "';\n");

    putenv('XOOPS_HTTP_SITE_ROOT=' . $docroot);
    $db = new mysqli(getenv('XOOPS_2FA_TEST_HOST') ?: '127.0.0.1', getenv('XOOPS_2FA_TEST_USER') ?: 'root', getenv('XOOPS_2FA_TEST_PASSWORD') ?: '', (string) getenv('XOOPS_2FA_TEST_DATABASE'), (int) (getenv('XOOPS_2FA_TEST_PORT') ?: 3306));
    $db->set_charset('utf8mb4');
    $seed = proc_open([PHP_BINARY, $seedScript], [['pipe', 'r'], ['file', $temp . '/seed.log', 'w'], ['file', $temp . '/seed.log', 'a']], $pipes, $docroot, null, ['create_no_window' => true]);
    langCheck(is_resource($seed), 'Could not start installer seed');
    fclose($pipes[0]);
    langCheck(proc_close($seed) === 0 && str_contains(file_get_contents($temp . '/seed.log'), 'Installed shipped schema and seed data'), 'Seed failed: ' . file_get_contents($temp . '/seed.log'));
    // French is enabled, German is installed but not enabled.
    langCheck($db->query("REPLACE INTO `{$prefix}_i18n_locales` (tag, legacy_folder, native_name, english_name, is_enabled, is_default)"
        . " VALUES ('en_US', 'english', 'English', 'English', 1, 1), ('fr', 'french', 'Français', 'French', 1, 0), ('de', 'german', 'Deutsch', 'German', 0, 0)") === true, 'Cannot register the test languages');
    $server = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'log_errors=1', '-d', 'error_log=' . $temp . '/php-error.log', '-d', 'memory_limit=256M', '-d', 'max_execution_time=' . LANG_TIMEOUT, '-d', 'disable_functions=mail,popen', '-S', $address, '-t', $docroot], [['pipe', 'r'], ['file', $temp . '/server.log', 'a'], ['file', $temp . '/server.log', 'a']], $pipes, $docroot, null, ['create_no_window' => true]);
    langCheck(is_resource($server), 'Could not start HTTP server');
    fclose($pipes[0]);
    for ($i = 0; $i < 100; ++$i) {
        $ready = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($ready) { fclose($ready); break; }
        usleep(50000);
    }

    // The first request rebuilds the active-module cache; preloads load from the next one.
    langRequest($siteUrl . '/language-probe.php');
    $page = langRequest($siteUrl . '/language-probe.php?setlang=testlang');
    langCheck(str_contains($page['body'], 'LANG[testlang]'), 'The stand-in switcher did not run (warm cache expected): ' . substr(strip_tags($page['body']), 0, 400));
    echo "PASS: the stand-in switcher sets an existing language\n";

    // 1. A real sink: the theme includes themes/<theme>/language/<language>/main.php.
    $page = langRequest($siteUrl . '/index.php?setlang=' . rawurlencode('../../../outside'));
    langCheck(!str_contains($page['body'], OUTSIDE_MARKER), 'The front page included a file outside the language folders');
    langCheck($page['status'] === 200, 'Front page with a language that is not a folder: HTTP ' . $page['status'] . ': ' . substr(strip_tags($page['body']), 0, 400));
    echo "PASS: the front page does not include a file outside the language folders\n";

    // 2. What core settles on after the language event.
    foreach (['english' => 'english', 'nosuchlang' => 'english', '../outside' => 'english', '..\\outside' => 'english', '../../../outside' => 'english', '.' => 'english', 'testlang/../../outside' => 'english', '<b>x' => 'english'] as $asked => $expected) {
        $page = langRequest($siteUrl . '/language-probe.php?setlang=' . rawurlencode($asked));
        langCheck(str_contains($page['body'], 'LANG[' . $expected . ']'), sprintf('lang=%s: expected LANG[%s], got: %s', $asked, $expected, substr(strip_tags($page['body']), 0, 200)));
    }
    echo "PASS: a language that is not an existing language folder becomes english\n";

    // 3. The language of the browser.
    $setting = "`{$prefix}_config` SET conf_value = '%d' WHERE conf_name = 'browser_language'";
    foreach ([0, 1] as $on) {
        $db->query('UPDATE ' . sprintf($setting, $on));
        $db->query("SELECT 1 FROM `{$prefix}_config` WHERE conf_name = 'browser_language' AND conf_value = '$on'");
        langCheck($db->affected_rows === 1, 'The setting browser_language is not installed exactly once');
        foreach ([
            'French browser'                    => [['Accept-Language: fr-CA,fr;q=0.9,en;q=0.8'], 'french'],
            'German is not enabled'             => [['Accept-Language: de'], 'english'],
            'German first, then French'         => [['Accept-Language: de,fr;q=0.5'], 'french'],
            'no language header'                => [[], 'english'],
            'English was chosen before'         => [['Accept-Language: fr', 'Cookie: xoops_lang=english'], 'english'],
        ] as $case => [$headers, $expected]) {
            $page = langRequest($siteUrl . '/language-probe.php', $headers);
            $expected = $on ? $expected : 'english';
            langCheck(str_contains($page['body'], 'LANG[' . $expected . ']'), sprintf('%s, setting %d: expected LANG[%s], got: %s', $case, $on, $expected, substr(strip_tags($page['body']), 0, 200)));
            langCheck((bool) preg_grep('/^Vary:.*Accept-Language/i', $page['headers']) === (bool) $on, sprintf('%s, setting %d: wrong Vary header', $case, $on));
        }
    }
    echo "PASS: the language of the browser counts only when it is switched on, enabled and nothing was chosen\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    if (is_file($temp . '/php-error.log')) { fwrite(STDERR, "PHP error log:\n" . substr(file_get_contents($temp . '/php-error.log'), -3000) . "\n"); }
} finally {
    if (is_resource($server)) { proc_terminate($server); proc_close($server); }
    if ($db instanceof mysqli) {
        $db->query('SET FOREIGN_KEY_CHECKS=0');
        $tables = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($prefix) . "\\_%'");
        foreach ($tables ? $tables->fetch_all() : [] as [$table]) { $db->query('DROP TABLE IF EXISTS `' . $table . '`'); }
        $db->close();
    }
    if (is_dir($temp)) { langRemove($temp, realpath($temp)); }
}
exit($status);
