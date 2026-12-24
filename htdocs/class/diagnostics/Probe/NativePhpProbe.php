<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

final class NativePhpProbe implements PhpProbe
{
    public function version(): string
    {
        return PHP_VERSION;
    }

    public function sapi(): string
    {
        return PHP_SAPI;
    }

    public function osFamily(): string
    {
        return PHP_OS_FAMILY;
    }

    public function timezone(): string
    {
        return date_default_timezone_get();
    }

    public function ini(string $name): ?string
    {
        $value = ini_get($name);

        return $value === false ? null : (string) $value;
    }

    public function extensionLoaded(string $name): bool
    {
        return extension_loaded($name);
    }

    public function symbolAvailable(string $name): bool
    {
        return function_exists($name) || class_exists($name, false);
    }
}
