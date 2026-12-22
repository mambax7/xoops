<?php

declare(strict_types=1);

use Xmf\Module\Admin;
use XoopsModules\Pttnews\Helper;

require_once dirname(__DIR__) . '/preloads/autoloader.php';
require_once dirname(__DIR__, 3) . '/include/cp_header.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';

$adminObject = Admin::getInstance();
$helper      = Helper::getInstance();
$helper->loadLanguage('admin');
$helper->loadLanguage('modinfo');

$icons16     = rtrim(Admin::iconUrl('', '16'), '/');
$moduleUrl   = XOOPS_URL . '/modules/' . $helper->getDirname();
$actionStyle = 'text' === $helper->getConfig('admin_action_style') ? 'text' : 'icons';
$adminEditor = (string) ($helper->getConfig('editor_admin') ?: 'dhtmltextarea');

/** Template variables every pttnews admin page shares; call after xoops_cp_header(). */
$assignAdminCommon = static function () use ($icons16, $moduleUrl, $actionStyle): void {
    // One-time CSRF token for the clickable on/off status icons (GET links, checked by XoopsSecurity::check()).
    $GLOBALS['xoopsTpl']->assign('toggle_token', $GLOBALS['xoopsSecurity']->createToken());
    $GLOBALS['xoopsTpl']->assign('icons16', $icons16);
    $GLOBALS['xoopsTpl']->assign('module_url', $moduleUrl);
    $GLOBALS['xoopsTpl']->assign('action_style', $actionStyle);
};
