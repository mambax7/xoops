<?php

use Xmf\Request;

// start hack by Trabis
if (!class_exists('ProtectorRegistry')) {
    exit('Registry not found');
}

$registry  = ProtectorRegistry::getInstance();
$mydirname = $registry->getEntry('mydirname');
$mydirpath = $registry->getEntry('mydirpath');
$language  = $registry->getEntry('language');
// end hack by Trabis

$mytrustdirname = basename(__DIR__);
$mytrustdirpath = __DIR__;

// environment
require_once XOOPS_ROOT_PATH . '/class/template.php';
/** @var XoopsModuleHandler $module_handler */
$module_handler    = xoops_getHandler('module');
$xoopsModule       = $module_handler->getByDirname($mydirname);
/** @var XoopsConfigHandler $config_handler */
$config_handler    = xoops_getHandler('config');
$xoopsModuleConfig = $config_handler->getConfigsByCat(0, $xoopsModule->getVar('mid'));

// check permission of 'module_admin' of this module
/** @var XoopsGroupPermHandler $moduleperm_handler */
$moduleperm_handler = xoops_getHandler('groupperm');
if (!isset($xoopsUser) || !is_object($xoopsUser) || !$moduleperm_handler->checkRight('module_admin', $xoopsModule->getVar('mid'), $xoopsUser->getGroups())) {
    die('only admin can access this area');
}

$xoopsOption['pagetype'] = 'admin';
require XOOPS_ROOT_PATH . '/include/cp_functions.php';

// language files of this module, with the replacements of System > Languages
xoops_loadLanguage('admin', $mydirname);
xoops_loadLanguage('main', $mydirname);

// fork each pages of this module
$page = preg_replace('/[^a-zA-Z0-9_-]/', '', Request::getString('page', '', 'GET'));

if (file_exists("$mytrustdirpath/admin/$page.php")) {
    include "$mytrustdirpath/admin/$page.php";
} elseif (file_exists("$mytrustdirpath/admin/index.php")) {
    include "$mytrustdirpath/admin/index.php";
} else {
    die('wrong request');
}
