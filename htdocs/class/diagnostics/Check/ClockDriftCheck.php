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

/** PHP and the database disagreeing about the time breaks tokens and session expiry. */
final class ClockDriftCheck implements Check
{
    public function __construct(private readonly int $toleranceSeconds = 30)
    {
    }

    public function id(): string
    {
        return 'time.clock_drift';
    }

    public function run(Context $context): array
    {
        $databaseTime = $context->db->scalar('SELECT UNIX_TIMESTAMP()');
        if ($databaseTime === null || !is_numeric($databaseTime)) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        $drift = abs((int) $databaseTime - $context->now);

        return [new Finding(
            $this->id(),
            $drift > $this->toleranceSeconds ? Severity::Warning : Severity::Passed,
            null,
            ['drift_seconds' => $drift],
        )];
    }
}
