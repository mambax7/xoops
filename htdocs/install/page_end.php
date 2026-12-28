<?php
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
*/
/**
 * Installer final page
 *
 * See the enclosed file license.txt for licensing information.
 * If you did not receive this file, get it at https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @copyright    (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license          GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package          installer
 * @since            2.3.0
 * @author           Haruki Setoyama  <haruki@planewave.org>
 * @author           Kazumi Ono <webmaster@myweb.ne.jp>
 * @author           Skalpa Keo <skalpa@xoops.org>
 * @author           Taiwen Jiang <phppp@users.sourceforge.net>
 * @author           DuGris (aka L. JEN) <dugris@frxoops.org>
 **/

require_once __DIR__ . '/include/common.inc.php';
include_once __DIR__ . '/../class/xoopsload.php';
include_once __DIR__ . '/../class/preload.php';
include_once __DIR__ . '/../class/database/databasefactory.php';
include_once __DIR__ . '/../class/logger/xoopslogger.php';

// Only the wizard run that wrote the configuration may finish the install.
// Nothing else orders the pages, so without this a cold visitor could call
// this page directly, drop a cleanup script into the web root on every
// request and rename install/ out from under an install in progress.
if (empty($_SESSION['UserLogin']) && empty($_SESSION['settings']['authorized'])) {
    header('Location: index.php');
    exit;
}

$_SESSION = [];
xoops_setcookie('xo_install_user', '', 0, '', '');
$key = \Xmf\Jwt\KeyFactory::build('install');
$key->kill();
defined('XOOPS_INSTALL') || die('XOOPS Installation wizard die');

// Here and not in the cleanup script: that one runs in the browser of the visitor, and
// cleanup.php is only the fallback for it.
install_protectFiles(XOOPS_ROOT_PATH . '/mainfile.php', XOOPS_VAR_PATH . '/data/secure.php');
install_markTemplatesClean(XOOPS_VAR_PATH . '/data');

$install_rename_suffix = bin2hex(random_bytes(8));
$installer_modified    = 'install_remove_' . $install_rename_suffix;
// cleanup.php (the fallback) only renames for the suffix this session issued.
$_SESSION['install_rename_suffix'] = $install_rename_suffix;

// Create a cleanup script OUTSIDE the install directory.
// On Windows, rename() fails when called from a script inside the directory being renamed.
// The suffix is embedded server-side so the script needs no client input.
$cleanupScriptName = 'install_cleanup_' . bin2hex(random_bytes(16)) . '.php';
$cleanupScriptPath = XOOPS_ROOT_PATH . '/' . $cleanupScriptName;
$cleanupUrl        = (defined('XOOPS_URL') && XOOPS_URL !== '') ? XOOPS_URL . '/' . $cleanupScriptName : '../' . $cleanupScriptName;

$cleanupCode = '<?php' . "\n"
    . 'clearstatcache(true);' . "\n"
    . '@rename(' . var_export(XOOPS_ROOT_PATH . '/install', true) . ', ' . var_export(XOOPS_ROOT_PATH . '/' . $installer_modified, true) . ');' . "\n"
    . 'echo "OK";' . "\n"
    . '@unlink(__FILE__);' . "\n";

$written = @file_put_contents($cleanupScriptPath, $cleanupCode, LOCK_EX);
if ($written === false) {
    // Fallback to existing cleanup.php if we cannot create the external script
    trigger_error('Could not create external cleanup script: ' . basename($cleanupScriptPath), E_USER_WARNING);
    $cleanupUrl = 'cleanup.php';
}

$pageHasForm = false;

$content = '';
include __DIR__ . "/language/{$wizard->language}/finish.php";

include __DIR__ . '/include/install_tpl.php';
