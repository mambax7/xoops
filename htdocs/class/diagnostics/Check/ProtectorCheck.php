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

/** Protector loads through its preload, so: module active, preload present, not globally disabled. */
final class ProtectorCheck implements Check
{
    public function id(): string
    {
        return 'security.protector';
    }

    public function run(Context $context): array
    {
        if ($context->modules === []) {
            // No list is not the same as not installed.
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'module_list_unavailable'])];
        }
        $protector = null;
        foreach ($context->modules as $module) {
            if ($module->dirname === 'protector') {
                $protector = $module;
            }
        }
        $route = new Recommendation('/modules/system/admin.php?fct=modulesadmin');
        if ($protector === null) {
            return [new Finding($this->id(), Severity::Warning, null, ['state' => 'not_installed'], [], $route)];
        }
        if (!$protector->active) {
            return [new Finding($this->id(), Severity::Warning, null, ['state' => 'inactive'], [], $route)];
        }
        if ($protector->problem !== null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => $protector->problem])];
        }
        if (!$protector->hasPreload) {
            return [new Finding($this->id(), Severity::Warning, null, ['state' => 'preload_missing'])];
        }
        if (!$context->hasConfig('protector_global_disabled')) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'config_unavailable'])];
        }
        if ((int) $context->config('protector_global_disabled') !== 0) {
            return [new Finding(
                $this->id(),
                Severity::Critical,
                null,
                ['state' => 'globally_disabled'],
                [],
                new Recommendation('/modules/protector/admin/index.php'),
            )];
        }

        return [new Finding($this->id(), Severity::Passed, null, ['state' => 'active'])];
    }
}
