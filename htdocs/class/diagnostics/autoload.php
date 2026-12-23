<?php

declare(strict_types=1);

/**
 * Autoloader for the Xoops\Diagnostics namespace.
 *
 * Deliberately independent of Composer and of the XOOPS bootstrap, so the
 * collector also loads from the CLI when common.php cannot run.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'Xoops\\Diagnostics\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
