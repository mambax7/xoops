<?php

declare(strict_types=1);

// Run: php tests/moduletools-consumers.php [--without-library]
define('XOOPS_ROOT_PATH', dirname(__DIR__) . '/htdocs');
$withoutLibrary = in_array('--without-library', $argv, true);
if (!$withoutLibrary) {
    require XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
}
$modules = json_decode(file_get_contents(__DIR__ . '/fixtures/moduletools-consumers.json'), true, 512, JSON_THROW_ON_ERROR);
$failures = [];
foreach ($modules as $dirname) {
    $path = XOOPS_ROOT_PATH . '/modules/' . $dirname;
    $bootstrap = file_get_contents($path . '/bootstrap.php');
    $manifest = file_get_contents($path . '/xoops_version.php');
    if (str_contains($bootstrap, '/modules/mtools/')) {
        $failures[] = "$dirname still loads the mtools module";
    }
    if (preg_match('/min_modules[^;]*[\'"]mtools[\'"]/s', $manifest)) {
        $failures[] = "$dirname still requires the mtools module";
    }
    if (!preg_match('/[\'"]min_php[\'"]\s*(?:\]\s*=|=>)\s*[\'"]8\.4[\'"]/', $manifest)
        || !preg_match('/[\'"]min_xoops[\'"]\s*(?:\]\s*=|=>)\s*[\'"]2\.8\.0[\'"]/', $manifest)) {
        $failures[] = "$dirname does not declare the library runtime requirements";
    }
    require $path . '/bootstrap.php';
    $check = $dirname . '_mtools_dependency_error';
    $error = $check();
    if ($withoutLibrary ? !str_contains($error, 'ModuleTools') : $error !== '') {
        $failures[] = "$dirname dependency guard: $error";
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php' || preg_match('~[/\\\\](?:00|tests0?|vendor|_archive)[/\\\\]~', $file->getPathname())) {
            continue;
        }
        if (str_contains(file_get_contents($file->getPathname()), 'XoopsModules\\Mtools')) {
            $failures[] = $file->getPathname() . ' still imports the mtools namespace';
        }
    }
}
foreach (array_slice($failures, 0, 12) as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo count($modules), ' consumers; ', count($failures), " failures\n";
exit($failures === [] ? 0 : 1);
