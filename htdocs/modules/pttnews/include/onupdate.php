<?php

declare(strict_types=1);

use XoopsModules\Pttnews\SchemaManager;

/**
 * Repair installations upgraded from the pre-schema demonstration and seed only empty tables.
 */
function xoops_module_update_pttnews(\XoopsModule $module, int|string|null $previousVersion = null): bool
{
    require_once dirname(__DIR__) . '/preloads/autoloader.php';

    try {
        $schema = new SchemaManager();
        $schema->ensure();
        $schema->loadSamplesIfEmpty();
        // 1.4.0 introduced per-category view permissions: open every existing category once.
        $previous = (string) $previousVersion;
        if (str_contains($previous, '.') ? version_compare($previous, '1.4.0', '<') : (int) $previous < 140) {
            $schema->grantViewPermissions();
        }
    } catch (\Throwable $exception) {
        $module->setErrors($exception->getMessage());
        return false;
    }

    return true;
}
