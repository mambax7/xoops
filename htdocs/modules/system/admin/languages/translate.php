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
 * Included by main.php and by modules/system/translate.php, the page of the translators. Both check
 * the rights and create $service.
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
/** @var array<string, string>|null $translateLanguages names by tag that a translator may change; null in the administration */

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
    } elseif (null !== $translateLanguages && !isset($translateLanguages[Request::getString('locale', '', 'POST')])) {
        http_response_code(403);
        $answer['message'] = _NOPERM;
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

$translateTag = Request::getString('translate', '', 'GET');
if (null !== $translateLanguages && '' === $translateTag) {
    $translateTag = (string) array_key_first($translateLanguages);
}
$translateLocale = null === $translateLanguages || isset($translateLanguages[$translateTag]) ? $service->locale($translateTag) : null;
if (null === $translateLocale) {
    redirect_header(null === $translateLanguages ? 'admin.php?fct=languages' : XOOPS_URL . '/', 3, null === $translateLanguages ? _AM_SYSTEM_LANGUAGES_INVALID_INPUT : _NOPERM);
}
$components = $service->translationComponents();
$component  = Request::getString('component', '', 'GET');
$status     = Request::getString('status', '', 'GET');
$search     = trim(Request::getString('search', '', 'GET'));
$file       = Request::getString('file', '', 'GET');
$showTexts  = Request::hasVar('component', 'GET') && isset($components[$component]);
// Texts of this site can be meant for this site only, so the webmaster decides who sends them,
// also for a group that only has the right to System > Languages.
$maySend  = in_array((int) XOOPS_GROUP_ADMIN, array_map('intval', $GLOBALS['xoopsUser']->getGroups()), true)
    || true === $service->translatorsSend();
$showSend = $maySend && Request::hasVar('send', 'GET');

$GLOBALS['xoopsOption']['template_main'] = $showSend ? 'system_languages_send.tpl' : 'system_languages_translate.tpl';
if (null === $translateLanguages) {
    xoops_cp_header();
    $GLOBALS['xoTheme']->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
} else {
    // The page belongs to one user, and its token must not come from a cache.
    $GLOBALS['xoopsConfig']['module_cache'][$GLOBALS['xoopsModule']->getVar('mid')] = 0;
    require_once XOOPS_ROOT_PATH . '/header.php';
    $GLOBALS['xoTheme']->addMeta('meta', 'robots', 'noindex, nofollow');
}
$GLOBALS['xoTheme']->addStylesheet(XOOPS_URL . '/modules/system/css/language-translate.css');
$GLOBALS['xoTheme']->addScript(XOOPS_URL . '/modules/system/js/' . ($showSend ? 'language-send.js' : 'language-translate.js'));
$translateTitle = sprintf(_AM_SYSTEM_LANGUAGES_TRANSLATE_TITLE, $translateLocale['native_name'] ?: $translateLocale['folder']);
if (null === $translateLanguages) {
    $xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
    $xoBreadCrumb->addLink(_AM_SYSTEM_LANGUAGES, 'admin.php?fct=languages');
    // The breadcrumb prints its titles as they are.
    $xoBreadCrumb->addLink(htmlspecialchars($translateTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    if (!$showSend) {
        $xoBreadCrumb->addTips(_AM_SYSTEM_LANGUAGES_TRANSLATE_TIPS);
    }
    $xoBreadCrumb->render();
} else {
    $GLOBALS['xoopsTpl']->assign('xoops_pagetitle', htmlspecialchars($translateTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
}

$GLOBALS['xoopsTpl']->assign('translate_languages', $translateLanguages);
$GLOBALS['xoopsTpl']->assign('translate_script', null === $translateLanguages ? 'admin.php?fct=languages&' : 'translate.php?');
$GLOBALS['xoopsTpl']->assign('translate_locale', $translateLocale);
$GLOBALS['xoopsTpl']->assign('translate_may_send', $maySend);
$GLOBALS['xoopsTpl']->assign('translate_components', $components);
$GLOBALS['xoopsTpl']->assign('translate_component', $component);
$GLOBALS['xoopsTpl']->assign('translate_show_texts', $showTexts);
$GLOBALS['xoopsTpl']->assign('translate_status_labels', [
    XoopsLanguageStatus::MISSING    => _AM_SYSTEM_LANGUAGES_TRANSLATE_MISSING,
    XoopsLanguageStatus::OUTDATED   => _AM_SYSTEM_LANGUAGES_TRANSLATE_OUTDATED,
    XoopsLanguageStatus::TRANSLATED => _AM_SYSTEM_LANGUAGES_TRANSLATE_TRANSLATED,
]);
if ($showSend) {
    $GLOBALS['xoopsTpl']->assign('send_corrections', $service->corrections($translateLocale['tag']));
    $GLOBALS['xoopsTpl']->assign('send_repository', $service->correctionsRepository($translateLocale['folder']));
    $GLOBALS['xoopsTpl']->assign('send_version', LanguageManager::coreVersion());
} elseif ($showTexts) {
    $texts = $service->translationRows($translateLocale['tag'], $component, $file, $status, $search, Request::getInt('page', 1, 'GET'));
    $GLOBALS['xoopsTpl']->assign('translate_texts', $texts);
    $GLOBALS['xoopsTpl']->assign('translate_file', $file);
    $GLOBALS['xoopsTpl']->assign('translate_status', $status);
    $GLOBALS['xoopsTpl']->assign('translate_search', $search);
    $GLOBALS['xoopsTpl']->assign('translate_query', http_build_query([
        'translate' => $translateLocale['tag'], 'component' => $component,
        'file' => $file, 'status' => $status, 'search' => $search,
    ]));
    $GLOBALS['xoopsTpl']->assign('translate_token', $GLOBALS['xoopsSecurity']->createToken());
} else {
    $GLOBALS['xoopsTpl']->assign('translate_progress', $service->translationProgress($translateLocale['tag']));
}

if (null === $translateLanguages) {
    xoops_cp_footer();
} else {
    require_once XOOPS_ROOT_PATH . '/footer.php';
}
