<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * @copyright    2000-2026 XOOPS Project (https://xoops.org)
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package
 * @since
 * @author       XOOPS Development Team, Raul Recio (AKA UNFOR)
 */

include_once __DIR__ . '/admin_header.php';
$moduleWorkspace->header();

if ($moduleWorkspace->modern()) {
    require_once dirname(__DIR__) . '/class/protector.php';
    // The names of the texts begin with the folder of the module, which a second copy changes.
    $homeText     = static fn (string $key): string => constant('_MI_' . strtoupper($moduleDir) . '_HOME_' . $key);
    $protectorLog = $xoopsDB->prefix($moduleDir . '_log');
    $countSince   = static function (int $seconds) use ($xoopsDB, $protectorLog): ?int {
        $result = $xoopsDB->query("SELECT COUNT(*) FROM `{$protectorLog}` WHERE `timestamp` > NOW() - INTERVAL {$seconds} SECOND");

        return $xoopsDB->isResultSet($result) && $result instanceof \mysqli_result ? (int) ($xoopsDB->fetchRow($result)[0] ?? 0) : null;
    };
    $attention = [];
    if (!defined('PROTECTOR_PRECHECK_INCLUDED') || !defined('PROTECTOR_POSTCHECK_INCLUDED')) {
        $attention[] = ['label' => $homeText('UNPATCHED'), 'url' => 'advisory.php', 'icon' => 'triangle-exclamation'];
    }
    $configsFolder = XOOPS_VAR_PATH . '/protector';
    if (!is_writable($configsFolder)) {
        $attention[] = ['label' => sprintf(_AM_FMT_CONFIGSNOTWRITABLE, $configsFolder), 'url' => 'center.php?page=center', 'icon' => 'folder'];
    }
    // A number that cannot be read is left out: a zero would say that nothing has happened.
    $moduleWorkspace->home($attention, array_filter([
        $homeText('DAY')     => $countSince(86400),
        $homeText('WEEK')    => $countSince(7 * 86400),
        $homeText('BLOCKED') => count(Protector::getInstance()->get_bad_ips()),
    ], is_int(...)), null, '<p>' . htmlspecialchars(XOOPS_VERSION . ' / PHP ' . PHP_VERSION, ENT_QUOTES | ENT_HTML5) . '</p>');
} else {
    $indexAdmin = \Xmf\Module\Admin::getInstance();
    $moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
    echo $indexAdmin->renderIndex();
}

include __DIR__ . '/admin_footer.php';
//xoops_cp_footer();

