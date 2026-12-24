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

/** Tables of this site that use different storage engines. */
final class TableEngineCheck implements Check
{
    public function id(): string
    {
        return 'db.table_engines';
    }

    public function run(Context $context): array
    {
        $prefix = $context->db->tablePrefix();
        if ($prefix === '' || preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        $like = str_replace('_', '\\_', $prefix) . '%';
        $rows = $context->db->rows(
            'SELECT ENGINE, COUNT(*) FROM information_schema.TABLES'
            . " WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '" . $like . "' AND ENGINE IS NOT NULL"
            . ' GROUP BY ENGINE ORDER BY ENGINE'
        );
        if ($rows === null || $rows === []) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        $parts = [];
        foreach ($rows as $row) {
            $parts[] = $row[0] . ': ' . $row[1];
        }

        return [new Finding(
            $this->id(),
            count($rows) > 1 ? Severity::Warning : Severity::Passed,
            null,
            ['engines' => implode(', ', $parts)],
        )];
    }
}
