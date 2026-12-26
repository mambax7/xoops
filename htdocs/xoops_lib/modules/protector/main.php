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

// check permission of 'module_read' of this module
// (already checked by common.php)

// language file of this module, with the replacements of System > Languages
xoops_loadLanguage('main', $mydirname);

// fork each page
$page = 'index';
if (Request::hasVar('page', 'GET')) {
    $page = preg_replace('/[^a-zA-Z0-9_-]/', '', Request::getString('page', '', 'GET'));
}

if (file_exists("$mytrustdirpath/main/$page.php")) {
    include "$mytrustdirpath/main/$page.php";
} else {
    include "$mytrustdirpath/main/index.php";
}
