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
use Xoops\Diagnostics\LibraryInfo;
use Xoops\Diagnostics\Severity;

/**
 * Installed library versions against what this core release expects.
 *
 * Only caret constraints ("^1.5.0") are evaluated here; anything else is
 * reported as Unknown so the check needs no Composer classes at run time.
 */
final class LibraryVersionCheck implements Check
{
    public function id(): string
    {
        return 'library.version';
    }

    public function run(Context $context): array
    {
        if ($context->libraries === []) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'library_metadata_unavailable'])];
        }
        if (array_filter($context->libraries, static fn (LibraryInfo $library): bool => $library->expected !== null) === []) {
            // No composer.dist.json on this site: nothing is wrong, there is only nothing to compare with.
            return [new Finding($this->id(), Severity::NotApplicable, null, ['count' => count($context->libraries), 'reason' => 'no_expected_versions'])];
        }
        $findings = [];
        $unknown  = [];
        $checked  = 0;
        foreach ($context->libraries as $library) {
            if ($library->expected === null) {
                continue;
            }
            $satisfied = self::state($library);
            if ($satisfied === null) {
                $unknown[] = $library->name;
                continue;
            }
            ++$checked;
            if (!$satisfied) {
                $findings[] = new Finding(
                    $this->id(),
                    Severity::Warning,
                    $library->name,
                    ['installed' => $library->installed, 'expected' => $library->expected],
                );
            }
        }
        if ($unknown !== []) {
            $findings[] = new Finding($this->id(), Severity::Unknown, '*', ['count' => count($unknown), 'packages' => implode(', ', $unknown), 'reason' => 'constraint_not_evaluated']);
        }
        if ($checked > 0 && array_filter($findings, static fn (Finding $f): bool => $f->severity === Severity::Warning) === []) {
            $findings[] = new Finding($this->id(), Severity::Passed, null, ['checked' => $checked]);
        }

        return $findings;
    }

    /**
     * true: meets the expected version, false: does not, null: not evaluated
     * (nothing expected, or a constraint this check does not understand).
     */
    public static function state(LibraryInfo $library): ?bool
    {
        if ($library->expected === null) {
            return null;
        }
        if ($library->installed === null) {
            return false;
        }

        return self::satisfiesCaret($library->installed, $library->expected);
    }

    public static function satisfiesCaret(string $installed, string $constraint): ?bool
    {
        if (preg_match('/^\^v?(\d+)(?:\.(\d+))?(?:\.(\d+))?$/', trim($constraint), $want) !== 1
            || preg_match('/^v?(\d+)\.(\d+)(?:\.(\d+))?(?:\.\d+)?(?:[-+].*)?$/', trim($installed), $have) !== 1) {
            return null;
        }
        $want = [(int) $want[1], (int) ($want[2] ?? 0), (int) ($want[3] ?? 0)];
        $have = [(int) $have[1], (int) $have[2], (int) ($have[3] ?? 0)];
        if ($have[0] !== $want[0]) {
            return false;
        }
        if ($want[0] === 0 && $have[1] !== $want[1]) {
            return false;
        }
        // As Composer reads it: ^0.0.3 allows 0.0.3 only.
        if ($want[0] === 0 && $want[1] === 0 && $have[2] !== $want[2]) {
            return false;
        }

        return ($have <=> $want) >= 0;
    }
}
