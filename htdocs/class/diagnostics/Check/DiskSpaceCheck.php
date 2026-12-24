<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Check;

use Xoops\Diagnostics\Check;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Severity;

/** Free space on the volume that holds the site. */
final class DiskSpaceCheck implements Check
{
    public function __construct(private readonly int $warnAboveUsedPercent = 85, private readonly int $failAboveUsedPercent = 95)
    {
    }

    public function id(): string
    {
        return 'storage.disk_space';
    }

    public function run(Context $context): array
    {
        $space = $context->files->diskSpace($context->rootPath);
        if ($space === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'disk_space_unreadable'])];
        }
        $used     = (int) round(100 - ($space['free'] / $space['total']) * 100);
        $severity = match (true) {
            $used >= $this->failAboveUsedPercent => Severity::Critical,
            $used >= $this->warnAboveUsedPercent => Severity::Warning,
            default                              => Severity::Passed,
        };

        return [new Finding($this->id(), $severity, null, ['used_percent' => $used, 'free_gb' => round($space['free'] / 1073741824, 1)])];
    }
}
