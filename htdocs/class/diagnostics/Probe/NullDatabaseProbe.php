<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

/** Used when no database connection is available: every database check reports Unknown. */
final class NullDatabaseProbe implements DatabaseProbe
{
    public function scalar(string $sql): ?string
    {
        return null;
    }

    public function rows(string $sql): ?array
    {
        return null;
    }

    public function tablePrefix(): string
    {
        return '';
    }
}
