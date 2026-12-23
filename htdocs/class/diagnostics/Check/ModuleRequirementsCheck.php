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
        $checked    = 0;
        foreach ($context->modules as $module) {
            if (!$module->active) {
                continue;
            }
            if ($module->minPhp === null && $module->minXoops === null) {
                $undeclared[] = $module->dirname;
                continue;
            }
            ++$checked;
            // On the CLI the PHP binary may differ from the web server's, so only XOOPS is compared.
            if ($module->minPhp !== null && !$context->isCli() && version_compare($php, strtolower($module->minPhp), '<')) {
                $findings[] = new Finding(
                    $this->id(),
                    Severity::Critical,
                    $module->dirname,
                    ['requires' => 'php', 'minimum' => $module->minPhp, 'running' => $php],
                );
            }
            // As XoopsModule::versionCompare() does it: the stability suffix is ignored,
            // so 2.8.0-alpha3 satisfies a module that asks for 2.8.0.
            if ($module->minXoops !== null && version_compare(self::base($xoops), self::base($module->minXoops), '<')) {
                $findings[] = new Finding(
                    $this->id(),
                    Severity::Critical,
                    $module->dirname,
                    ['requires' => 'xoops', 'minimum' => $module->minXoops, 'running' => $xoops],
                );
            }
        }
        if ($undeclared !== []) {
            $findings[] = new Finding(
                $this->id(),
                Severity::Unknown,
                '*',
                ['modules' => implode(', ', $undeclared), 'reason' => 'no_declared_minimums'],
            );
        }
        if ($checked > 0 && array_filter($findings, static fn (Finding $f): bool => $f->severity === Severity::Critical) === []) {
            $findings[] = new Finding($this->id(), Severity::Passed, null, ['checked' => $checked]);
        }

        return $findings;
    }

    private static function base(string $version): string
    {
        return trim(explode('-', strtolower(trim($version)), 2)[0]);
    }
}
