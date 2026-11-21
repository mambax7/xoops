<?php

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

$modversion = [
    'name'        => _AM_SYSTEM_LANGUAGES,
    'version'     => '1.0',
    'description' => _AM_SYSTEM_LANGUAGES_DESC,
    'author'      => 'XOOPS Development Team',
    'credits'     => 'The XOOPS Project',
    'help'        => 'page=languages',
    'license'     => 'GPL see LICENSE',
    'official'    => 1,
    'image'       => 'languages.png',
    'icon'        => 'fa-solid fa-language',
    'hasAdmin'    => 1,
    'adminpath'   => 'admin.php?fct=languages',
    'category'    => XOOPS_SYSTEM_LANGUAGES,
];
