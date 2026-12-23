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

/**
 * Outside strict mode an oversized value is truncated silently. For the session
 * table that means a session that can no longer be decoded, and a lost login.
 */
final class SqlStrictModeCheck implements Check
{
    public function id(): string
    {
        return 'db.strict_mode';
    }

    public function run(Context $context): array
    {
        $mode = $context->db->scalar('SELECT @@SESSION.sql_mode');
        if ($mode === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        $strict = str_contains($mode, 'STRICT_TRANS_TABLES') || str_contains($mode, 'STRICT_ALL_TABLES');

        return [new Finding($this->id(), $strict ? Severity::Passed : Severity::Warning, null, ['strict' => $strict])];
    }
}
