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
 * The page of the translators: the languages that the webmaster assigned to their groups.
 *
 * Same texts as System > Languages > Translate, without any administration right.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   system
 * @since     2.8.0
 */

declare(strict_types=1);

use Xmf\I18n\Xoops\Registry\LocaleRegistry;
use Xmf\Request;

// One request for each saved text looks like an attack to Protector. It skips this check only for
// users with the right to translate, and for administrators.
if (isset($_POST['translation_action'])) {
    define('PROTECTOR_SKIP_DOS_CHECK_FOR_ADMIN', 1);
    define('PROTECTOR_SKIP_DOS_CHECK_FOR_RIGHT', 'system_translate');
}

require_once dirname(__DIR__, 2) . '/mainfile.php';
require_once XOOPS_ROOT_PATH . '/modules/system/include/functions.php';
require_once XOOPS_ROOT_PATH . '/modules/system/class/translators.php';
require_once XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';

$translateLanguages = [];
$languagesActive    = xoops_getModuleOption('active_languages', 'system');
if ($GLOBALS['xoopsUser'] instanceof XoopsUser && (false === $languagesActive || (bool) $languagesActive)) {
    foreach (SystemTranslators::create()->allowed($GLOBALS['xoopsUser'], (new LocaleRegistry($GLOBALS['xoopsDB']))->all()) as $row) {
        $translateLanguages[$row->tag] = $row->nativeName ?: $row->legacyFolder;
    }
}
if ([] === $translateLanguages) {
    if (Request::hasVar('translation_action', 'POST')) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        $GLOBALS['xoopsLogger']->activated = false;
        echo json_encode(['ok' => false, 'message' => _NOPERM], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    redirect_header($GLOBALS['xoopsUser'] instanceof XoopsUser ? XOOPS_URL . '/' : XOOPS_URL . '/user.php', 3, _NOPERM);
}

system_loadLanguage('languages', 'system');
/** @var SystemLanguageAdminService $service */
$service = require __DIR__ . '/admin/languages/service.php';

require __DIR__ . '/admin/languages/translate.php';
