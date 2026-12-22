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

require_once dirname(__DIR__, 2) . '/include/language_label.php';

// Check users rights
if (!is_object($xoopsUser) || !is_object($xoopsModule) || !$xoopsUser->isAdmin($xoopsModule->getVar('mid'))) {
    exit(_NOPERM);
}

// POST config values are fetched on-demand in the 'save' handler using Request::getVar()
// Get Action type
$op = Request::hasVar('op', 'POST') ? Request::getString('op', 'list', 'POST') : Request::getString('op', 'list', 'GET');
// Setting type
$confcat_id = Request::getInt('confcat_id', 0, 'GET');

// Define main template
$GLOBALS['xoopsOption']['template_main'] = 'system_preferences.tpl';
// Call Header
xoops_cp_header();

// Configuration option labels may use stable editor language keys.
// Load the active editor catalogs even when the editor metadata cache is warm.
xoops_load('xoopseditorhandler');
XoopsEditorHandler::getInstance()->getList();

require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
$resolveOptionLabel = static function ($option, string $dirname = ''): string {
    return XoopsLabelResolver::resolveFormatted(
        (string) $option->getVar('confop_name', 'n'),
        $dirname,
        's',
    );
};

// Define Stylesheet
$xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
// Define scripts
$xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
$xoTheme->addScript('modules/system/js/admin.js');

// Define Breadcrumb and tips
$xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
if ('list' === $op) {
    $xoBreadCrumb->addLink(_AM_SYSTEM_PREFERENCES_NAV_MAIN);
} else {
    $xoBreadCrumb->addLink(_AM_SYSTEM_PREFERENCES_NAV_MAIN, system_adminVersion('preferences', 'adminpath'));
}

//Display part
switch ($op) {
    case 'show':
        if (empty($confcat_id)) {
            $confcat_id = 1;
        }
        $confcat_handler = xoops_getHandler('configcategory');
        $confcat         = $confcat_handler->get($confcat_id);
        if (!is_object($confcat)) {
            redirect_header('admin.php?fct=preferences', 1);
        }
        $confcatName  = (string) $confcat->getVar('confcat_name');
        $confcatTitle = system_language_label($confcatName) ?? htmlspecialchars($confcatName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $xoBreadCrumb->addLink($confcatTitle);
        $xoBreadCrumb->addHelp(system_adminVersion('preferences', 'help'));
        $xoBreadCrumb->render();
        $xoopsTpl->assign('breadcrumb', 1);

        $form           = new XoopsThemeForm($confcatTitle, 'pref_form', 'admin.php?fct=preferences', 'post', true);
        /** @var XoopsConfigHandler $config_handler */
        $config_handler = xoops_getHandler('config');
        $criteria       = new CriteriaCompo();
        $criteria->add(new Criteria('conf_modid', 0));
        $criteria->add(new Criteria('conf_catid', $confcat_id));
        $config    = $config_handler->getConfigs($criteria);
        $confcount = count($config);
        for ($i = 0; $i < $confcount; ++$i) {
            $titleKey = (string) $config[$i]->getVar('conf_title');
            $descKey  = (string) $config[$i]->getVar('conf_desc');
            $title    = system_language_label($titleKey) ?? $titleKey;
            $desc     = $descKey !== '' ? (system_language_label($descKey) ?? $descKey) : '';

            switch ($config[$i]->getVar('conf_formtype')) {

                case 'textarea':
                    $myts = \MyTextSanitizer::getInstance();
                    if ($config[$i]->getVar('conf_valuetype') === 'array') {
                        // this is exceptional. Only when value type is an array, need a smarter way for this
                        $ele = ($config[$i]->getVar('conf_value') != '') ? new XoopsFormTextArea($title, $config[$i]->getVar('conf_name'), $myts->htmlSpecialChars(implode('|', $config[$i]->getConfValueForOutput())), 5, 50) : new XoopsFormTextArea($title, $config[$i]->getVar('conf_name'), '', 5, 50);
                    } else {
                        $ele = new XoopsFormTextArea($title, $config[$i]->getVar('conf_name'), $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()), 5, 50);
                    }
                    break;

                case 'select':
                    $ele     = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    $options = $config_handler->getConfigOptions(new Criteria('conf_id', $config[$i]->getVar('conf_id')));
                    $opcount = count($options);
                    for ($j = 0; $j < $opcount; ++$j) {
                        $optval = system_language_label($options[$j]->getVar('confop_value')) ?? $options[$j]->getVar('confop_value');
                        $optkey = $resolveOptionLabel($options[$j], 'system');
                        $ele->addOption($optval, $optkey);
                    }
                    break;

                case 'select_multi':
                    $ele     = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput(), 5, true);
                    $options = $config_handler->getConfigOptions(new Criteria('conf_id', $config[$i]->getVar('conf_id')));
                    $opcount = count($options);
                    for ($j = 0; $j < $opcount; ++$j) {
                        $optval = system_language_label($options[$j]->getVar('confop_value')) ?? $options[$j]->getVar('confop_value');
                        $optkey = $resolveOptionLabel($options[$j], 'system');
                        $ele->addOption($optval, $optkey);
                    }
                    break;

                case 'yesno':
                    $ele = new XoopsFormRadioYN($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput(), _YES, _NO);
                    break;

                case 'theme':
                case 'theme_multi':
                    $ele = ($config[$i]->getVar('conf_formtype') !== 'theme_multi') ? new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput()) : new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput(), 5, true);
                    require_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
                    $dirlist = XoopsLists::getThemesList();
                    if (!empty($dirlist)) {
                        asort($dirlist);
                        $ele->addOptionArray($dirlist);
                    }
                    $valueForOutput = $config[$i]->getConfValueForOutput();
                    $form->addElement(new XoopsFormHidden('_old_theme', (is_array($valueForOutput) ? $valueForOutput[0] : $valueForOutput)));
                    break;

                case 'tplset':
                    $ele            = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    $tplset_handler = xoops_getHandler('tplset');
                    $tplsetlist     = $tplset_handler->getList();
                    asort($tplsetlist);
                    foreach ($tplsetlist as $key => $name) {
                        $ele->addOption($key, $name);
                    }
                    // old theme value is used to determine whether to update cache or not. kind of dirty way
                    $form->addElement(new XoopsFormHidden('_old_theme', $config[$i]->getConfValueForOutput()));
                    break;

                case 'cpanel':
                    $ele = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    xoops_load('cpanel', 'system');
                    $list = XoopsSystemCpanel::getGuis();
                    $ele->addOptionArray($list);
                    break;

                case 'timezone':
                    $ele = new XoopsFormSelectTimezone($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    break;

                case 'language':
                    $ele = new XoopsFormSelectLang($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    break;

                case 'startpage':
                    $ele            = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    $module_handler = xoops_getHandler('module');
                    $criteria       = new CriteriaCompo(new Criteria('hasmain', 1));
                    $criteria->add(new Criteria('isactive', 1));
                    $moduleslist       = $module_handler->getList($criteria, true);
                    $moduleslist['--'] = _MD_AM_NONE;
                    $ele->addOptionArray($moduleslist);
                    break;

                case 'group':
                    $ele = new XoopsFormSelectGroup($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 1, false);
                    break;

                case 'group_multi':
                    $ele = new XoopsFormSelectGroup($title, $config[$i]->getVar('conf_name'), true, $config[$i]->getConfValueForOutput(), 5, true);
                    break;

                    // RMV-NOTIFY - added 'user' and 'user_multi'
                case 'user':
                    $ele = new XoopsFormSelectUser($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 1, false);
                    break;

                case 'user_multi':
                    $ele = new XoopsFormSelectUser($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 5, true);
                    break;

                case 'module_cache':
                    $module_handler = xoops_getHandler('module');
                    $modules        = $module_handler->getObjects(new Criteria('hasmain', 1), true);
                    $currrent_val   = $config[$i]->getConfValueForOutput();
                    $cache_options  = [
                        '0'      => _NOCACHE,
                        '30'     => sprintf(_SECONDS, 30),
                        '60'     => _MINUTE,
                        '300'    => sprintf(_MINUTES, 5),
                        '1800'   => sprintf(_MINUTES, 30),
                        '3600'   => _HOUR,
                        '18000'  => sprintf(_HOURS, 5),
                        '86400'  => _DAY,
                        '259200' => sprintf(_DAYS, 3),
                        '604800' => _WEEK,
                    ];
                    if (count($modules) > 0) {
                        $ele = new XoopsFormElementTray($title, '<br>');
                        foreach (array_keys($modules) as $mid) {
                            $c_val   = isset($currrent_val[$mid]) ? (int) $currrent_val[$mid] : null;
                            $selform = new XoopsFormSelect($modules[$mid]->name(), $config[$i]->getVar('conf_name') . "[$mid]", $c_val);
                            $selform->addOptionArray($cache_options);
                            $ele->addElement($selform);
                            unset($selform);
                        }
                    } else {
                        $ele = new XoopsFormLabel($title, _MD_AM_NOMODULE);
                    }
                    break;

                case 'site_cache':
                    $ele = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    $ele->addOptionArray(
                        [
                            '0'      => _NOCACHE,
                            '30'     => sprintf(_SECONDS, 30),
                            '60'     => _MINUTE,
                            '300'    => sprintf(_MINUTES, 5),
                            '1800'   => sprintf(_MINUTES, 30),
                            '3600'   => _HOUR,
                            '18000'  => sprintf(_HOURS, 5),
                            '86400'  => _DAY,
                            '259200' => sprintf(_DAYS, 3),
                            '604800' => _WEEK,
                        ],
                    );
                    break;

                case 'password':
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormPassword($title, $config[$i]->getVar('conf_name'), 50, 255, $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'color':
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormColorPicker($title, $config[$i]->getVar('conf_name'), $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'hidden':
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormHidden($config[$i]->getVar('conf_name'), $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'textbox':
                default:
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormText($title, $config[$i]->getVar('conf_name'), 50, 255, $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

            }
            $hidden = new XoopsFormHidden('conf_ids[]', $config[$i]->getVar('conf_id'));
            $ele->setDescription($desc);
            $form->addElement($ele);
            $form->addElement($hidden);
            unset($ele, $hidden);
        }
        $form->addElement(new XoopsFormHidden('op', 'save'));
        $form->addElement(new XoopsFormButton('', 'button', _GO, 'submit'));
        $form->display();
        break;

    case 'showmod':

        /** @var XoopsConfigHandler $config_handler */
        $config_handler = xoops_getHandler('config');
        $mod            = Request::hasVar('mod', 'POST') ? Request::getInt('mod', 0, 'POST') : Request::getInt('mod', 0, 'GET');
        if ($mod <= 0) {
            header('Location: admin.php?fct=preferences');
            exit();
        }
        $config = $config_handler->getConfigs(new Criteria('conf_modid', $mod));
        $count  = count($config);
        if ($count < 1) {
            redirect_header('admin.php?fct=preferences', 1);
        }
        include_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
        $form           = new XoopsThemeForm(_MD_AM_MODCONFIG, 'pref_form', 'admin.php?fct=preferences', 'post', true);
        $module_handler = xoops_getHandler('module');
        $module         = $module_handler->get($mod);

        xoops_loadLanguage('modinfo', $module->getVar('dirname'));

        // if it has comments feature, need comment lang file
        if ($module->getVar('hascomments') == 1) {
            xoops_loadLanguage('comment');
        }
        // RMV-NOTIFY
        // if it has notification feature, need notification lang file
        if ($module->getVar('hasnotification') == 1) {
            xoops_loadLanguage('notification');
        }

        $modname = $module->name();
        $redirect_url = Request::hasVar('redirect', 'POST') ? Request::getString('redirect', '', 'POST') : Request::getString('redirect', '', 'GET');
        if (!empty($redirect_url)) {
            $myts = \MyTextSanitizer::getInstance();
            $form->addElement(new XoopsFormHidden('redirect', $myts->htmlSpecialChars($redirect_url)));
        } elseif ($module->getInfo('adminindex')) {
            $form->addElement(new XoopsFormHidden('redirect', XOOPS_URL . '/modules/' . $module->getVar('dirname') . '/' . $module->getInfo('adminindex')));
        }
        for ($i = 0; $i < $count; ++$i) {
            $titleKey    = (string) $config[$i]->getVar('conf_title');
            $descKey     = (string) $config[$i]->getVar('conf_desc');
            $title       = system_language_label($titleKey) ?? $titleKey;
            $description = $descKey !== '' ? (system_language_label($descKey) ?? htmlspecialchars($descKey, ENT_QUOTES, 'UTF-8')) : '';
            switch ($config[$i]->getVar('conf_formtype')) {

                case 'textarea':
                    $myts = \MyTextSanitizer::getInstance();
                    if ($config[$i]->getVar('conf_valuetype') === 'array') {
                        // this is exceptional. Only when value type is an array, need a smarter way for this
                        $ele = ($config[$i]->getVar('conf_value') != '') ? new XoopsFormTextArea($title, $config[$i]->getVar('conf_name'), $myts->htmlSpecialChars(implode('|', $config[$i]->getConfValueForOutput())), 5, 50) : new XoopsFormTextArea($title, $config[$i]->getVar('conf_name'), '', 5, 50);
                    } else {
                        $ele = new XoopsFormTextArea($title, $config[$i]->getVar('conf_name'), $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()), 5, 50);
                    }
                    break;

                case 'select':
                    $ele     = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    $options = $config_handler->getConfigOptions(new Criteria('conf_id', $config[$i]->getVar('conf_id')));
                    $opcount = count($options);
                    for ($j = 0; $j < $opcount; ++$j) {
                        $optval = system_language_label($options[$j]->getVar('confop_value')) ?? $options[$j]->getVar('confop_value');
                        $optkey = $resolveOptionLabel($options[$j], (string) $module->getVar('dirname', 'n'));
                        $ele->addOption($optval, $optkey);
                    }
                    break;

                case 'select_multi':
                    $ele     = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput(), 5, true);
                    $options = $config_handler->getConfigOptions(new Criteria('conf_id', $config[$i]->getVar('conf_id')));
                    $opcount = count($options);
                    for ($j = 0; $j < $opcount; ++$j) {
                        $optval = system_language_label($options[$j]->getVar('confop_value')) ?? $options[$j]->getVar('confop_value');
                        $optkey = $resolveOptionLabel($options[$j], (string) $module->getVar('dirname', 'n'));
                        $ele->addOption($optval, $optkey);
                    }
                    break;

                case 'yesno':
                    $ele = new XoopsFormRadioYN($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput(), _YES, _NO);
                    break;

                case 'language':
                    // Installed UI language folders, shown with flags (same widget as site preferences).
                    $ele = new XoopsFormSelectLang($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    break;

                case 'theme':
                    // Per-module theme: '' keeps the site theme on this module's pages.
                    require_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
                    $ele     = new XoopsFormSelect($title, $config[$i]->getVar('conf_name'), $config[$i]->getConfValueForOutput());
                    $dirlist = XoopsLists::getThemesList();
                    asort($dirlist);
                    $ele->addOptionArray(['' => _MD_AM_MODULE_THEME_SITE] + $dirlist);
                    break;

                case 'group':
                    include_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
                    $ele = new XoopsFormSelectGroup($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 1, false);
                    break;

                case 'group_multi':
                    include_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
                    $ele = new XoopsFormSelectGroup($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 5, true);
                    break;

                    // RMV-NOTIFY: added 'user' and 'user_multi'
                case 'user':
                    include_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
                    $ele = new XoopsFormSelectUser($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 1, false);
                    break;

                case 'user_multi':
                    include_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
                    $ele = new XoopsFormSelectUser($title, $config[$i]->getVar('conf_name'), false, $config[$i]->getConfValueForOutput(), 5, true);
                    break;

                case 'password':
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormPassword($title, $config[$i]->getVar('conf_name'), 50, 255, $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'color':
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormColorPicker($title, $config[$i]->getVar('conf_name'), $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'hidden':
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormHidden($config[$i]->getVar('conf_name'), $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'line_break':
                    $myts = \MyTextSanitizer::getInstance();
                    $form->insertBreak('<div style="text-align:center">' . $title . '</div>', $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

                case 'textbox':
                default:
                    $myts = \MyTextSanitizer::getInstance();
                    $ele  = new XoopsFormText($title, $config[$i]->getVar('conf_name'), 50, 255, $myts->htmlSpecialChars($config[$i]->getConfValueForOutput()));
                    break;

            }
            if (isset($ele)) {
                $ele->setDescription($description);
                $form->addElement($ele);
            }
            $hidden = new XoopsFormHidden('conf_ids[]', $config[$i]->getVar('conf_id'));
            $form->addElement($hidden);
            unset($ele, $hidden);
        }
        $form->addElement(new XoopsFormHidden('op', 'save'));
        $form->addElement(new XoopsFormButton('', 'button', _GO, 'submit'));
        if ($module->getVar('dirname', 'n') === 'system') {
            // Define Breadcrumb
            $xoBreadCrumb->addLink(_AM_SYSTEM_PREFERENCES_SETTINGS);
            $xoBreadCrumb->render();
            $xoopsTpl->assign('breadcrumb', 1);
        } else {
            if ($module->getInfo('adminindex')) {
                echo '<a href="' . XOOPS_URL . '/modules/' . htmlspecialchars((string) $module->getVar('dirname'), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '/' . htmlspecialchars((string) $module->getInfo('adminindex'), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">' . $module->getVar('name') . '</a>&nbsp;<span style="font-weight:bold;">&raquo;</span>&nbsp;' . _PREFERENCES . '<br><br>';
            } else {
                echo $module->name('s') . '&nbsp;<span style="font-weight:bold;">&raquo;</span>&nbsp;' . _PREFERENCES . '<br><br>';
            }
        }
        $form->display();
        break;

    case 'save':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('admin.php?fct=preferences', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        $conf_ids = Request::getArray('conf_ids', [], 'POST');
        $redirect = Request::getString('redirect', '', 'POST');
        $count            = count($conf_ids);
        $theme_updated    = false;
        $startmod_updated = false;
        $lang_updated     = false;
        if ($count > 0) {
            for ($i = 0; $i < $count; ++$i) {
                $config    = $config_handler->getConfig($conf_ids[$i]);
                $confName  = $config->getVar('conf_name');
                $formType  = $config->getVar('conf_formtype');
                $oldValue  = (string) $config->getVar('conf_value', 'n');
                // For multi-select form types, when nothing is selected the key
                // is absent from POST.  Request::getVar() would then fall back
                // to the old value, silently preserving the previous selection.
                // Detect this and explicitly set an empty array instead.
                $multiFormTypes = ['select_multi', 'group_multi', 'user_multi', 'theme_multi'];
                if (in_array($formType, $multiFormTypes, true) && !Request::hasVar($confName, 'POST')) {
                    $new_value = [];
                } else {
                    $new_value = Request::getVar($confName, $oldValue, 'POST');
                }
                // The form shows a stored language key as its translation; submitting that text unchanged keeps the key.
                if (is_string($new_value)) {
                    $new_value = XoopsLabelResolver::keepKey($oldValue, $new_value);
                }
                if (is_array($new_value) || (string) $new_value !== $oldValue) {
                    // if language has been changed
                    if (!$lang_updated && $config->getVar('conf_catid') == XOOPS_CONF && $config->getVar('conf_name') === 'language') {
                        $xoopsConfig['language'] = $new_value;
                        $lang_updated            = true;
                    }

                    // if default theme has been changed
                    if (!$theme_updated && $config->getVar('conf_catid') == XOOPS_CONF && $config->getVar('conf_name') === 'theme_set') {
                        /** @var XoopsMemberHandler $member_handler */
                        $member_handler = xoops_getHandler('member');
                        $member_handler->updateUsersByField('theme', $new_value);
                        $theme_updated = true;
                    }

                    // add read permission for the start module to all groups
                    if (!$startmod_updated && $new_value != '--' && $config->getVar('conf_catid') == XOOPS_CONF && $config->getVar('conf_name') === 'startpage') {
                        /** @var XoopsMemberHandler $member_handler */
                        $member_handler     = xoops_getHandler('member');
                        $groups             = $member_handler->getGroupList();
                        /** @var XoopsGroupPermHandler $moduleperm_handler */
                        $moduleperm_handler = xoops_getHandler('groupperm');
                        $module_handler     = xoops_getHandler('module');
                        $module             = $module_handler->getByDirname($new_value);
                        foreach ($groups as $groupid => $groupname) {
                            if (!$moduleperm_handler->checkRight('module_read', $module->getVar('mid'), $groupid)) {
                                $moduleperm_handler->addRight('module_read', $module->getVar('mid'), $groupid);
                            }
                        }
                        $startmod_updated = true;
                    }

                    $config->setConfValueForInput($new_value);
                    $config_handler->insertConfig($config);
                }
                unset($new_value);
            }
        }

        // Set session cookie when use_mysession is just enabled
        $new_use_mysession  = Request::getInt('use_mysession', 0, 'POST');
        $new_session_name   = Request::getString('session_name', '', 'POST');
        $new_session_expire = Request::getInt('session_expire', 0, 'POST');
        if (!empty($new_use_mysession) && $xoopsConfig['use_mysession'] == 0 && $new_session_name !== '' && $new_session_expire > 0) {
            // Secure as the session handler set it for the session cookie (the
            // protocol, or forced on by session_cookie_secure / SameSite=None),
            // or as session_cookie_secure is saved in this same request (the
            // handler read the old value); null leaves it to the protocol.
            // HttpOnly on.
            $sessionSecure = (Request::getInt('session_cookie_secure', 0, 'POST') === 1 || session_get_cookie_params()['secure']) ? true : null;
            // SameSite likewise: as saved in this request, else as the handler applied it.
            $sessionSameSite = Request::getString('session_cookie_samesite', '', 'POST');
            if (!in_array($sessionSameSite, ['Lax', 'Strict', 'None'], true)) {
                $sessionSameSite = (string) (session_get_cookie_params()['samesite'] ?? '');
                $sessionSameSite = in_array($sessionSameSite, ['Lax', 'Strict', 'None'], true) ? $sessionSameSite : 'Lax';
            }
            if ('None' === $sessionSameSite) {
                $sessionSecure = true; // browsers drop SameSite=None without Secure
            }
            xoops_setcookie($new_session_name, session_id(), time() + (60 * $new_session_expire), '/', XOOPS_COOKIE_DOMAIN, $sessionSecure, true, $sessionSameSite);
        }

        // Clean cached files, may take long time
        // User register_shutdown_function to keep running after connection closes so that cleaning cached files can be finished
        // Cache management should be performed on a separate page
        require_once XOOPS_ROOT_PATH . '/modules/system/class/maintenance.php';
        $maintenance = new SystemMaintenance();
        $options     = [1, 2, 3]; // smarty_cache and Smarty_compile
        register_shutdown_function([&$maintenance, 'CleanCache'], $options);

        if ($lang_updated) {
            // Flush cache files for cpanel GUIs
            xoops_load('cpanel', 'system');
            XoopsSystemCpanel::flush();
        }

        if (isset($redirect) && $redirect != '') {
            redirect_header($redirect, 2, _AM_SYSTEM_DBUPDATED);
        } else {
            redirect_header('admin.php?fct=preferences', 2, _AM_SYSTEM_DBUPDATED);
        }
        break;

    default:
        // Display setting cats
        $xoBreadCrumb->addTips(_AM_SYSTEM_PREFERENCES_NAV_TIPS);
        $xoBreadCrumb->addHelp(system_adminVersion('preferences', 'help'));
        $xoBreadCrumb->render();

        $confcat_handler = xoops_getHandler('configcategory');
        $confcats        = $confcat_handler->getObjects();
        $image           = system_adminVersion('preferences', 'configcat');
        $count_prefs     = 1;
        $nbcolonnes_pref = 5;
        foreach (array_keys($confcats) as $i) {
            $preferences['id']    = $confcats[$i]->getVar('confcat_id');
            $preferences['image'] = system_AdminIcons('xoops/' . $image[$i]);
            $confcatName          = (string) $confcats[$i]->getVar('confcat_name');
            $preferences['name']  = system_language_label($confcatName) ?? htmlspecialchars($confcatName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            ++$count_prefs;
            $preferences['newline'] = ($count_prefs % $nbcolonnes_pref == 1);// ? true : false;
            $xoopsTpl->assign('newline', $preferences['newline']);

            $xoopsTpl->append('preferences', $preferences);
            unset($preferences);
        }
        $xoopsTpl->assign('menu', 1);
        $xoopsTpl->assign('breadcrumb', 1);
        break;
}
// Call Footer
xoops_cp_footer();
