<?php

declare(strict_types=1);

// Compile every template found by the PHP-tag migration with the shipped Smarty 5 engine.
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
define('XOOPS_URL', 'http://localhost');
define('XOOPS_TRUST_PATH', XOOPS_ROOT_PATH . '/xoops_lib');
require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
require XOOPS_ROOT_PATH . '/class/smarty5/XoopsLegacyCompilerExtension.php';
$GLOBALS['xoops'] = new class {
    public function url(string $path): string
    {
        return XOOPS_URL . '/' . $path;
    }
};
$smarty = new Smarty\Smarty();
$smarty->setLeftDelimiter('<{');
$smarty->setRightDelimiter('}>');
$compileDirectory = sys_get_temp_dir() . '/xoops-template-migration-' . md5(__DIR__);
if (!is_dir($compileDirectory)) {
    mkdir($compileDirectory, 0700);
}
$smarty->setCompileDir($compileDirectory);
$loader = new Smarty\Extension\BCPluginsAdapter($smarty);
$loader->loadPluginsFromDir(XOOPS_ROOT_PATH . '/class/smarty3_plugins/');
$callbacks = [];
foreach ($smarty->registered_plugins as $type => $plugins) {
    foreach ($plugins as $name => $registration) {
        if ($type === 'compiler') {
            $callbacks[strtolower($name)] = $registration[0];
        } elseif ($name !== strtolower($name)) {
            $smarty->registerPlugin($type, strtolower($name), $registration[0]);
        }
    }
}
$smarty->addExtension(new Xoops\Core\Smarty\XoopsLegacyCompilerExtension($callbacks));
foreach (['count', 'strstr', 'trim', 'file_exists', 'sprintf'] as $modifier) {
    $smarty->registerPlugin('modifier', $modifier, $modifier);
}
$files = json_decode(file_get_contents(__DIR__ . '/fixtures/legacy-template-files.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
foreach ($files as $file) {
    try {
        $path = dirname(__DIR__) . '/' . $file;
        $smarty->createTemplate('file:' . $path)->compileTemplateSource();
        if (preg_match('/<\{\s*\/?php\b/i', file_get_contents($path))) {
            throw new RuntimeException('Obsolete PHP tag remains.');
        }
    } catch (Throwable $error) {
        $failures[] = "$file: " . $error->getMessage();
    }
}
foreach ($failures as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo count($files), ' templates; ', count($failures), " failures\n";
exit($failures === [] ? 0 : 1);
