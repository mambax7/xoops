<?php

declare(strict_types=1);

use XoopsModules\Pttnews\SchemaManager;

/**
 * Load the multilingual demonstration rows shipped in testdata.
 *
 * @param XoopsModule|null $module Module being installed.
 * @return bool True when every fixture row was inserted.
 */
function xoops_module_install_pttnews(?\XoopsModule $module): bool
{
    require_once dirname(__DIR__) . '/preloads/autoloader.php';

    try {
        $schema = new SchemaManager();
        $schema->ensure();
        $schema->initializeContentLocales();
        $schema->loadSamplesIfEmpty();
    } catch (\Throwable $exception) {
        $module?->setErrors($exception->getMessage());
        return false;
    }

    return true;
}
