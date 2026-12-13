<?php

declare(strict_types=1);

/*
 * Reads the installed packages the way the System module's Composer page does, with
 * XOOPS_TRUST_PATH set to the folder given as the only argument, and prints the outcome:
 * "return <JSON>" or "throw <class>: <message>".
 *
 * ComposerInfo builds the path from XOOPS_TRUST_PATH, a constant the unit bootstrap has
 * already defined, so the shipped method runs unchanged in this separate process.
 *
 * Usage: php composer-installed-packages.php <trust path>
 */

define('XOOPS_ROOT_PATH', dirname(__DIR__, 2) . '/htdocs');
define('XOOPS_TRUST_PATH', $argv[1]);

require_once XOOPS_ROOT_PATH . '/modules/system/themes/ComposerInfo.php';

try {
    $packages = (new ReflectionMethod(ComposerInfo::class, 'installedPackages'))->invoke(null);
    echo 'return ', json_encode($packages, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    // PHP 8.6 appends the position to json_last_error_msg().
    echo 'throw ', get_class($e), ': ', preg_replace('/ near location \d+:\d+$/', '', $e->getMessage());
}
