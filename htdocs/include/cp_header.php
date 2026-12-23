<?php
/**
 * XOOPS control panel header
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             kernel
 * @since               2.0.0
 */

/**
 * module files can include this file for admin authorization
 * the file that will include this file must be located under xoops_url/modules/module_directory_name/admin_directory_name/
 */
$xoopsOption['pagetype'] = 'admin';
require_once dirname(__DIR__) . '/mainfile.php';
require_once $GLOBALS['xoops']->path('include/cp_functions.php');

/** @var XoopsGroupPermHandler $moduleperm_handler */
$moduleperm_handler = xoops_getHandler('groupperm');
if ($xoopsUser) {
    $url_arr        = explode('/', strstr($_SERVER['REQUEST_URI'], '/modules/'));
    /** @var XoopsModuleHandler $module_handler */
    $module_handler = xoops_getHandler('module');
    $xoopsModule    = $module_handler->getByDirname($url_arr[2] ?? '');
    unset($url_arr);
    if (!$xoopsModule instanceof XoopsModule) {
        redirect_header(XOOPS_URL . '/modules/system/admin.php?fct=modulesadmin', 3, _MODULENOEXIST);
    }
    if (!$moduleperm_handler->checkRight('module_admin', $xoopsModule->getVar('mid'), $xoopsUser->getGroups())) {
        redirect_header(XOOPS_URL, 1, _NOPERM);
    }
} else {
    redirect_header(XOOPS_URL . '/user.php', 1, _NOPERM);
}

// set config values for this module
if ($xoopsModule->getVar('hasconfig') == 1 || $xoopsModule->getVar('hascomments') == 1) {
    /** @var XoopsConfigHandler $config_handler */
    $config_handler    = xoops_getHandler('config');
    $xoopsModuleConfig = $config_handler->getConfigsByCat(0, $xoopsModule->getVar('mid'));
}

// include the default language file for the admin interface, in the global scope:
// some modules set variables in it that their pages use
require_once XOOPS_ROOT_PATH . '/class/language/LanguageReplacements.php';
XoopsLanguageReplacements::begin('admin', $xoopsModule->getVar('dirname'), $xoopsConfig['language'], [
    $GLOBALS['xoops']->path('modules/' . $xoopsModule->getVar('dirname') . '/language/' . $xoopsConfig['language'] . '/admin.php'),
    $GLOBALS['xoops']->path('modules/' . $xoopsModule->getVar('dirname') . '/language/english/admin.php'),
]);
try {
    if (file_exists($file = $GLOBALS['xoops']->path('modules/' . $xoopsModule->getVar('dirname') . '/language/' . $xoopsConfig['language'] . '/admin.php'))) {
        include_once $file;
    } elseif (file_exists($file = $GLOBALS['xoops']->path('modules/' . $xoopsModule->getVar('dirname') . '/language/english/admin.php'))) {
        include_once $file;
    }
} finally {
    XoopsLanguageReplacements::end();
}
// fills texts that the translation does not have; a module without an admin.php is fine
xoops_loadLanguage('admin', $xoopsModule->getVar('dirname'));

