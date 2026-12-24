<?php

declare(strict_types=1);

use Xmf\Request;
use Xmf\I18n\Xoops\Catalog\OverrideRepository;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

if (!is_object($xoopsUser) || !is_object($xoopsModule)) {
    exit(_NOPERM);
}

$languagesActive = xoops_getModuleOption('active_languages', 'system');
if (false !== $languagesActive && !(bool) $languagesActive) {
    redirect_header('admin.php', 2, _AM_SYSTEM_NOTACTIVE);
}

require_once XOOPS_ROOT_PATH . '/class/language/ValidationResult.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguagePackInfo.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguagePackSecurityPolicy.php';
require_once XOOPS_ROOT_PATH . '/class/language/InstalledLanguagePackDiscovery.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageRemoteClient.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageManifestFetcher.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguagePackArchiveInspector.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguagePackValidator.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguagePackInstaller.php';
require_once XOOPS_ROOT_PATH . '/class/language/LanguageManager.php';
require_once __DIR__ . '/LanguageAdminService.php';

/** @var XoopsMySQLDatabase $xoopsDB */
$service = new SystemLanguageAdminService(
    $xoopsDB,
    new LocaleRegistry($xoopsDB),
    new OverrideRepository($xoopsDB),
    LanguageManager::create(),
    XOOPS_ROOT_PATH,
    XOOPS_VAR_PATH,
);

// The original text for the replacement form. Reads language files only.
if (Request::getInt('original_text', 0, 'GET') === 1) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $GLOBALS['xoopsLogger']->activated = false;
    echo json_encode(['text' => $service->originalText(
        Request::getString('locale', '', 'GET'),
        trim(Request::getString('dirname', '', 'GET')),
        trim(Request::getString('domain', 'main', 'GET')),
        trim(Request::getString('msg_key', '', 'GET')),
    )], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (Request::hasVar('translation_action', 'POST') || (Request::hasVar('translate', 'GET') && !Request::hasVar('op', 'POST'))) {
    require __DIR__ . '/translate.php';

    return;
}

// Each request checks/installs one language; the browser owns the bounded sequential queue.
$corePackAction = Request::getString('core_pack_action', '', 'POST');
if ($corePackAction !== '') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $GLOBALS['xoopsLogger']->activated = false;
    if (!$GLOBALS['xoopsSecurity']->check(false, Request::getString('XOOPS_TOKEN_REQUEST', '', 'POST'))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => _AM_SYSTEM_LANGUAGES_CSRF_FAILED]);
        exit;
    }
    try {
        $language = Request::getString('language', '', 'POST');
        $translationModule = Request::getString('translation_module', '', 'POST');
        $moduleRow = $translationModule !== '' ? $service->moduleLanguagePack($language, $translationModule) : null;
        if ($corePackAction === 'preview') {
            $row = $moduleRow ?? $service->coreLanguagePack($language);
            $row['message'] = match ($row['status']) {
                'installed' => _AM_SYSTEM_LANGUAGES_PACKAGE_CURRENT,
                'unsigned' => _AM_SYSTEM_LANGUAGES_PACKAGE_UNSIGNED,
                'missing' => _AM_SYSTEM_LANGUAGES_PACKAGE_MISSING,
                'incompatible' => _AM_SYSTEM_LANGUAGES_CORE_INCOMPATIBLE,
                'older' => sprintf(_AM_SYSTEM_LANGUAGES_CORE_VERSION_WARNING, $row['target_version'], $row['version']),
                'update' => _AM_SYSTEM_LANGUAGES_CORE_UPDATE,
                default => _AM_SYSTEM_LANGUAGES_PACKAGE_AVAILABLE,
            };
            echo json_encode(['ok' => true, 'row' => $row], JSON_THROW_ON_ERROR);
        } elseif ($corePackAction === 'download' && $translationModule === '' && Request::getInt('confirm', 0, 'POST') === 1) {
            $archive = $service->downloadCoreLanguagePack($language, Request::getString('version', '', 'POST'),
                Request::getInt('accept_incomplete', 0, 'POST') === 1);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $archive['filename'] . '"');
            header('X-Content-Type-Options: nosniff');
            header('Content-Length: ' . strlen($archive['body']));
            echo $archive['body'];
        } elseif ($corePackAction === 'install' && Request::getInt('confirm', 0, 'POST') === 1) {
            $componentId = $translationModule !== '' ? 'module:' . $translationModule : 'core:xoops';
            $result = $service->installComponentPacks($language, [$componentId],
                [$componentId => Request::getString('version', '', 'POST')],
                $translationModule === '' && Request::getInt('accept_incomplete', 0, 'POST') === 1)[0];
            if ($result['ok']) {
                $result['message'] = empty($result['missing']) ? _AM_SYSTEM_LANGUAGES_PACKAGE_DONE
                    : sprintf(_AM_SYSTEM_LANGUAGES_CORE_MISSING_WARNING, count($result['missing']));
                try {
                    $result['installed_revision'] = ($translationModule !== '' ? $service->moduleLanguagePack($language, $translationModule)
                        : $service->coreLanguagePack($language))['installed_revision'];
                } catch (Throwable) {
                    // A receipt display failure must not turn a successful install into a failed result.
                    $result['installed_revision'] = '';
                }
            }
            echo json_encode($result, JSON_THROW_ON_ERROR);
        } else {
            throw new InvalidArgumentException(_AM_SYSTEM_LANGUAGES_INVALID_ACTION);
        }
    } catch (Throwable $exception) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $exception->getMessage()], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

$operations = [
    'sync', 'locale_save', 'locale_flag', 'locale_default', 'locale_enable', 'locale_disable',
    'locale_up', 'locale_down', 'locale_delete', 'override_save',
    'override_delete', 'refresh_index', 'cache_purge',
    'languages_enable', 'languages_disable', 'languages_delete_preview', 'languages_delete',
    'browser_language', 'pack_install', 'pack_remove', 'language_delete', 'component_packs_install', 'relink_apply', 'relink_revert', 'block_labels_apply',
];
$blockError = '';
$labelError = '';
$overrideError = '';
$overrideForm = ['locale' => '', 'dirname' => '', 'domain' => 'main', 'msg_key' => '', 'value' => ''];
$packageResults = [];
$bulkResults = $bulkDeletePreview = [];
$bulkError = '';
// Editing module PHP is reserved for webmasters, not delegated Languages administrators.
$canPrepareBlocks = in_array((int) XOOPS_GROUP_ADMIN, array_map('intval', $xoopsUser->getGroups()), true);
$op = Request::hasVar('op', 'POST') ? Request::getString('op', '', 'POST') : '';
if ('' !== $op) {
    if (!in_array($op, $operations, true)) {
        redirect_header('admin.php?fct=languages', 2, _AM_SYSTEM_LANGUAGES_INVALID_ACTION);
    }
    // Check CSRF before reading any action-specific request value.
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header('admin.php?fct=languages', 3, _AM_SYSTEM_LANGUAGES_CSRF_FAILED);
    }

    try {
        $tag = Request::getString('tag', '', 'POST');
        $message = _AM_SYSTEM_LANGUAGES_UPDATED_OK;
        if (in_array($op, ['pack_install', 'pack_remove', 'language_delete', 'languages_delete', 'component_packs_install', 'relink_apply', 'relink_revert', 'block_labels_apply'], true)
            && 1 !== Request::getInt('confirm', 0, 'POST')) {
            throw new InvalidArgumentException('Explicit confirmation is required.');
        }
        switch ($op) {
            case 'languages_delete_preview':
                $bulkDeletePreview = $service->selectedInstalledLanguages(Request::getArray('folders', [], 'POST'),
                    $service->configuredLanguage());
                break;
            case 'languages_enable':
            case 'languages_disable':
            case 'languages_delete':
                $bulkResults = $service->mutateInstalledLanguages(substr($op, strlen('languages_')),
                    Request::getArray('folders', [], 'POST'), $service->configuredLanguage());
                break;
            case 'locale_flag':
                $service->saveFlag($tag, Request::getString('flag_image', '', 'POST'), Request::getString('folder', '', 'POST'));
                $message = _AM_SYSTEM_LANGUAGES_LOCALE_SAVED;
                break;
            case 'browser_language':
                $service->setBrowserLanguage(1 === Request::getInt('browser_language', 0, 'POST'));
                break;
            case 'cache_purge':
                $service->purgeCaches();
                $message = _AM_SYSTEM_LANGUAGES_CACHE_PURGED;
                break;
            case 'language_delete':
                $backup = $service->deleteInstalledLanguage(Request::getString('folder', '', 'POST'),
                    $service->configuredLanguage());
                $message = sprintf(_AM_SYSTEM_LANGUAGES_FILES_DELETED, htmlspecialchars($backup, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                break;
            case 'component_packs_install':
                $packageResults = $service->installComponentPacks(Request::getString('package_language', '', 'POST'),
                    Request::getArray('package_ids', [], 'POST'), Request::getArray('package_versions', [], 'POST'));
                break;
            case 'block_labels_apply':
                if (!$canPrepareBlocks) {
                    throw new InvalidArgumentException(_NOPERM);
                }
                $result = $service->prepareBlockLabels(Request::getArray('block_ids', [], 'POST'), Request::getArray('block_keys', [], 'POST'));
                $message = sprintf(_AM_SYSTEM_LANGUAGES_BLOCK_RESULT, $result['files'], $result['journal'],
                    $result['applied'], $result['skipped'], $result['database_journal'] ?: '-');
                if ($result['manual'] !== []) {
                    $message .= ' ' . sprintf(_AM_SYSTEM_LANGUAGES_BLOCK_SKIPPED, htmlspecialchars(implode(', ', $result['manual']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }
                break;
            case 'pack_install':
            case 'pack_remove':
                $service->mutatePack($op, Request::getString('folder', '', 'POST'), $service->configuredLanguage());
                break;
            case 'relink_apply':
            case 'relink_revert':
                $result = $service->mutateLabels($op, Request::getArray('ids', [], 'POST'), Request::getString('journal', '', 'POST'), Request::getArray('relink_keys', [], 'POST'));
                $message = sprintf(_AM_SYSTEM_LANGUAGES_RELINK_RESULT, $result['applied'], $result['skipped'], $result['journal']);
                break;
            case 'sync':
                $added = $service->syncInstalled($service->configuredLanguage());
                $message = 0 === $added
                    ? _AM_SYSTEM_LANGUAGES_SYNC_NONE
                    : sprintf(_AM_SYSTEM_LANGUAGES_SYNCED, $added);
                break;
            case 'locale_save':
                $service->saveLocale([
                    'tag'          => Request::getString('tag', '', 'POST'),
                    'folder'       => Request::getString('folder', '', 'POST'),
                    'native_name'  => Request::getString('native_name', '', 'POST'),
                    'english_name' => Request::getString('english_name', '', 'POST'),
                    'direction'    => Request::getString('direction', 'ltr', 'POST'),
                    'fallback_tag' => Request::getString('fallback_tag', '', 'POST'),
                    'is_enabled'   => Request::getInt('is_enabled', 0, 'POST'),
                    'weight'       => Request::getInt('weight', 0, 'POST'),
                    'flag_image'   => Request::getString('flag_image', '', 'POST'),
                ]);
                $message = _AM_SYSTEM_LANGUAGES_LOCALE_SAVED;
                break;
            case 'locale_default':
                $service->setDefault($tag);
                // Switch the acting administrator on the redirected request. Constants
                // already loaded in this response cannot be translated a second time.
                $folder = $service->configuredLanguage();
                $xoopsUser->setVar('user_language', $folder);
                if (!xoops_getHandler('user')->insert($xoopsUser)) {
                    throw new RuntimeException('The site default changed, but the administrator language preference could not be saved.');
                }
                if (!xoops_setcookie('xoops_admin_lang', $folder, time() + 31536000, '/',
                    defined('XOOPS_COOKIE_DOMAIN') ? XOOPS_COOKIE_DOMAIN : '', null, true, 'Lax')) {
                    throw new RuntimeException('The language changed, but the administrator language cookie could not be saved.');
                }
                $message = _AM_SYSTEM_LANGUAGES_DEFAULT_SET;
                break;
            case 'locale_enable':
                $service->setEnabled($tag, true, Request::getString('folder', '', 'POST'));
                $message = _AM_SYSTEM_LANGUAGES_ENABLED;
                break;
            case 'locale_disable':
                $service->setEnabled($tag, false, Request::getString('folder', '', 'POST'));
                $message = _AM_SYSTEM_LANGUAGES_DISABLED;
                break;
            case 'locale_up':
                $service->move($tag, -1);
                $message = _AM_SYSTEM_LANGUAGES_REORDERED;
                break;
            case 'locale_down':
                $service->move($tag, 1);
                $message = _AM_SYSTEM_LANGUAGES_REORDERED;
                break;
            case 'locale_delete':
                $service->deleteLocale($tag);
                $message = _AM_SYSTEM_LANGUAGES_LOCALE_DELETED;
                break;
            case 'override_save':
                $overrideForm = [
                    'locale'  => Request::getString('locale', '', 'POST'),
                    'dirname' => Request::getString('dirname', '', 'POST'),
                    'domain'  => Request::getString('domain', 'main', 'POST'),
                    'msg_key' => Request::getString('msg_key', '', 'POST'),
                    'value'   => Request::getText('value', '', 'POST'),
                ];
                $service->saveOverride($overrideForm, (int) $xoopsUser->getVar('uid'));
                $message = _AM_SYSTEM_LANGUAGES_OVERRIDE_SAVED;
                break;
            case 'override_delete':
                $service->deleteOverride(Request::getInt('override_id', 0, 'POST'));
                $message = _AM_SYSTEM_LANGUAGES_OVERRIDE_DELETED;
                break;
            case 'refresh_index':
                $service->refreshPackIndex();
                $message = _AM_SYSTEM_LANGUAGES_REFRESHED;
                break;
        }
        $returnUrl = in_array($op, ['relink_apply', 'relink_revert'], true)
            ? 'admin.php?fct=languages&relink_preview=1'
            : 'admin.php?fct=languages';
        if ($op === 'block_labels_apply') {
            $returnUrl = 'admin.php?fct=languages&block_preview=1&relink_preview=1';
        }
        if (!in_array($op, ['component_packs_install', 'languages_enable', 'languages_disable', 'languages_delete_preview', 'languages_delete'], true)) {
            redirect_header($returnUrl, 2, $message);
        }
    } catch (InvalidArgumentException $exception) {
        if (in_array($op, ['languages_enable', 'languages_disable', 'languages_delete_preview', 'languages_delete'], true)) {
            $bulkError = $exception->getMessage();
        } elseif ($op === 'block_labels_apply') {
            $blockError = $exception->getMessage();
        } elseif ($op === 'relink_apply') {
            $labelError = $exception->getMessage();
        } elseif ($op === 'override_save') {
            // Stay on the page: the form keeps the text and says what is wrong with it.
            $overrideError = $exception->getMessage();
        } else {
            error_log('Languages admin rejected input: ' . $exception->getMessage());
            redirect_header('admin.php?fct=languages', 3, _AM_SYSTEM_LANGUAGES_INVALID_INPUT);
        }
    } catch (Throwable $exception) {
        if (in_array($op, ['languages_enable', 'languages_disable', 'languages_delete_preview', 'languages_delete'], true)) {
            $bulkError = $exception->getMessage();
        } elseif ($op === 'block_labels_apply') {
            $blockError = $exception->getMessage();
        } else {
            error_log('Languages admin operation failed: ' . $exception->getMessage());
            redirect_header('admin.php?fct=languages', 3, _AM_SYSTEM_LANGUAGES_OPERATION_FAILED);
        }
    }
}

$GLOBALS['xoopsOption']['template_main'] = 'system_languages.tpl';
xoops_cp_header();
$xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
$xoTheme->addScript(XOOPS_URL . '/include/language-pack-results.js');
$xoTheme->addScript(XOOPS_URL . '/modules/system/js/core-language-packs.js');
$xoTheme->addScript(XOOPS_URL . '/modules/system/js/language-original-text.js');
$xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
$xoBreadCrumb->addLink(_AM_SYSTEM_LANGUAGES);
$xoBreadCrumb->addTips(_AM_SYSTEM_LANGUAGES_TIPS);
$xoBreadCrumb->render();

$configuredFolder = $service->configuredLanguage();
$locales = $service->locales();
$editTag = Request::getString('edit', '', 'GET');
$editLocale = '' !== $editTag ? $service->locale($editTag) : null;

$availablePacks = [];
$packageLanguages = $componentPacks = [];
$packageLanguage = Request::getString('package_language', '', $op === 'component_packs_install' ? 'POST' : 'GET');
$packIndexOnline = true;
$packIndexError = '';
try {
    $packageLanguages = $service->packageLanguages();
    if ($packageLanguage !== '') {
        $componentPacks = $service->componentPacks($packageLanguage);
    }
} catch (Throwable $exception) {
    $packIndexOnline = false;
    $packIndexError = $exception->getMessage();
    error_log('Languages admin pack index unavailable: ' . $exception->getMessage());
}

$xoopsTpl->assign('languages_locales', $locales);
$xoopsTpl->assign('languages_checklist', $service->checklist());
$xoopsTpl->assign('languages_flags_by_folder', array_column($locales, 'flag_url', 'folder'));
$xoopsTpl->assign('languages_bulk_results', $bulkResults);
$xoopsTpl->assign('languages_bulk_error', $bulkError);
$xoopsTpl->assign('languages_bulk_delete_preview', $bulkDeletePreview);
$xoopsTpl->assign('languages_bulk_labels', [
    'enabled' => _AM_SYSTEM_LANGUAGES_ENABLED,
    'disabled' => _AM_SYSTEM_LANGUAGES_DISABLED,
    'deleted' => _AM_SYSTEM_LANGUAGES_BULK_DELETED,
    'already_enabled' => _AM_SYSTEM_LANGUAGES_BULK_ALREADY_ENABLED,
    'already_disabled' => _AM_SYSTEM_LANGUAGES_BULK_ALREADY_DISABLED,
    'protected' => _AM_SYSTEM_LANGUAGES_BULK_PROTECTED,
    'error' => _AM_SYSTEM_LANGUAGES_OPERATION_FAILED,
]);
$xoopsTpl->assign('languages_installed_locales', $service->installedLocales($configuredFolder));
$translationModule = Request::getString('translation_module', '', 'GET');
$translationComponent = null;
$coreLanguages = $service->availableCoreLanguages($packageLanguages);
if ($translationModule !== '') {
    $coreLanguages = [];
    try {
        $translationComponent = $service->packageComponents()['module:' . $translationModule] ?? null;
        if ($translationComponent === null) {
            throw new InvalidArgumentException(_AM_SYSTEM_LANGUAGES_INVALID_INPUT);
        }
        $installedFolders = array_column($service->installedLocales($configuredFolder), 'folder');
        $coreLanguages = array_values(array_filter($packageLanguages, static fn (array $entry): bool => in_array($entry['language'], $installedFolders, true)));
    } catch (Throwable $exception) {
        $packIndexError = $exception->getMessage();
    }
}
$xoopsTpl->assign('languages_translation_module', $translationModule);
$xoopsTpl->assign('languages_translation_version', $translationComponent['version'] ?? '');
$xoopsTpl->assign('languages_core_languages', $coreLanguages);
$xoopsTpl->assign('languages_pack_index_error', $packIndexError);
$xoopsTpl->assign('languages_report_scope', (string) $xoopsUser->getVar('uid'));
$xoopsTpl->assign('languages_flags', LanguageFlags::available(XOOPS_ROOT_PATH));
$xoopsTpl->assign('languages_edit', $editLocale ?? [
    'tag' => '', 'folder' => '', 'native_name' => '', 'english_name' => '',
    'direction' => 'ltr', 'fallback_tag' => '', 'is_enabled' => true, 'is_default' => false, 'weight' => 100, 'flag_image' => '',
]);
$xoopsTpl->assign('languages_is_edit', null !== $editLocale);
$xoopsTpl->assign('languages_overrides', $service->overrides());
$xoopsTpl->assign('languages_override_error', $overrideError);
$xoopsTpl->assign('languages_override_form', $overrideForm);
$xoopsTpl->assign('languages_browser', $service->browserLanguage());
$xoopsTpl->assign('languages_health', $service->health($configuredFolder));
$xoopsTpl->assign('languages_available', $availablePacks);
$xoopsTpl->assign('languages_package_languages', $packageLanguages);
$xoopsTpl->assign('languages_core_version', LanguageManager::coreVersion());
$xoopsTpl->assign('languages_package_language', $packageLanguage);
$packagePages = max(1, (int) ceil(count($componentPacks) / 50));
$packagePage = max(1, min($packagePages, Request::getInt('package_page', 1, $op === 'component_packs_install' ? 'POST' : 'GET')));
$xoopsTpl->assign('languages_component_packs', array_slice($componentPacks, ($packagePage - 1) * 50, 50));
$xoopsTpl->assign('languages_package_page', $packagePage);
$xoopsTpl->assign('languages_package_pages', $packagePages);
$xoopsTpl->assign('languages_package_results', $packageResults);
$xoopsTpl->assign('languages_pack_index_online', $packIndexOnline);
$xoopsTpl->assign('languages_pack_mutation_enabled', true);
$xoopsTpl->assign('languages_pack_install_enabled', $service->canInstallPacks());
$labelPreview = $labelJournals = [];
$labelPreviewOk = true;
$showRelink = Request::getBool('relink_preview', false, 'GET')
    || Request::getBool('block_preview', false, 'GET') || in_array($op, ['block_labels_apply', 'relink_apply'], true);
try {
    if ($showRelink) {
        $labelPreview = $service->labelPreview();
    }
    $labelJournals = $service->labelJournals();
} catch (Throwable $exception) {
    $labelPreviewOk = false;
    error_log('Languages label preview failed: ' . $exception->getMessage());
}
$labelPages = max(1, (int) ceil(count($labelPreview) / 100));
$labelPage = max(1, min($labelPages, Request::getInt('relink_page', 1, 'GET')));
// Bound editable POST fields below PHP's default max_input_vars, even with all rows selected.
$xoopsTpl->assign('languages_label_preview', array_slice($labelPreview, ($labelPage - 1) * 100, 100));
$xoopsTpl->assign('languages_label_page', $labelPage);
$xoopsTpl->assign('languages_label_pages', $labelPages);
$xoopsTpl->assign('languages_label_error', $labelError);
$xoopsTpl->assign('languages_label_journals', $labelJournals);
$xoopsTpl->assign('languages_label_preview_ok', $labelPreviewOk);
$xoopsTpl->assign('languages_label_preview_requested', $showRelink);
$showBlocks = $showRelink;
$blockRows = [];
if ($showBlocks) {
    try {
        $blockRows = $service->blockLabelPreview($labelPreviewOk ? $labelPreview : null);
    } catch (Throwable $exception) {
        $blockError = trim($blockError . ' ' . _AM_SYSTEM_LANGUAGES_BLOCK_UNAVAILABLE);
    }
}
$blockPages = max(1, (int) ceil(count($blockRows) / 100));
$blockPage = max(1, min($blockPages, Request::getInt('block_page', 1, 'GET')));
$xoopsTpl->assign('languages_block_requested', $showBlocks);
$xoopsTpl->assign('languages_block_can_apply', $canPrepareBlocks);
$xoopsTpl->assign('languages_block_error', $blockError);
$xoopsTpl->assign('languages_block_total', count($blockRows));
$xoopsTpl->assign('languages_block_page', $blockPage);
$xoopsTpl->assign('languages_block_pages', $blockPages);
$xoopsTpl->assign('languages_block_rows', array_slice($blockRows, ($blockPage - 1) * 100, 100));
$xoopsTpl->assign('languages_block_backup_directory', $service->blockSourceBackupDirectory());
$xoopsTpl->assign('languages_token', $GLOBALS['xoopsSecurity']->getTokenHTML());

xoops_cp_footer();
