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
 * @author       XOOPS Development Team, Kazumi Ono (AKA onokazu)
 */
use Xmf\Permissions\CoreGroupPermissionGateway;
use Xmf\Permissions\GroupPermissionSynchronizer;
use Xmf\Request;

/** @var  XoopsUser $xoopsUser */
include_once dirname(__DIR__, 3) . '/include/cp_header.php';
$modid = Request::getInt('modid', 0, 'POST');

// we don't want system module permissions to be changed here
if ($modid <= 1 || !is_object($xoopsUser) || !$xoopsUser->isAdmin($modid)) {
    redirect_header(XOOPS_URL . '/index.php', 1, _NOPERM);
}
/** @var XoopsModuleHandler $module_handler */
$module_handler = xoops_getHandler('module');
/** @var \XoopsModule $module */
$module = $module_handler->get($modid);
if (!is_object($module) || !$module->getVar('isactive')) {
    redirect_header(XOOPS_URL . '/admin.php', 1, _MODULENOEXIST);
}

$msg = [];
// The messages are HTML; every posted name in them is text.
$esc = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

/** @var XoopsMemberHandler $member_handler */
$member_handler = xoops_getHandler('member');
$group_list     = $member_handler->getGroupList();

$perms = Request::getArray('perms', [], 'POST');
if (!empty($perms)) {
    $gateway = CoreGroupPermissionGateway::fromXoops();
    $synchronizer = new GroupPermissionSynchronizer($gateway);
    foreach ($perms as $perm_name => $perm_data) {
        $failure = sprintf(_MD_AM_PERMRESETNG, $esc($module->getVar('name') . '(' . (string) $perm_name . ')'));
        if (
            !is_string($perm_name) || trim($perm_name) === ''
            || !is_array($perm_data)
            || (array_key_exists('groups', $perm_data) && !is_array($perm_data['groups']))
            || (empty($perm_data['groups']) && ($perm_data['complete'] ?? null) !== '1')
            || !is_array($perm_data['parents'] ?? null)
            || !is_array($perm_data['itemname'] ?? null)
            || !$GLOBALS['xoopsSecurity']->check(true, false, $perm_name)
        ) {
            $msg[] = $failure;
            continue;
        }

        // Only the items in this form are being replaced. Validate the entire scope before writing.
        $desired = [];
        foreach ($perm_data['itemname'] as $item_id => $name) {
            if (!is_int($item_id) || $item_id < 0 || !is_string($name)
                || !is_string($perm_data['parents'][$item_id] ?? null)) {
                $msg[] = $failure;
                continue 2;
            }
            $desired[$item_id] = [];
        }
        if (!$desired || count($desired) !== count($perm_data['parents'])) {
            $msg[] = $failure;
            continue;
        }
        foreach ($perm_data['groups'] ?? [] as $group_id => $item_ids) {
            if (!is_int($group_id) || $group_id <= 0 || !isset($group_list[$group_id]) || !is_array($item_ids)) {
                $msg[] = $failure;
                continue 2;
            }
            foreach ($item_ids as $item_id => $selected) {
                if (!is_int($item_id) || !isset($desired[$item_id]) || !is_scalar($selected)) {
                    $msg[] = $failure;
                    continue 3;
                }
                if ($selected != 1) {
                    continue;
                }
                foreach (explode(':', $perm_data['parents'][$item_id]) as $pid) {
                    if ($pid !== '' && $pid !== '0' && ($item_ids[$pid] ?? null) != 1) {
                        $msg[] = sprintf(_MD_AM_PERMADDNG, '<strong>' . $esc($perm_name) . '</strong>', '<strong>' . $esc($perm_data['itemname'][$item_id]) . '</strong>', '<strong>' . $esc($group_list[$group_id]) . '</strong>') . ' (' . _MD_AM_PERMADDNGP . ')';
                        continue 2;
                    }
                }
                $desired[$item_id][] = $group_id;
            }
        }

        $failureReported = false;
        foreach ($desired as $item_id => $groups) {
            if (!$synchronizer->synchronize($modid, $perm_name, $item_id, $groups)) {
                if (!$failureReported) {
                    $msg[] = $failure;
                    $failureReported = true;
                }
                continue;
            }
            foreach ($groups as $group_id) {
                $msg[] = sprintf(_MD_AM_PERMADDOK, '<strong>' . $esc($perm_name) . '</strong>', '<strong>' . $esc($perm_data['itemname'][$item_id]) . '</strong>', '<strong>' . $esc($group_list[$group_id]) . '</strong>');
            }
        }
    }
}

$backlink = xoops_getenv('HTTP_REFERER');
if ($module->getVar('hasadmin')) {
    $adminindex = Request::getString('redirect_url', '', 'POST') ?: (string) $module->getInfo('adminindex');
    if ($adminindex) {
        $backlink = XOOPS_URL . '/modules/' . $module->getVar('dirname') . '/' . $adminindex;
    }
}
$backlink = $backlink ?: XOOPS_URL . '/admin.php';

redirect_header($backlink, 2, implode('<br>', $msg));
