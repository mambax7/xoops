<?php
/**
 * Out-of-process runner for XoopsPreload::readActiveModules()
 *
 * The database settings are constants, defined once per process, so each case runs in its
 * own PHP process with display_errors on: anything the read prints lands on stdout before
 * the JSON line, which XoopsPreloadTest requires to be the whole output.
 *
 * Usage: php preload-read-runner.php '<base64 of the json spec>'
 * Spec keys: host, pconnect (0|1). User, password, database and prefix are fixed.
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
declare(strict_types=1);

$spec = json_decode((string) base64_decode($argv[1] ?? '', true), true);
if (!is_array($spec)) {
    fwrite(STDERR, "bad spec\n");
    exit(2);
}
define('XOOPS_ROOT_PATH', dirname(__DIR__, 5) . '/htdocs');
define('XOOPS_VAR_PATH', sys_get_temp_dir());
define('XOOPS_PATH', XOOPS_ROOT_PATH . '/xoops_lib');
define('XOOPS_TRUST_PATH', XOOPS_PATH);
define('XOOPS_DB_HOST', (string) $spec['host']);
define('XOOPS_DB_USER', 'xoops_preload_probe');
define('XOOPS_DB_PASS', 'not-a-password');
define('XOOPS_DB_NAME', 'xoops_preload_probe');
define('XOOPS_DB_PREFIX', 'xoops');
define('XOOPS_DB_CHARSET', 'utf8mb4');
define('XOOPS_DB_PCONNECT', (int) ($spec['pconnect'] ?? 0));
require XOOPS_ROOT_PATH . '/class/xoopsload.php';
require XOOPS_ROOT_PATH . '/class/preload.php';

// The caller's error handler and report mode must be what they were afterwards.
$sentinel = static fn (): bool => false;
set_error_handler($sentinel);
mysqli_report(MYSQLI_REPORT_OFF);

$preload = (new ReflectionClass(XoopsPreload::class))->newInstanceWithoutConstructor();
$modules = (new ReflectionMethod(XoopsPreload::class, 'readActiveModules'))->invoke($preload);

$handlerAfter = set_error_handler(null);
echo json_encode([
    'modules'         => $modules,
    'reportMode'      => (new mysqli_driver())->report_mode,
    'handlerRestored' => $handlerAfter === $sentinel,
]), "\n";
