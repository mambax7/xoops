<?php
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
*/
/**
 * Installer language selection page
 *
 * See the enclosed file license.txt for licensing information.
 * If you did not receive this file, get it at https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @copyright    (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license          GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package          installer
 * @since            2.3.0
 * @author           Haruki Setoyama  <haruki@planewave.org>
 * @author           Kazumi Ono <webmaster@myweb.ne.jp>
 * @author           Skalpa Keo <skalpa@xoops.org>
 * @author           Taiwen Jiang <phppp@users.sourceforge.net>
 * @author           DuGris <dugris@frxoops.org>
 * @author           DuGris (aka L. JEN) <dugris@frxoops.org>
 **/

require_once __DIR__ . '/include/common.inc.php';
defined('XOOPS_INSTALL') || die('XOOPS Installation wizard die');

require_once __DIR__ . '/class/InstallerLanguagePacks.php';
$packLabels = require __DIR__ . '/language/english/languagepacks.php';
$packTranslation = __DIR__ . '/language/' . $wizard->language . '/languagepacks.php';
if ($wizard->language !== 'english' && is_file($packTranslation)) {
    $translatedPackLabels = include $packTranslation;
    if (is_array($translatedPackLabels)) {
        $packLabels = array_replace($packLabels, array_filter($translatedPackLabels, 'is_string'));
    }
}

// Raw POST is intentional: offline setup works before the XMF autoloader is available.
// Handle AJAX before the normal language POST or wizard reset, preserving setup state.
if (isset($_POST['pack_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !InstallerLanguagePacks::validToken($_SESSION, $_POST['pack_token'] ?? null)) {
            http_response_code(403);
            throw new RuntimeException($packLabels['token']);
        }
        $packAction = $_POST['pack_action'];
        if (!is_string($packAction) || !in_array($packAction, ['index', 'preview', 'install'], true)) {
            throw new InvalidArgumentException('Invalid language-pack action.');
        }
        if ($packAction === 'install' && ($_POST['confirm'] ?? null) !== '1') {
            throw new InvalidArgumentException($packLabels['confirm']);
        }
        if (!class_exists(\Xmf\I18n\Security\PathGuard::class) || !extension_loaded('curl') || !class_exists(ZipArchive::class)) {
            throw new RuntimeException($packLabels['dependencies']);
        }
        require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
        $packService = new InstallerLanguagePacks(XOOPS_ROOT_PATH,
            InstallerLanguagePacks::privateRoot($_SESSION, XOOPS_ROOT_PATH), LanguageManager::coreVersion());
        $packLanguage = $_POST['language'] ?? '';
        if (!is_string($packLanguage)) {
            throw new InvalidArgumentException('Invalid language selection.');
        }
        if ($packAction === 'index') {
            $packResponse = ['ok' => true, 'languages' => $packService->directory()];
        } elseif ($packAction === 'preview') {
            $packResponse = ['ok' => true, 'row' => $packService->preview($packLanguage)];
        } else {
            $packResult = $packService->install($packLanguage, ($_POST['accept_older'] ?? null) === '1');
            $packResponse = ['ok' => $packResult->passed(), 'message' => $packResult->getMessage(),
                'missing' => $packResult->getMissingConstants(), 'warnings' => $packResult->getWarnings(),
                'local' => InstallerLanguagePacks::localLanguages(XOOPS_ROOT_PATH)];
        }
    } catch (Throwable $exception) {
        $packResponse = ['ok' => false, 'message' => $exception->getMessage()];
    }
    echo json_encode($packResponse, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

xoops_setcookie('xo_install_lang', 'english', 0, '', '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Raw $_POST here — XMF autoloader is not available until the user
    // configures the xoops_lib path on the pathsettings page (page 4).
    // Validate using the same pattern as initLanguage() — strip invalid
    // characters and verify the language directory exists.
    $rawLang = $_POST['lang'] ?? '';
    $lang    = 'english';
    if (is_string($rawLang) && $rawLang !== '') {
        $lang = preg_replace('/[^a-z0-9_\-]/i', '', trim($rawLang));
        if (!is_string($lang) || $lang === '' || !file_exists(XOOPS_INSTALL_PATH . "/language/{$lang}/install.php")) {
            $lang = 'english';
        }
    }
    if (!file_exists(XOOPS_INSTALL_PATH . "/language/{$lang}/install.php")) {
        $lang = 'english';
    }
    xoops_setcookie('xo_install_lang', $lang, 0, '', '');

    $wizard->redirectToPage('+1');
    exit();
}

$_SESSION['settings'] = [];
xoops_setcookie('xo_install_user', '', 0, '', '');

// Housekeeping: each install attempt mints one JWT key file, named
// {prefix-derived-secret}-key-install.php (Xmf\Key\FileStorage), because the
// wizard auto-generates a new random DB prefix per run. Left behind, they
// accumulate as orphans and a stale one can break a later run. Also drop any
// read-only license.php from a prior completed install. Guarded on a known
// data path (present whenever mainfile.php still exists during a re-install).
if (defined('XOOPS_VAR_PATH') && XOOPS_VAR_PATH !== '') {
    $dataDir = realpath(XOOPS_VAR_PATH . '/data');
    if (false !== $dataDir) {
        $staleFiles   = glob($dataDir . '/*-key-install.php') ?: [];
        $staleFiles[] = $dataDir . '/license.php';
        foreach ($staleFiles as $staleFile) {
            if (!is_file($staleFile)) {
                continue;
            }
            // Boundary check: only operate on a file that resolves to a direct
            // child of the data directory — never follow a link out of it.
            $resolved = realpath($staleFile);
            if (false === $resolved || dirname($resolved) !== $dataDir) {
                continue;
            }
            @chmod($resolved, 0644);
            if (!@unlink($resolved)) {
                trigger_error(sprintf('Could not remove stale installer file %s', basename($resolved)), E_USER_WARNING);
            }
        }
    }
}

$pageHasForm = true;
$title = LANGUAGE_SELECTION;
$label = 'Available Languages';
$content =<<<EOT
<div class="form-group col-md-4">
    <label for="lang" class="control-label">{$label}</label>
    <select name="lang" id="lang" class="form-control">
EOT;

// List installer languages (not site languages) to match initLanguage() validation
$languages = InstallerLanguagePacks::localLanguages(XOOPS_ROOT_PATH);
foreach ($languages as $lang) {
    $sel = ($lang == $wizard->language) ? ' selected' : '';
    $escapedLang = installerHtmlSpecialChars($lang);
    $content .= "<option value=\"{$escapedLang}\"{$sel}>{$escapedLang}</option>\n";
}
$content .=<<<EOB
    </select>
</div><div class="clearfix"></div>
EOB;

ob_start();
include __DIR__ . '/include/language-packs-panel.php';
$content .= ob_get_clean();

include __DIR__ . '/include/install_tpl.php';
