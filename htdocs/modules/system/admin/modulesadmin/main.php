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
use Xmf\Request;

// Check users rights
if (!is_object($xoopsUser) || !is_object($xoopsModule) || !$xoopsUser->isAdmin($xoopsModule->mid())) {
    exit(_NOPERM);
}

include_once XOOPS_ROOT_PATH . '/class/xoopsblock.php';
include_once XOOPS_ROOT_PATH . '/modules/system/admin/modulesadmin/modulesadmin.php';
XoopsLoad::load('XoopsFilterInput');

$oldname = Request::getArray('oldname', [], 'POST');
$newname = Request::getArray('newname', [], 'POST');

// Get Action type
$op = Request::getString('op', 'list');

if (in_array($op, ['confirm', 'submit', 'install_ok', 'update_ok', 'uninstall_ok'], true)) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        $op = 'list';
    }
}

// Handle AJAX-only operations before headers are sent so HTTP status codes work
if (in_array($op, ['order', 'display', 'display_in_menu'], true)) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        http_response_code(403);
        echo $GLOBALS['xoopsSecurity']->getTokenHTML();
        exit;
    }
    /** @var XoopsModuleHandler $module_handler */
    $module_handler = xoops_getHandler('module');
    switch ($op) {
        case 'order':
            if (Request::hasVar('mod', 'POST')) {
                $i = 1;
                foreach (Request::getArray('mod', [], 'POST') as $order) {
                    if ($order > 0) {
                        $module = $module_handler->get($order);
                        $module->setVar('weight', $i);
                        $module_handler->insert($module);
                        ++$i;
                    }
                }
            }
            break;
        case 'display':
            $module_id = Request::getInt('mid', 0);
            if ($module_id > 0) {
                $module = $module_handler->get($module_id);
                // The System module is never deactivated (its toggle is hidden,
                // but the id can still be posted here).
                if (!is_object($module) || $module->getVar('dirname', 'n') === 'system') {
                    break;
                }
                $old    = $module->getVar('isactive');
                $module->setVar('isactive', !$old);
                $module_handler->insert($module);
                $blocks = XoopsBlock::getByModule($module_id);
                foreach ($blocks as $block) {
                    $block->setVar('isactive', !$old);
                    $block->store();
                }
                xoops_setActiveModules();
            }
            break;
        case 'display_in_menu':
            $module_id = Request::getInt('mid', 0);
            if ($module_id > 0) {
                $module = $module_handler->get($module_id);
                $old = (int) $module->getVar('show_in_menu');
                $module->setVar('show_in_menu', $old ? 0 : 1);
                $module_handler->insert($module);
            }
            break;
        default:
            break;
    }
    echo $GLOBALS['xoopsSecurity']->getTokenHTML();
    exit;
}

if (in_array($op, ['list', 'installlist'], true)) {
    require_once XOOPS_ROOT_PATH . '/modules/system/class/ModuleReleases.php';
    xoops_loadLanguage('admin/modulereleases', 'system');
    $releaseRefreshRequested = Request::hasVar('refresh_module_releases', 'POST');
    $releaseTokenValid = !$releaseRefreshRequested || $GLOBALS['xoopsSecurity']->check(true, false, 'XOOPS_MODULE_RELEASES');
    if ($releaseTokenValid) {
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $criteria = null;
        if ('list' === $op) {
            $criteria = new CriteriaCompo();
            $criteria->setSort('weight');
            $criteria->setOrder('ASC');
        }
        $installed_mods = $module_handler->getObjects($criteria);
        $installedDirs = array_map(static fn (XoopsModule $module) => $module->getInfo('dirname'), $installed_mods);
        $installableDirs = [];
        foreach (XoopsLists::getModulesList() as $file) {
            $file = trim((string) $file);
            if (!in_array($file, $installedDirs, true) && is_file(XOOPS_ROOT_PATH . '/modules/' . $file . '/xoops_version.php')) {
                $installableDirs[] = $file;
            }
        }
        $installableModules = [];
        if ('installlist' === $op) {
            foreach ($installableDirs as $file) {
                $module = $module_handler->create();
                if ($module->loadInfo($file)) {
                    $installableModules[] = $module;
                }
            }
        }
    }

    if ($releaseRefreshRequested) {
        $listUrl = XOOPS_URL . '/modules/system/admin.php?fct=modulesadmin';
        if ('installlist' === $op) {
            $listUrl .= '&op=installlist';
        }
        if ($releaseTokenValid) {
            // Release requests can take time. Let the administrator's other tabs use the session.
            session_write_close();
            $nextCursor = SystemModuleReleases::refreshModules(
                'list' === $op ? $installed_mods : $installableModules,
                Request::getString('module_release_cursor', '', 'POST'),
            );
            if (null !== $nextCursor) {
                $listUrl .= '&release_cursor=' . rawurlencode($nextCursor);
            }
        } else {
            $noticeId = bin2hex(random_bytes(16));
            $_SESSION['xoops_module_release_token_error'][$op] = $noticeId;
            $listUrl .= '&release_error=' . $noticeId;
        }
        header('Cache-Control: no-store');
        header('Location: ' . $listUrl, true, 303);
        exit;
    }

    $noticeId = $_SESSION['xoops_module_release_token_error'][$op] ?? null;
    $releaseTokenError = is_string($noticeId) && hash_equals($noticeId, Request::getString('release_error', '', 'GET'));
    if ($releaseTokenError) {
        unset($_SESSION['xoops_module_release_token_error'][$op]);
    }
    $releaseResumeCursor = Request::getString('release_cursor', '', 'GET');
}

// Define main template
$GLOBALS['xoopsOption']['template_main'] = 'system_modules.tpl';
xoops_cp_header();
if (isset($releaseTokenError)) {
    $xoopsTpl->assign('module_release_token_error', $releaseTokenError);
    $xoopsTpl->assign('module_release_resume_cursor', $releaseResumeCursor);
}

// Define Breadcrumb and tips
$xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
if ('list' === $op) {
    $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_ADMIN);
} else {
    $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_ADMIN, system_adminVersion('modulesadmin', 'adminpath'));
}

switch ($op) {
    case 'list':
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/ui/' . xoops_getModuleOption('jquery_theme', 'system') . '/ui.all.css');
        // Define scripts
        $xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
        $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.ui.js');
        $xoTheme->addScript('modules/system/js/admin.js');
        $xoTheme->addScript('modules/system/js/module.js');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help'));
        $xoBreadCrumb->addTips(_AM_SYSTEM_MODULES_TIPS);
        $xoBreadCrumb->render();
        $listed_mods = [];
        foreach ($installed_mods as $i => $module) {
            /** @var XoopsModule $module */
            $listed_mods[$i]                  = $module->toArray();
            $listed_mods[$i]['name']          = $module->getVar('name', 's');
            $listed_mods[$i]['image']         = htmlspecialchars((string) $module->getInfo('image'), ENT_QUOTES | ENT_HTML5);
            $listed_mods[$i]['dirname']       = htmlspecialchars((string) $module->getVar('dirname'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $listed_mods[$i]['adminindex']    = htmlspecialchars((string) $module->getInfo('adminindex'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $listed_mods[$i]['version']       = $module->getVar('version');
            $listed_mods[$i]['release']       = SystemModuleReleases::forModule($module);
            $listed_mods[$i]['last_update']   = formatTimestamp($module->getVar('last_update'), 'm');
            $listed_mods[$i]['author']        = htmlspecialchars((string) $module->getInfo('author'), ENT_QUOTES | ENT_HTML5);
            $listed_mods[$i]['credits']       = htmlspecialchars((string) $module->getInfo('credits'), ENT_QUOTES | ENT_HTML5);
            $listed_mods[$i]['license']       = htmlspecialchars((string) $module->getInfo('license'), ENT_QUOTES | ENT_HTML5);
            $listed_mods[$i]['description']   = htmlspecialchars((string) $module->getInfo('description'), ENT_QUOTES | ENT_HTML5);

            if (true === $module->versionCompare($listed_mods[$i]['version'], $module->getInfo('version'))) {
                $listed_mods[$i]['warning_update'] = true;
            } else {
                $listed_mods[$i]['warning_update'] = false;
            }
            // Only to request the update because since XOOPS 2.5.11 the version is a character string. This condition can be removed from XOOPS 2.7.0.
            if (strpos($listed_mods[$i]['version'], '.') === false) {
                $listed_mods[$i]['warning_update'] = true;
            }
        }
        $xoopsTpl->assign('toinstall_nb', count($installableDirs));

        $xoopsTpl->assign('install_mods', $listed_mods);
        $xoopsTpl->assign('mods_popup', $listed_mods);

        // Call Footer
        xoops_cp_footer();
        break;

    case 'installlist':
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/ui/' . xoops_getModuleOption('jquery_theme', 'system') . '/ui.all.css');
        // Define scripts
        $xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
        $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.ui.js');
        $xoTheme->addScript('modules/system/js/admin.js');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_TOINSTALL);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#install');
        $xoBreadCrumb->addTips(_AM_SYSTEM_MODULES_TIPS);
        $xoBreadCrumb->render();
        $toinstall_mods = [];
        foreach ($installableModules as $i => $module) {
            $toinstall_mods[$i]['name']          = htmlspecialchars($module->getInfo('name'), ENT_QUOTES | ENT_HTML5);
            $toinstall_mods[$i]['dirname']       = htmlspecialchars((string) $module->getInfo('dirname'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $toinstall_mods[$i]['image']         = htmlspecialchars((string) $module->getInfo('image'), ENT_QUOTES | ENT_HTML5);
            $toinstall_mods[$i]['version']       = htmlspecialchars((string) $module->getInfo('version'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $toinstall_mods[$i]['release']       = SystemModuleReleases::forModule($module);
            $toinstall_mods[$i]['author']        = htmlspecialchars((string) $module->getInfo('author'), ENT_QUOTES | ENT_HTML5);
            $toinstall_mods[$i]['credits']       = htmlspecialchars((string) $module->getInfo('credits'), ENT_QUOTES | ENT_HTML5);
            $toinstall_mods[$i]['license']       = htmlspecialchars((string) $module->getInfo('license'), ENT_QUOTES | ENT_HTML5);
            $toinstall_mods[$i]['description']   = htmlspecialchars((string) $module->getInfo('description'), ENT_QUOTES | ENT_HTML5);
            $toinstall_mods[$i]['mid']           = $i; // Use only for display popup
        }
        $xoopsTpl->assign('toinstall_mods', $toinstall_mods);
        $xoopsTpl->assign('mods_popup', $toinstall_mods);
        // Call Footer
        xoops_cp_footer();
        //xoops_module_list();
        break;

    case 'confirm':
        // Define main template
        $GLOBALS['xoopsOption']['template_main'] = 'system_modules_confirm.tpl';
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_VALIDATE);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#confirm');
        $xoBreadCrumb->addTips(_AM_SYSTEM_MODULES_CONFIRM_TIPS);
        $xoBreadCrumb->render();
        $errorMessage = [];
        if (!is_writable(XOOPS_CACHE_PATH . '/')) {
            $errorMessage[] = sprintf(_MUSTWABLE, '<strong>' . XOOPS_CACHE_PATH . '/</strong>');
        }
        if (count($errorMessage) > 0) {
            // Display Error
            xoops_error($errorMessage);
            // Call Footer
            xoops_cp_footer();
            exit();
        }
        $i           = 0;
        $modifs_mods = [];
        $module      = Request::getArray('module', [], 'POST');
        foreach ($module as $mid) {
            $mid                          = (int) $mid;
            $newname[$mid]                = trim((string) \Xmf\FilterInput::clean($newname[$mid], 'STRING'));
            $modifs_mods[$i]['mid']       = $mid;
            $modifs_mods[$i]['oldname']   = htmlspecialchars($oldname[$mid], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $modifs_mods[$i]['newname']   = htmlspecialchars(trim($newname[$mid]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            ++$i;
        }
        $xoopsTpl->assign('modifs_mods', $modifs_mods);
        $xoopsTpl->assign('input_security', $GLOBALS['xoopsSecurity']->getTokenHTML());
        // Call Footer
        xoops_cp_footer();
        break;

    case 'submit':
        $ret    = [];
        $write  = false;
        $module = Request::getArray('module', [], 'POST');
        foreach ($module as $mid) {
            $newname[$mid] = trim((string) \Xmf\FilterInput::clean($newname[$mid], 'STRING'));
            if ($oldname[$mid] != $newname[$mid]) {
                $ret[] = xoops_module_change($mid, $newname[$mid]);
                $write = true;
            }
        }
        if ($write) {
            // Flush cache files for cpanel GUIs
            xoops_load('cpanel', 'system');
            XoopsSystemCpanel::flush();
        }

        //Set active modules in cache folder
        xoops_setActiveModules();
        // Define main template
        $GLOBALS['xoopsOption']['template_main'] = 'system_modules_confirm.tpl';
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_SUBMITRES);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#submit');
        $xoBreadCrumb->render();
        if (count($ret) > 0) {
            $xoopsTpl->assign('result', $ret);
        }
        // Call Footer
        xoops_cp_footer();
        break;

    case 'install':
        $module = Request::getString('module', '');
        // Get module handler
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $mod            = $module_handler->create();
        $mod->loadInfoAsVar($module);
        $msgs = '';
        // Construct message
        if (is_string($mod->getInfo('image')) && trim($mod->getInfo('image')) != '') {
            $msgs = '<img src="' . XOOPS_URL . '/modules/' . htmlspecialchars((string) $mod->getVar('dirname', 'n'), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '/' . htmlspecialchars(trim($mod->getInfo('image')), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" alt="" />';
        }
        $msgs .= '<br><span style="font-size:smaller;">' . $mod->getVar('name', 's') . '</span><br><br>' . xoops_module_requirements_warning($mod) . _AM_SYSTEM_MODULES_RUSUREINS;
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_INSTALL);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#install');
        $xoBreadCrumb->render();
        // Display question message
        xoops_confirm(['module' => $module, 'op' => 'install_ok', 'fct' => 'modulesadmin'], 'admin.php', $msgs, _AM_SYSTEM_MODULES_INSTALL);
        // Call Footer
        xoops_cp_footer();
        break;

    case 'install_ok':
        $module     = trim(Request::getString('module', '', 'POST'));
        $moduleDirs = XoopsLists::getModulesList();
        if (!in_array($module, $moduleDirs, true)) {
            redirect_header('admin.php?fct=modulesadmin', 3, sprintf(_AM_SYSTEM_MODULES_FAILINS, $module));
        }
        $ret   = [];
        $ret[] = xoops_module_install($module);
        // Flush cache files for cpanel GUIs
        xoops_load('cpanel', 'system');
        XoopsSystemCpanel::flush();
        //Set active modules in cache folder
        xoops_setActiveModules();
        // Define main template
        $GLOBALS['xoopsOption']['template_main'] = 'system_header.tpl';
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_INSTALL);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#install');
        $xoBreadCrumb->render();
        if (count($ret) > 0) {
            foreach ($ret as $msg) {
                if ($msg != '') {
                    echo $msg;
                }
            }
        }
        xoops_module_delayed_clean_cache();
        // Call Footer
        xoops_cp_footer();
        break;

    case 'uninstall':
        $module = Request::getString('module', '');
        $msgs = '';
        // Get module handler
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $mod            = $module_handler->getByDirname($module);
        if (!is_object($mod)) {
            redirect_header('admin.php?fct=modulesadmin', 3, sprintf(_AM_SYSTEM_MODULES_DELETE_ERROR, $module));
        }
        // Construct message
        if (is_string($mod->getInfo('image')) && trim($mod->getInfo('image')) != '') {
            $msgs = '<img src="' . XOOPS_URL . '/modules/' . htmlspecialchars((string) $mod->getVar('dirname', 'n'), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '/' . htmlspecialchars(trim($mod->getInfo('image')), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" alt="" />';
        }
        $msgs .= '<br><span style="font-size:smaller;">' . $mod->name('s') . '</span><br><br>' . _AM_SYSTEM_MODULES_RUSUREUNINS;
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_UNINSTALL);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#delete');
        $xoBreadCrumb->render();
        // Display Question
        xoops_confirm(['module' => $module, 'op' => 'uninstall_ok', 'fct' => 'modulesadmin'], 'admin.php', $msgs, _AM_SYSTEM_MODULES_UNINSTALL);
        // Call Footer
        xoops_cp_footer();
        break;

    case 'uninstall_ok':
        $module = trim(Request::getString('module', '', 'POST'));
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        if (!is_object($module_handler->getByDirname($module))) {
            redirect_header('admin.php?fct=modulesadmin', 3, sprintf(_AM_SYSTEM_MODULES_DELETE_ERROR, $module));
        }
        $ret   = [];
        $ret[] = xoops_module_uninstall($module);
        // Flush cache files for cpanel GUIs
        xoops_load('cpanel', 'system');
        XoopsSystemCpanel::flush();
        //Set active modules in cache folder
        xoops_setActiveModules();
        // Define main template
        $GLOBALS['xoopsOption']['template_main'] = 'system_header.tpl';
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_UNINSTALL);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#delete');
        $xoBreadCrumb->render();
        if (count($ret) > 0) {
            foreach ($ret as $msg) {
                if ($msg != '') {
                    echo $msg;
                }
            }
        }
        xoops_module_delayed_clean_cache();
        // Call Footer
        xoops_cp_footer();
        break;

    case 'update':
        $module = Request::getString('module', '');
        // Get module handler
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $mod            = $module_handler->getByDirname($module);
        if (!is_object($mod)) {
            redirect_header('admin.php?fct=modulesadmin', 3, sprintf(_AM_SYSTEM_MODULES_UPDATE_ERROR, $module));
        }
        $msgs = '';
        // Construct message
        if (is_string($mod->getInfo('image')) && trim($mod->getInfo('image')) != '') {
            $msgs = '<img src="' . XOOPS_URL . '/modules/' . htmlspecialchars((string) $mod->getVar('dirname', 'n'), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '/' . htmlspecialchars(trim($mod->getInfo('image')), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" alt="" />';
        }
        $msgs .= '<br><span style="font-size:smaller;">' . $mod->getVar('name', 's') . '</span><br><br>' . xoops_module_requirements_warning($mod) . _AM_SYSTEM_MODULES_RUSUREUPD;
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_UPDATE);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#update');
        $xoBreadCrumb->render();
        // Display message
        xoops_confirm(['module' => $module, 'op' => 'update_ok', 'fct' => 'modulesadmin'], 'admin.php', $msgs, _AM_SYSTEM_MODULES_UPDATE);
        // Call Footer
        xoops_cp_footer();
        break;

    case 'update_ok':
        $module = trim(Request::getString('module', '', 'POST'));
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        if (!is_object($module_handler->getByDirname($module))) {
            redirect_header('admin.php?fct=modulesadmin', 3, sprintf(_AM_SYSTEM_MODULES_UPDATE_ERROR, $module));
        }
        $ret   = [];
        $ret[] = xoops_module_update($module);
        // Flush cache files for cpanel GUIs
        xoops_load('cpanel', 'system');
        XoopsSystemCpanel::flush();
        //Set active modules in cache folder
        xoops_setActiveModules();
        // Define main template
        $GLOBALS['xoopsOption']['template_main'] = 'system_header.tpl';
        // Call Header
        xoops_cp_header();
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_MODULES_UPDATE);
        $xoBreadCrumb->addHelp(system_adminVersion('modulesadmin', 'help') . '#update');
        $xoBreadCrumb->render();
        if (count($ret) > 0) {
            foreach ($ret as $msg) {
                if ($msg != '') {
                    echo $msg;
                }
            }
        }
        xoops_module_delayed_clean_cache();
        // Call Footer
        xoops_cp_footer();
        break;
}
