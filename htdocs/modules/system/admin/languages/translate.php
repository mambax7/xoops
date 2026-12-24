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
 * System > Languages > Translate: progress of a language, and its texts next to the English ones.
 *
 * Included by main.php, which checks the rights and creates $service.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   system
 * @since     2.8.0
 */

declare(strict_types=1);

use Xmf\Request;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/** @var SystemLanguageAdminService $service */

// One text is saved or reset at a time.
if (Request::hasVar('translation_action', 'POST')) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $GLOBALS['xoopsLogger']->activated = false;
    $answer = ['ok' => false, 'message' => _AM_SYSTEM_LANGUAGES_OPERATION_FAILED];
    $action = Request::getString('translation_action', '', 'POST');
    if (!in_array($action, ['save', 'reset'], true)) {
        http_response_code(400);
        $answer['message'] = _AM_SYSTEM_LANGUAGES_INVALID_ACTION;
    } elseif (!$GLOBALS['xoopsSecurity']->check(false, Request::getString('XOOPS_TOKEN_REQUEST', '', 'POST'))) {
        http_response_code(403);
        $answer['message'] = _AM_SYSTEM_LANGUAGES_CSRF_FAILED;
    } else {
        try {
            $row = $service->saveTranslation([
                'locale'  => Request::getString('locale', '', 'POST'),
                'dirname' => Request::getString('dirname', '', 'POST'),
                'domain'  => Request::getString('domain', '', 'POST'),
                'msg_key' => Request::getString('msg_key', '', 'POST'),
                'value'   => 'save' === $action ? Request::getText('value', '', 'POST') : '',
            ], (int) $GLOBALS['xoopsUser']->getVar('uid'));
            $answer = [
                'ok'       => true,
                'status'   => $row['status'],
                'value'    => $row['replacement'] ?? $row['text'] ?? '',
                'replaced' => null !== $row['replacement'],
                // The page can stay open for hours.
                'token'    => $GLOBALS['xoopsSecurity']->createToken(),
            ];
        } catch (InvalidArgumentException $exception) {
            http_response_code(400);
            $answer['message'] = $exception->getMessage();
        } catch (Throwable $exception) {
            http_response_code(500);
            error_log('Languages admin translation failed: ' . $exception->getMessage());
        }
    }
    echo json_encode($answer, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$translateLocale = $service->locale(Request::getString('translate', '', 'GET'));
if (null === $translateLocale) {
    redirect_header('admin.php?fct=languages', 3, _AM_SYSTEM_LANGUAGES_INVALID_INPUT);
}
$components = $service->translationComponents();
$component  = Request::getString('component', '', 'GET');
$status     = Request::getString('status', '', 'GET');
$search     = trim(Request::getString('search', '', 'GET'));
$file       = Request::getString('file', '', 'GET');
$showTexts  = Request::hasVar('component', 'GET') && isset($components[$component]);

$GLOBALS['xoopsOption']['template_main'] = 'system_languages_translate.tpl';
xoops_cp_header();
$GLOBALS['xoTheme']->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
$GLOBALS['xoTheme']->addScript(XOOPS_URL . '/modules/system/js/language-translate.js');
$xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
$xoBreadCrumb->addLink(_AM_SYSTEM_LANGUAGES, 'admin.php?fct=languages');
// The breadcrumb prints its titles as they are.
$xoBreadCrumb->addLink(htmlspecialchars(sprintf(_AM_SYSTEM_LANGUAGES_TRANSLATE_TITLE, $translateLocale['native_name'] ?: $translateLocale['folder']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
$xoBreadCrumb->addTips(_AM_SYSTEM_LANGUAGES_TRANSLATE_TIPS);
$xoBreadCrumb->render();

$GLOBALS['xoopsTpl']->assign('translate_locale', $translateLocale);
$GLOBALS['xoopsTpl']->assign('translate_components', $components);
$GLOBALS['xoopsTpl']->assign('translate_component', $component);
$GLOBALS['xoopsTpl']->assign('translate_show_texts', $showTexts);
$GLOBALS['xoopsTpl']->assign('translate_status_labels', [
    XoopsLanguageStatus::MISSING    => _AM_SYSTEM_LANGUAGES_TRANSLATE_MISSING,
    XoopsLanguageStatus::OUTDATED   => _AM_SYSTEM_LANGUAGES_TRANSLATE_OUTDATED,
    XoopsLanguageStatus::TRANSLATED => _AM_SYSTEM_LANGUAGES_TRANSLATE_TRANSLATED,
]);
if ($showTexts) {
    $texts = $service->translationRows($translateLocale['tag'], $component, $file, $status, $search, Request::getInt('page', 1, 'GET'));
    $GLOBALS['xoopsTpl']->assign('translate_texts', $texts);
    $GLOBALS['xoopsTpl']->assign('translate_file', $file);
    $GLOBALS['xoopsTpl']->assign('translate_status', $status);
    $GLOBALS['xoopsTpl']->assign('translate_search', $search);
    $GLOBALS['xoopsTpl']->assign('translate_query', http_build_query([
        'fct' => 'languages', 'translate' => $translateLocale['tag'], 'component' => $component,
        'file' => $file, 'status' => $status, 'search' => $search,
    ]));
    $GLOBALS['xoopsTpl']->assign('translate_token', $GLOBALS['xoopsSecurity']->createToken());
} else {
    $GLOBALS['xoopsTpl']->assign('translate_progress', $service->translationProgress($translateLocale['tag']));
}

xoops_cp_footer();
