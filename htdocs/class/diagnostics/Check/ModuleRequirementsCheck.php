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
 * Each active module's declared minimums against the running stack.
 *
 * Declared is not verified: a module that declares PHP 8.2 is not thereby known
 * to work on 8.5. A module that declares nothing is Unknown, never Passed.
 */
final class ModuleRequirementsCheck implements Check
{
    public function id(): string
    {
        return 'module.requirements';
    }

    public function run(Context $context): array
    {
        if ($context->modules === []) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'module_list_unavailable'])];
        }
        $php        = $context->php->version();
        $xoops      = $context->xoopsVersionNumber();
        $findings   = [];
        $undeclared = [];
        $skipped    = [];
        $checked    = 0;
        $failed     = 0;
        foreach ($context->modules as $module) {
            if (!$module->active || $module->problem !== null) {
                continue;
            }
            if ($module->minPhp === null && $module->minXoops === null) {
                $undeclared[] = $module->dirname;
                continue;
            }
            // On the CLI the PHP binary may differ from the web server's, so only XOOPS is compared.
            $comparePhp = $module->minPhp !== null && !$context->isCli();
            if (!$comparePhp && $module->minXoops === null) {
                $skipped[] = $module->dirname;
                continue;
            }
            ++$checked;
            // One finding per module, so that two reports can be compared module by module.
            $evidence = [];
            if ($comparePhp && version_compare($php, strtolower((string) $module->minPhp), '<')) {
                $evidence += ['php_minimum' => $module->minPhp, 'php_running' => $php];
            }
            // As XoopsModule::versionCompare() does it: the stability suffix is ignored,
            // so 2.8.0-alpha3 satisfies a module that asks for 2.8.0.
            if ($module->minXoops !== null && version_compare(self::base($xoops), self::base($module->minXoops), '<')) {
                $evidence += ['xoops_minimum' => $module->minXoops, 'xoops_running' => $xoops];
            }
            if ($evidence !== []) {
                ++$failed;
                $below = [];
                if (isset($evidence['php_minimum'])) {
                    $below[] = 'PHP ' . $evidence['php_minimum'] . ' (running ' . $php . ')';
                }
                if (isset($evidence['xoops_minimum'])) {
                    $below[] = 'XOOPS ' . $evidence['xoops_minimum'] . ' (running ' . $xoops . ')';
                }
                $findings[] = new Finding($this->id(), Severity::Critical, $module->dirname, ['requires' => implode(', ', $below)] + $evidence);
            }
        }
        if ($undeclared !== []) {
            $findings[] = new Finding(
                $this->id(),
                Severity::Unknown,
                '*',
                ['count' => count($undeclared), 'modules' => implode(', ', $undeclared), 'reason' => 'no_declared_minimums'],
            );
        }
        if ($skipped !== []) {
            $findings[] = new Finding(
                $this->id(),
                Severity::Unknown,
                '*php',
                ['count' => count($skipped), 'modules' => implode(', ', $skipped), 'reason' => 'php_minimum_not_visible_on_cli'],
            );
        }
        if ($checked > 0 && $failed === 0) {
            $findings[] = new Finding($this->id(), Severity::Passed, null, ['checked' => $checked]);
        }

        return $findings;
    }

    private static function base(string $version): string
    {
        return trim(explode('-', strtolower(trim($version)), 2)[0]);
    }
}
