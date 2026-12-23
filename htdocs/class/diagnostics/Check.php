<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

interface Check
{
    public function id(): string;

    /**
     * @return list<Finding> at least one finding; several when the check covers several subjects
     */
    public function run(Context $context): array;
}
