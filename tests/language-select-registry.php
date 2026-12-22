<?php
/** @copyright XOOPS Project (https://xoops.org) @license GPL-2.0-or-later */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$temporary = sys_get_temp_dir() . '/xoops-language-select-' . bin2hex(random_bytes(6));
define('XOOPS_VAR_PATH', $temporary);
require __DIR__ . '/bootstrap.php';
require_once XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsform/renderer/XoopsFormRendererInterface.php';
xoops_load('XoopsFormSelectLang');
xoops_load('XoopsFormRenderer');
mkdir($temporary . '/caches/i18n', 0700, true);
$rows = [
    ['tag' => 'bg', 'legacy_folder' => 'bulgarian', 'native_name' => 'Български', 'is_enabled' => false, 'flag_image' => 'Canada.png'],
    ['tag' => 'pt_BR', 'legacy_folder' => 'brazilian', 'native_name' => 'Português', 'is_enabled' => true, 'flag_image' => 'Brazil.png'],
    ['tag' => 'xx', 'legacy_folder' => 'unknown', 'native_name' => 'Unknown', 'is_enabled' => true, 'flag_image' => '../Canada.png'],
];
$cache = $temporary . '/caches/i18n/registry.php';
file_put_contents($cache, '<?php return ' . var_export($rows, true) . ';');
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
try {
    $check(!isset(XoopsLists::getLocaleList()['bulgarian']), 'Default discovery exposed a disabled locale');
    $check(isset(XoopsLists::getLocaleList(false)['bulgarian']), 'Display lookup lost disabled metadata');
    $element = new XoopsFormSelectLang('Language', 'locale', 'bg', 1, ['bg' => 'Български']);
    $document = new DOMDocument();
    $document->loadHTML($element->render(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $flags = json_decode($document->getElementsByTagName('select')->item(0)->getAttribute('data-language-flags'), true, 512, JSON_THROW_ON_ERROR);
    $check($flags['bg'] === XOOPS_URL . '/images/flags/Canada.png', 'Saved flag assignment was replaced by a country guess');
    $check($flags['bulgarian'] === $flags['bg'], 'Legacy folder and locale disagree');
    $check($flags['pt-BR'] === XOOPS_URL . '/images/flags/Brazil.png', 'Regional tag alias lost its flag');
    $check($flags['xx'] === '', 'Unsafe image path was accepted');
    echo "PASS: saved assignments, disabled metadata, legacy/locale aliases and unsafe paths\n";
} finally {
    unlink($cache);
    rmdir($temporary . '/caches/i18n');
    if (is_file($temporary . '/caches/xoops_cache/index.php')) {
        unlink($temporary . '/caches/xoops_cache/index.php');
        rmdir($temporary . '/caches/xoops_cache');
    }
    rmdir($temporary . '/caches');
    rmdir($temporary);
}
