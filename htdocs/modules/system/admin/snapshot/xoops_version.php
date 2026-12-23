<?php

/**
 * System section: Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

$modversion = [
    'name'        => _AM_SYSTEM_SNAPSHOT,
    'version'     => '0.1',
    'description' => _AM_SYSTEM_SNAPSHOT_DESC,
    'author'      => 'XOOPS Development Team',
    'credits'     => 'The XOOPS Project',
    'help'        => 'page=snapshot',
    'license'     => 'GPL see LICENSE',
    'official'    => 1,
    'image'       => 'snapshot.png',
    'icon'        => 'fa-solid fa-stethoscope',
    'hasAdmin'    => 1,
    'adminpath'   => 'admin.php?fct=snapshot',
    'category'    => XOOPS_SYSTEM_SNAPSHOT,
    // Listed right after Preferences in the admin themes' section menus.
    'menu_after'  => 'preferences',
];
