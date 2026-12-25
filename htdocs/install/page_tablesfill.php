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
 * Installer db inserting page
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
 */

require_once __DIR__ . '/include/common.inc.php';
defined('XOOPS_INSTALL') || die('XOOPS Installation wizard die');

$pageHasForm = false;
$pageHasHelp = false;

$vars = & $_SESSION['settings'];

require_once __DIR__ . '/../mainfile.php';
require_once __DIR__ . '/class/dbmanager.php';
if (!defined('_XOOPS_FATAL_MESSAGE')) {
    include_once(XOOPS_ROOT_PATH . '/include/defines.php');
}
if (!defined('_DB_QUERY_ERROR')) {
    if (file_exists(XOOPS_ROOT_PATH . "/language/{$wizard->language}/global.php")) {
        include_once(XOOPS_ROOT_PATH . "/language/{$wizard->language}/global.php");
    } else {
        include_once(XOOPS_ROOT_PATH . '/language/english/global.php');
    }
}
if (!function_exists('xoops_loadLanguage')) {
    function xoops_loadLanguage($name, $domain = '', $language = null)
    {
        // This may get called even though we loaded the required language files.
        // This function just needs to exist to keep all things happy.
    }
}

$dbm = new Db_manager();

if (!$dbm->isConnectable()) {
    $wizard->redirectToPage('dbsettings');
    exit();
}

$sql = 'SELECT COUNT(*) FROM ' . $dbm->db->prefix('users');
$result = $dbm->query($sql);
if (!$dbm->db->isResultSet($result)) {
    throw new \RuntimeException(
        \sprintf(_DB_QUERY_ERROR, $sql) . $dbm->db->error(),
        E_USER_ERROR,
    );
}

if (!$result) {
    $wizard->redirectToPage('dbsettings');
    exit();
}

[$count] = ($dbm->db->fetchRow($result) ?: null);
$process = (0 == $count);
$update  = false;

// Remember in the session that this installation has begun to fill these empty tables, until it is
// complete. If that fails or runs out of time, the rows stored so far must not pass for a finished
// installation, and only then may the next try empty the tables. If a table is missing or has rows
// of any other origin, nothing is stored.
$fillTarget = implode('|', [XOOPS_DB_HOST, XOOPS_DB_NAME, XOOPS_DB_PREFIX]);
$begun      = is_array($_SESSION['installer_fill_begun'] ?? null) ? $_SESSION['installer_fill_begun'] : [];
$leftOver   = $fillTarget === ($begun['target'] ?? null) && $count <= 1;
if ($leftOver && !$process) {
    // The hash of the password is different each time: only the administrator stored by the try
    // before has this one, not a member that somebody else has stored since.
    $sql    = 'SELECT pass FROM ' . $dbm->db->prefix('users');
    $member = $dbm->query($sql);
    if (!$dbm->db->isResultSet($member)) {
        throw new \RuntimeException(\sprintf(_DB_QUERY_ERROR, $sql) . $dbm->db->error(), E_USER_ERROR);
    }
    $leftOver = ($begun['pass'] ?? '') === ($dbm->db->fetchRow($member)[0] ?? null);
}
$fillsEmpty = false;
if ($process && !$leftOver) {
    $fillsEmpty = $dbm->tablesAreEmpty('./sql/' . XOOPS_DB_TYPE . '.structure.sql');
}
$process = $process || $leftOver;

// Read the admin fields explicitly rather than expanding the whole session
// array into local scope (R-011). siteconfig only carries the fields below.
$siteconfig = is_array($_SESSION['siteconfig'] ?? null) ? $_SESSION['siteconfig'] : [];
$adminname  = (string) ($siteconfig['adminname'] ?? '');
$adminmail  = (string) ($siteconfig['adminmail'] ?? '');
$adminpass  = (string) ($siteconfig['adminpass'] ?? '');
// The session keeps a password the administrator page refused. password_hash()
// throws on a NUL byte, so such a password goes back to that page instead.
if (str_contains($adminpass, "\0")) {
    $wizard->redirectToPage('siteinit');
    exit();
}

require_once __DIR__ . '/include/makedata.php';

$wizard->loadLangFile('install2');

$licenseFile = XOOPS_VAR_PATH . '/data/license.php';
// A prior completed install leaves license.php read-only (install_finalize /
// xoPutLicenseKey chmod it 0444), so touch() below would fail on a re-install
// with "Make ... Writable". Restore write permission first; xoPutLicenseKey
// re-secures it to 0444 after rewriting.
if (is_file($licenseFile) && !is_writable($licenseFile) && !@chmod($licenseFile, 0644)) {
    // Ownership/ACLs blocked the permission change; touch() below will then
    // fail and the existing LICENSE_NOT_WRITEABLE notice is shown. Surface the
    // underlying cause too.
    trigger_error(sprintf('Unable to make %s writable', basename($licenseFile)), E_USER_WARNING);
}
$touched = touch($licenseFile);
if ($touched) {
    $licenseReport = '<div class="alert alert-success"><span class="fa-solid fa-check text-success"></span> '
        . writeLicenseKey() . '</div>';
} else {
    $licenseReport = '<div class="alert alert-danger"><span class="fa-solid fa-ban text-danger"></span> '
        . sprintf(LICENSE_NOT_WRITEABLE, $licenseFile) . '</div>';
}
$error = false;

$hashedAdminPass = password_hash($adminpass, PASSWORD_DEFAULT);

if ($process) {
    $emptied = $leftOver ? $dbm->emptyTables('./sql/' . XOOPS_DB_TYPE . '.structure.sql') : $fillsEmpty;
    if ($emptied) {
        $_SESSION['installer_fill_begun'] = ['target' => $fillTarget, 'pass' => $hashedAdminPass];
    }
    $schemaSqlOk     = $emptied && $dbm->queryFromFile('./sql/' . XOOPS_DB_TYPE . '.data.sql');
    $schemaLangSqlOk = $emptied && $dbm->queryFromFile('./language/' . $wizard->language . '/' . XOOPS_DB_TYPE . '.lang.data.sql');
    $group = $emptied ? make_groups($dbm) : false;
    $data = false !== $group ? make_data($dbm, $adminname, $hashedAdminPass, $adminmail, $wizard->language, $group) : false;
    if (false === $schemaSqlOk || false === $schemaLangSqlOk || false === $group || false === $data || $dbm->isError()) {
        $error     = true;
        $blockNext = true;
        $content   = xoInstallerFailedHtml($dbm->report(), 'page_tablesfill.php');
    } else {
        unset($_SESSION['installer_fill_begun']);
        $content = '<div class="alert alert-success"><span class="fa-solid fa-check text-success"></span> '
            . DATA_INSERTED . '</div><div class="bg-body-tertiary border rounded p-3 mb-3">' . $dbm->report() . '</div>';
    }
} else {
    $content = '<div class="alert alert-info"><span class="fa-solid fa-circle-info text-info"></span> '
        . DATA_ALREADY_INSERTED . '</div>';
}
$content .= $licenseReport;

xoops_setcookie('xo_install_user', '', time() - 60 * 60 * 12);
if (!$error && !empty($_SESSION['settings']['authorized']) && !empty($adminname) && !empty($adminpass)) {
    $claims = [
        'uname' => $adminname,
        'sub' => 'xoopsinstall',
    ];
    $token = \Xmf\Jwt\TokenFactory::build('install', $claims, 60 * 60);

    xoops_setcookie('xo_install_user', $token, 0, '', '', null, true);
}

include __DIR__ . '/include/install_tpl.php';
