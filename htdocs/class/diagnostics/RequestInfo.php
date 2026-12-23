<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * The parts of the current web request that checks may look at. Absent on the CLI.
 */
final readonly class RequestInfo
{
    public function __construct(
        public string $scheme,
        public string $host,
        public string $documentRoot,
    ) {
    }
}
