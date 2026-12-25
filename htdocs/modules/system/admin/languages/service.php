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
 * Creates the service of System > Languages, for the administration page and for translators.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   system
 * @since     2.8.0
 */

declare(strict_types=1);

use Xmf\I18n\Xoops\Catalog\OverrideRepository;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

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

/** @var XoopsMySQLDatabase $database */
$database = $GLOBALS['xoopsDB'];

return new SystemLanguageAdminService(
    $database,
    new LocaleRegistry($database),
    new OverrideRepository($database),
    LanguageManager::create(),
    XOOPS_ROOT_PATH,
    XOOPS_VAR_PATH,
);
