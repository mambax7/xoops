<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/htdocs/xoops_lib/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Xmf\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
}, true, true);

// XOOPS behavioural stubs and the SQLite-backed XoopsDatabase, shared with XMF 2.0's suite.
require_once __DIR__ . '/stubs/xoops_bootstrap.php';
require_once __DIR__ . '/stubs/XoopsSqliteDatabase.php';
