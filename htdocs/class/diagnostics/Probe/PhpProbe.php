<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

interface PhpProbe
{
    public function version(): string;

    public function sapi(): string;

    public function osFamily(): string;

    public function timezone(): string;

    public function ini(string $name): ?string;

    public function extensionLoaded(string $name): bool;

    /** True when a function or class of that name exists. */
    public function symbolAvailable(string $name): bool;
}
