<?php
/**
 * Core-replacement probe: the format_date modifier on a core template, next to PHP's date()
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
if (!preg_match('~/core_replacement_[a-f0-9]{16}/htdocs/cr-probe/format-date\.php$~', str_replace('\\', '/', __FILE__))) {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/mainfile.php';
require_once $GLOBALS['xoops']->path('class/template.php');

header('Content-Type: application/json');
$timestamp = 1700000000;
try {
    $tpl = new XoopsTpl();
    $tpl->assign('ts', $timestamp);
    $formats = [];
    foreach (['s', 'm', 'l', 'Y-m-d H:i'] as $format) {
        $formats[$format] = [
            'modifier' => $tpl->fetch('string:<{$ts|format_date:\'' . $format . '\'}>'),
            'date'     => date($format, $timestamp),
        ];
    }
    echo json_encode(['formats' => $formats, 'timezone' => date_default_timezone_get()]);
} catch (Throwable $e) {
    echo json_encode(['error' => get_class($e) . ': ' . $e->getMessage()]);
}
