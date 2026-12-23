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
use Xoops\Diagnostics\Recommendation;
use Xoops\Diagnostics\Severity;

/** Visitors who are not logged in must hold no administration right. Reports a count only. */
final class AnonymousAdminCheck implements Check
{
    public function id(): string
    {
        return 'access.anonymous_admin';
    }

    public function run(Context $context): array
    {
        $prefix = $context->db->tablePrefix();
        if ($prefix === '' || preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        $count = $context->db->scalar(
            'SELECT COUNT(*) FROM ' . $prefix . "group_permission WHERE gperm_groupid = 3 AND gperm_name IN ('system_admin', 'module_admin')"
        );
        if ($count === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        if ((int) $count > 0) {
            return [new Finding(
                $this->id(),
                Severity::Critical,
                null,
                ['rights' => (int) $count],
                [],
                new Recommendation('/modules/system/admin.php?fct=groups'),
            )];
        }

        return [new Finding($this->id(), Severity::Passed)];
    }
}
