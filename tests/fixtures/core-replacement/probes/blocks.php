<?php
/**
 * Core-replacement probe: the data of the System "site info" and "themes" blocks, as JSON
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Test
 * @package   core
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */
declare(strict_types=1);

// Served only from the disposable site the characterization tests build.
if (!preg_match('~/core_replacement_[a-f0-9]{16}/htdocs/cr-probe/blocks\.php$~', str_replace('\\', '/', __FILE__))) {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/mainfile.php';
xoops_loadLanguage('blocks', 'system');
require_once XOOPS_ROOT_PATH . '/modules/system/blocks/system_blocks.php';

header('Content-Type: application/json');
echo json_encode([
    'info'   => b_system_info_show(['320', '190', 's_poweredby.png', '1']),
    'themes' => b_system_themes_show(['1', '120', '5']),
    'theme'  => (string) $GLOBALS['xoopsConfig']['theme_set'],
]);
