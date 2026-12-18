<?php
/**
 * Core-replacement site seed: the shipped schema, the shipped data and one administrator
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
declare(strict_types=1);

// Installation-only process, started by the characterization tests in a disposable copy of htdocs.
$reportSeedFailure = require dirname(__DIR__) . '/seed-failure-report.php';
$root = realpath((string) getenv('XOOPS_CR_HTTP_ROOT'));
$temp = realpath(sys_get_temp_dir());
if (
    false === $root || false === $temp || $root !== getcwd()
    || dirname($root, 2) !== $temp || basename($root) !== 'htdocs'
    || !preg_match('/^core_replacement_[a-f0-9]{16}$/D', basename(dirname($root)))
    || str_replace('\\', '/', $root) !== str_replace('\\', '/', (string) getenv('XOOPS_CR_HTTP_ROOT'))
) {
    throw new RuntimeException('Invalid disposable docroot');
}
$xoopsOption['nocommon'] = true;
define('DS', DIRECTORY_SEPARATOR);
require $root . '/mainfile.php';
require XOOPS_ROOT_PATH . '/include/defines.php';
require XOOPS_ROOT_PATH . '/include/license.php';
require XOOPS_ROOT_PATH . '/language/english/global.php';
require XOOPS_ROOT_PATH . '/install/language/english/install.php';
require XOOPS_ROOT_PATH . '/install/language/english/install2.php';
require XOOPS_ROOT_PATH . '/install/class/dbmanager.php';
require XOOPS_ROOT_PATH . '/class/xoopskernel.php';
$xoops = new xos_kernel_Xoops2();
require XOOPS_ROOT_PATH . '/include/functions.php';
require XOOPS_ROOT_PATH . '/install/include/makedata.php';
$dbm = new Db_manager();
set_exception_handler($reportSeedFailure);
foreach (['sql/mysql.structure.sql', 'sql/mysql.data.sql', 'language/english/mysql.lang.data.sql'] as $file) {
    if (!$dbm->queryFromFile(XOOPS_ROOT_PATH . '/install/' . $file)) {
        throw new RuntimeException('Installer SQL failed: ' . $file . ' ' . $dbm->db->error());
    }
}
$groups = make_groups($dbm);
if (!$groups || !make_data($dbm, 'cradmin', password_hash('test-password-only', PASSWORD_DEFAULT), 'nobody@example.invalid', 'english', $groups)) {
    throw new RuntimeException('Installer seed failed');
}
if ($dbm->f_tables !== []) {
    throw new RuntimeException('Installer reported failed inserts: ' . json_encode($dbm->f_tables));
}
if (!$dbm->db->exec('UPDATE ' . $dbm->prefix('config') . " SET conf_value='0' WHERE conf_name IN ('debug_mode','use_mysession','enable_online_tracking')")) {
    throw new RuntimeException('Could not configure fixture sessions and logging');
}
echo "Installed shipped schema and seed data\n";
