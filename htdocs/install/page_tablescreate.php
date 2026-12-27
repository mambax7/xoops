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
 * Installer table creation page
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
defined('XOOPS_INSTALL') || die('XOOPS Installation wizard die');

$pageHasForm = false;
$pageHasHelp = false;

$vars =& $_SESSION['settings'];

require_once __DIR__ . '/../mainfile.php';
require_once __DIR__ . '/class/dbmanager.php';
$dbm = new Db_manager();

if (!$dbm->isConnectable()) {
    $wizard->redirectToPage('-3');
    exit();
}
$tooOld = xoInstallerDatabaseTooOld($dbm->db->conn);
if ('' !== $tooOld) {
    $blockNext = true;
    $content   = '<div class="alert alert-danger">' . htmlspecialchars($tooOld, ENT_QUOTES | ENT_HTML5) . '</div>';
    include __DIR__ . '/include/install_tpl.php';
    exit();
}

$usersFound  = $dbm->tableExists('users');
$memberCount = 0;
if ($usersFound) {
    $result      = $dbm->query('SELECT COUNT(*) FROM ' . $dbm->prefix('users'));
    $memberCount = $dbm->db->isResultSet($result) ? (int) ($dbm->db->fetchRow($result)[0] ?? 0) : 1;
}

// Set while this step runs. It is still set if the request before was cut off, for example by a time
// limit: then the tables that exist are its own, and only the missing ones are created.
$createTarget = implode('|', [XOOPS_DB_HOST, XOOPS_DB_NAME, XOOPS_DB_PREFIX]);
$wasCutOff    = $createTarget === ($_SESSION['installer_create_begun'] ?? null);
if (0 === $memberCount) {
    $_SESSION['installer_create_begun'] = $createTarget;
}

if ($memberCount > 0) {
    $content = '<div class="alert alert-info"><span class="fa-solid fa-circle-info text-info"></span> ' . XOOPS_TABLES_FOUND . '</div>';
} elseif ($dbm->queryFromFile('./sql/' . XOOPS_DB_TYPE . '.structure.sql', $usersFound || $wasCutOff)) {
    $content = empty($dbm->s_tables['create'])
        ? '<div class="alert alert-info"><span class="fa-solid fa-circle-info text-info"></span> ' . XOOPS_TABLES_FOUND . '</div>'
        : '<div class="alert alert-success"><span class="fa-solid fa-check text-success"></span> ' . XOOPS_TABLES_CREATED
            . '</div><div class="bg-body-tertiary border rounded p-3 mb-3">' . $dbm->report() . '</div>';
} else {
    $error     = true;
    $blockNext = true;
    // Take back what this try has created, so that the next one starts from the same point.
    $keepMark = !$dbm->dropCreatedTables() || $wasCutOff;
    $content = xoInstallerFailedHtml($dbm->report(), 'page_tablescreate.php');
}
// Tables of a request that was cut off, or that could not be removed, are its own, too:
// the next try goes on from there.
if (empty($keepMark)) {
    unset($_SESSION['installer_create_begun']);
}
include __DIR__ . '/include/install_tpl.php';
