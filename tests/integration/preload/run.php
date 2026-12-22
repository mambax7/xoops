<?php
/**
 * Module preloads on a request that starts without the active-module cache entry, over HTTP against an installed, seeded site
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
/** Preload delivery with a cold and a warm cache, using only explicitly disposable database settings. */
declare(strict_types=1);

if (!getenv('XOOPS_2FA_TEST_DATABASE')) {
    echo "SKIP: set XOOPS_2FA_TEST_DATABASE to an explicitly disposable database.\n";
    exit(0);
}
require dirname(__DIR__) . '/site/InstalledSite.php';

/**
 * Probe modules: dirname => [mid, weight, active]. The order the core must use is
 * weight, then mid: probea (weight 0, highest mid) first, then probeb and probec
 * (same weight, mid decides). probed is inactive and must never be loaded.
 */
const PRELOAD_PROBES = [
    'probea' => [94, 0, true],
    'probeb' => [92, 1, true],
    'probec' => [93, 1, true],
    'probed' => [91, 0, false],
];

/**
 * Every event a probe records, in the order the core raises them on one request. The start
 * event comes before the database layer is loaded; the factory loads it before the connection event.
 */
const PRELOAD_EXPECTED = [
    'probea:start', 'probeb:start', 'probec:start',
    'probea:connection (database loaded)', 'probeb:connection (database loaded)', 'probec:connection (database loaded)',
    'probea:end (database loaded)', 'probeb:end (database loaded)', 'probec:end (database loaded)',
];

/**
 * @throws RuntimeException when the condition is false
 */
function preloadCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * Writes a probe module whose preload appends each event it receives to one log.
 */
function preloadWriteProbe(InstalledSite $site, string $dirname): void
{
    $dir = $site->docroot . '/modules/' . $dirname . '/preloads';
    preloadCheck(mkdir($dir, 0700, true), 'Cannot create ' . $dir);
    $class = ucfirst($dirname) . 'CorePreload';
    $methods = '';
    foreach (['IncludeCommonStart' => 'start', 'ClassDatabaseDatabasefactoryConnection' => 'connection', 'IncludeCommonEnd' => 'end'] as $event => $label) {
        $line = var_export($dirname . ':' . $label, true);
        // A probe that sees the database layer already loaded marks its line: Protector's
        // start check works only before it.
        $methods .= "    public static function eventCore{$event}(\$args): void\n    {\n"
            . "        \$mark = class_exists('Database', false) ? ' (database loaded)' : '';\n"
            . "        file_put_contents(XOOPS_VAR_PATH . '/preload-probe.log', {$line} . \$mark . PHP_EOL, FILE_APPEND);\n    }\n";
    }
    $code = "<?php\ndefined('XOOPS_ROOT_PATH') || exit('Restricted access');\n\nclass {$class} extends XoopsPreloadItem\n{\n{$methods}}\n";
    // Exercise the case-insensitive extension contract on Linux.
    $filename = $dirname === 'probec' ? 'core.PHP' : 'core.php';
    preloadCheck(false !== file_put_contents($dir . '/' . $filename, $code), 'Cannot write the probe preload of ' . $dirname);
}

/**
 * The events the probes recorded since the previous call; the log is emptied.
 *
 * @return list<string>
 */
function preloadTakeLog(InstalledSite $site): array
{
    $file = $site->temp . '/data/preload-probe.log';
    if (!is_file($file)) {
        return [];
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    unlink($file);

    return is_array($lines) ? $lines : [];
}

/**
 * Whether the active-module cache entry exists.
 */
function preloadCacheEntryExists(InstalledSite $site): bool
{
    return [] !== glob($site->temp . '/data/caches/xoops_cache/*system_modules_active*');
}

/**
 * Requests /user.php as a visitor and checks the probes and the profile module.
 *
 * @throws RuntimeException when a check fails
 */
function preloadCheckRequest(InstalledSite $site, string $label): void
{
    $jar = [];
    $page = $site->request('/user.php', $jar);
    $events = preloadTakeLog($site);
    preloadCheck(PRELOAD_EXPECTED === $events, "$label: probes saw " . json_encode($events) . ', expected ' . json_encode(PRELOAD_EXPECTED));
    preloadCheck(302 === $page['status'] && str_contains((string) $page['location'], '/modules/profile/user.php'), "$label: /user.php answered {$page['status']} to " . var_export($page['location'], true) . ', expected the profile module');
    preloadCheck(preloadCacheEntryExists($site), "$label: the active-module cache entry is missing after the request");
    $problems = $site->newProblems();
    preloadCheck([] === $problems, "$label: the site logged problems:\n" . implode("\n", $problems));
}

$site = new InstalledSite('preload');
$status = 0;
try {
    $site->start([], true);
    mkdir($site->temp . '/data/configs/textsanitizer', 0700);
    mkdir($site->temp . '/data/configs/captcha', 0700);
    $db = $site->db();
    foreach (PRELOAD_PROBES as $dirname => [$mid, $weight, $active]) {
        preloadWriteProbe($site, $dirname);
        $db->execute_query(
            "INSERT INTO `{$site->prefix}_modules` (mid,name,version,last_update,weight,isactive,dirname,hasmain,hasadmin,hassearch,hasconfig,hascomments,hasnotification) VALUES (?,?,100,0,?,?,?,0,0,0,0,0,0)",
            [$mid, ucfirst($dirname), $weight, (int) $active, $dirname]
        );
    }
    // Activating the profile module also clears this site's cache folder,
    // so the next request starts without the active-module entry.
    $site->setModuleActive('profile', true);
    preloadCheck(!preloadCacheEntryExists($site), 'The active-module cache entry survived clearing the cache folder');

    preloadCheckRequest($site, 'cold cache');
    echo "PASS: a request without the active-module cache entry delivers every event to the active modules in order, and restores the entry\n";

    // Moving probea last in the database, without touching the cache, shows that
    // the next request takes the order from the entry the first one restored.
    $db->execute_query("UPDATE `{$site->prefix}_modules` SET weight = 9 WHERE dirname = 'probea'");
    preloadCheckRequest($site, 'warm cache');
    echo "PASS: the next request takes the module list from the restored cache entry and delivers the same events in the same order\n";

    $site->setModuleActive('profile', true);
    $outputProbe = <<<'PHP'
<?php
while (ob_get_level() > 0) {
    ob_end_flush();
}
echo "Fixture output\n";
flush();
require __DIR__ . '/mainfile.php';
echo "Unexpected startup\n";
PHP;
    preloadCheck(false !== file_put_contents($site->docroot . '/preload-output.php', $outputProbe), 'Cannot write the output fixture');
    $modulesTable = $site->prefix . '_modules';
    $db->query("RENAME TABLE `{$modulesTable}` TO `{$modulesTable}_offline`");
    try {
        $jar = [];
        $page = $site->request('/user.php', $jar, expectedServerError: 503);
        preloadCheck(503 === $page['status'], "Unavailable module discovery returned {$page['status']} instead of 503");
        preloadCheck([] === preloadTakeLog($site), 'Startup events ran after module discovery failed');

        $page = $site->request('/preload-output.php', $jar);
        preloadCheck($page['body'] === "Fixture output\nService temporarily unavailable.", 'Startup continued after module discovery failed with headers already sent');
        $problems = $site->newProblems();
        preloadCheck($problems === [], "Unavailable module discovery logged problems:\n" . implode("\n", $problems));
    } finally {
        $db->query("RENAME TABLE `{$modulesTable}_offline` TO `{$modulesTable}`");
    }
    echo "PASS: unavailable module discovery stops startup with HTTP 503\n";

    $db->query("LOCK TABLES `{$modulesTable}` WRITE");
    try {
        $page = $site->request('/user.php', $jar, expectedServerError: 503);
        preloadCheck(503 === $page['status'], "Blocked module discovery returned {$page['status']} instead of 503");
        preloadCheck([] === preloadTakeLog($site), 'Startup events ran after module discovery timed out');
    } finally {
        $db->query('UNLOCK TABLES');
    }
    echo "PASS: a blocked module read times out before application startup\n";

    $db->query("INSERT INTO `{$modulesTable}` (mid,name,version,last_update,weight,isactive,dirname,hasmain,hasadmin,hassearch,hasconfig,hascomments,hasnotification)
        VALUES (3,'Protector',100,0,0,1,'protector',0,0,0,0,0,0)");
    $indexStub = "<?php file_put_contents(XOOPS_VAR_PATH . '/preload-probe.log', 'index stub included' . PHP_EOL, FILE_APPEND);";
    preloadCheck(false !== file_put_contents($site->docroot . '/modules/probec/preloads/INDEX.PHP', $indexStub), 'Cannot write the preload index stub');
    $site->setModuleActive('protector', true);
    preloadCheck(!preloadCacheEntryExists($site), 'Protector request must start with a cold cache');
    // The advisory route asks Protector to select its database wrapper on benign input.
    // Use a fixture endpoint to report startup state without running the admin page.
    $probe = <<<'PHP'
<?php
require dirname(__DIR__, 3) . '/mainfile.php';
echo json_encode([
    defined('PROTECTOR_PRECHECK_INCLUDED'),
    defined('PROTECTOR_POSTCHECK_INCLUDED'),
    XoopsDatabaseFactory::getDatabaseConnection() instanceof ProtectorMySQLDatabase,
]);
PHP;
    preloadCheck(file_put_contents($site->docroot . '/modules/protector/admin/index.php', $probe) !== false, 'Cannot write Protector fixture endpoint');
    $jar = [];
    $page = $site->request('/modules/protector/admin/index.php?page=advisory', $jar);
    preloadCheck($page['status'] === 200 && $page['body'] === '[true,true,true]', 'Cold-cache Protector checks or database wrapper missing: ' . substr($page['body'], 0, 500));
    preloadCheck(!in_array('index stub included', preloadTakeLog($site), true), 'A directory index stub was included');
    preloadCheck([] === ($problems = $site->newProblems()), "Protector request logged problems:\n" . implode("\n", $problems));
    echo "PASS: cold-cache Protector runs both checks and selects its database wrapper\n";
} catch (Throwable $e) {
    $status = 1;
    fwrite(STDERR, $e->getMessage() . "\n");
    fwrite(STDERR, substr($site->serverLog(), -6000));
} finally {
    $site->stop();
}
exit($status);
