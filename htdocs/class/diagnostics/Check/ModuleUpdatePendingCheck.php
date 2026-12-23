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

/** Module files are newer than the version registered in the database. */
final class ModuleUpdatePendingCheck implements Check
{
    public function id(): string
    {
        return 'module.update_pending';
    }

    public function run(Context $context): array
    {
        if ($context->modules === []) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'module_list_unavailable'])];
        }
        $findings = [];
        $unknown  = [];
        foreach ($context->modules as $module) {
            if ($module->problem !== null) {
                // Reported by the module files check.
                continue;
            }
            if ($module->updatePending === null) {
                $unknown[] = $module->dirname;
            } elseif ($module->updatePending) {
                $findings[] = new Finding(
                    $this->id(),
                    Severity::Warning,
                    $module->dirname,
                    ['version_db' => $module->versionDb, 'version_files' => $module->versionFiles, 'active' => $module->active],
                    [],
                    new Recommendation('/modules/system/admin.php?fct=modulesadmin'),
                );
            }
        }
        if ($unknown !== []) {
            $findings[] = new Finding(
                $this->id(),
                Severity::Unknown,
                '*',
                ['count' => count($unknown), 'modules' => implode(', ', $unknown), 'reason' => 'version_unreadable'],
            );
        }

        return $findings !== []
            ? $findings
            : [new Finding($this->id(), Severity::Passed, null, ['checked' => count($context->modules)])];
    }
}
