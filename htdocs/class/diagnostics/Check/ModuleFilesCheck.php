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

/**
 * Installed modules whose files are missing or whose xoops_version.php cannot be loaded.
 * Such a module stays in the report, so one broken module does not hide the others.
 */
final class ModuleFilesCheck implements Check
{
    public function id(): string
    {
        return 'module.files';
    }

    public function run(Context $context): array
    {
        if ($context->modules === []) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'module_list_unavailable'])];
        }
        $findings = [];
        foreach ($context->modules as $module) {
            if ($module->problem === null) {
                continue;
            }
            $findings[] = new Finding(
                $this->id(),
                // An active module without readable files fails on every page that uses it.
                $module->active ? Severity::Critical : Severity::Warning,
                $module->dirname,
                ['state' => $module->problem, 'active' => $module->active],
                [],
                new Recommendation('/modules/system/admin.php?fct=modulesadmin'),
            );
        }

        return $findings !== []
            ? $findings
            : [new Finding($this->id(), Severity::Passed, null, ['checked' => count($context->modules)])];
    }
}
