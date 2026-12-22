<?php
declare(strict_types=1);

// Run with: php tests/installer-editor-bootstrap.php
// Exercise the System metadata loaded by make_data(), without a database.
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
define('XOOPS_PATH', XOOPS_ROOT_PATH . '/xoops_lib');
define('XOOPS_TRUST_PATH', XOOPS_PATH);
define('XOOPS_URL', 'http://localhost');
$GLOBALS['xoopsConfig']['language'] = 'english';

require XOOPS_ROOT_PATH . '/class/xoopsload.php';
require XOOPS_ROOT_PATH . '/install/include/makedata.php';
require XOOPS_ROOT_PATH . '/modules/system/language/english/modinfo.php';

// The tablesfill page supplies this shim before loading makedata.php.
function xoops_loadLanguage($name, $domain = '', $language = null)
{
}

// Keep editor discovery in memory so this check cannot change site caches.
class XoopsCache
{
    public static function read($key): bool { return false; }
    public static function write($key, $value): bool { return true; }
}

try {
    require XOOPS_ROOT_PATH . '/modules/system/xoops_version.php';
    $configs = array_column($modversion['config'], null, 'name');
    if (!in_array('dhtmltextarea', $configs['blocks_editor']['options'], true)) {
        throw new RuntimeException('Default editor was not discovered.');
    }
    echo "PASS: installer loads System metadata and editor dependencies.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n" . $error->getFile() . ':' . $error->getLine() . "\n");
    exit(1);
}
