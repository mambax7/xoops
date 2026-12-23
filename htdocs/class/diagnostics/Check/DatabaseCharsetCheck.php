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

final class DatabaseCharsetCheck implements Check
{
    public function id(): string
    {
        return 'db.charset';
    }

    public function run(Context $context): array
    {
        $charset = $context->db->scalar('SELECT @@character_set_database');
        if ($charset === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }

        return [new Finding(
            $this->id(),
            strtolower($charset) === 'utf8mb4' ? Severity::Passed : Severity::Warning,
            null,
            ['charset' => $charset],
        )];
    }
}
