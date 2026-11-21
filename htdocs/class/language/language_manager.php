<?php
/**
 * Language Manager bootstrap — loads all LanguageManager class files.
 *
 * Include this file whenever you need LanguageManager functionality.
 * Example (admin controller):
 *
 *   require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
 *   $lm = LanguageManager::create();
 *
 * @category  Language
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

$_lm_base = __DIR__;

require_once $_lm_base . '/ValidationResult.php';
require_once $_lm_base . '/LanguagePackInfo.php';
require_once $_lm_base . '/LanguagePackSecurityPolicy.php';
require_once $_lm_base . '/InstalledLanguagePackDiscovery.php';
require_once $_lm_base . '/LanguagePackArchiveInspector.php';
require_once $_lm_base . '/LanguageRemoteClient.php';
require_once $_lm_base . '/LanguageManifestFetcher.php';
require_once $_lm_base . '/LanguagePackValidator.php';
require_once $_lm_base . '/LanguagePackInstaller.php';
require_once $_lm_base . '/LanguageManager.php';

unset($_lm_base);
