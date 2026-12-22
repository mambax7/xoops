<?php
/** Isolated preview of the real switcher template; no login or content writes. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('XOOPS_URL', 'http://280test0.lo');
require __DIR__ . '/bootstrap.php';
require_once XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require_once XOOPS_ROOT_PATH . '/modules/system/blocks/system_blocks.php';
$smarty = new Smarty\Smarty();
$smarty->setLeftDelimiter('<{');
$smarty->setRightDelimiter('}>');
$compile = sys_get_temp_dir() . '/switcher-preview-' . bin2hex(random_bytes(6));
mkdir($compile, 0700);
$smarty->setCompileDir($compile);
$smarty->assign('block', b_system_language_show(['images', 5, 32]));
try {
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Switcher preview</title>';
    echo '<body style="font:18px Arial"><section style="width:340px;margin:24px"><h2>Language Switcher</h2>';
    echo $smarty->fetch(XOOPS_ROOT_PATH . '/modules/system/templates/blocks/system_block_language.tpl');
    echo '</section></body></html>';
} finally { $smarty->clearCompiledTemplate(); rmdir($compile); }
