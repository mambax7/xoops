<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

/**
 * Read-only access for checks. Checks pass fixed SQL only, never user input.
 */
interface DatabaseProbe
{
    /** First column of the first row, or null when the query cannot be answered. */
    public function scalar(string $sql): ?string;

    /**
     * @return list<list<string|null>>|null all rows, or null when the query cannot be answered
     */
    public function rows(string $sql): ?array;

    /** Table prefix including the trailing underscore. Never exported. */
    public function tablePrefix(): string;
}
