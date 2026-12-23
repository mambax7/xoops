<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * Runs checks and assembles a snapshot. Read-only: it changes no setting and
 * makes no network request.
 */
final class Collector
{
    public function __construct(private readonly float $timeBudgetSeconds = 5.0)
    {
    }

    /**
     * @param list<Check> $checks
     * @return list<Finding> in check order
     */
    public function run(Context $context, array $checks): array
    {
        $findings = [];
        $started  = microtime(true);
        foreach ($checks as $check) {
            $id = 'check.invalid';
            try {
                $id = $check->id();
                // A budget of 0 switches the limit off.
                if ($this->timeBudgetSeconds > 0 && microtime(true) - $started > $this->timeBudgetSeconds) {
                    $findings[] = new Finding($id, Severity::Unknown, null, ['reason' => 'time_budget_exceeded']);
                    continue;
                }
                $result = $check->run($context);
                if ($result === []) {
                    $findings[] = new Finding($id, Severity::Unknown, null, ['reason' => 'check_returned_nothing']);
                    continue;
                }
                foreach ($result as $finding) {
                    $findings[] = $finding instanceof Finding
                        ? $finding
                        : new Finding($id, Severity::Unknown, null, ['reason' => 'check_returned_invalid_result']);
                }
            } catch (\Throwable $exception) {
                // The class name only: exception messages can carry paths and SQL.
                $findings[] = new Finding($id, Severity::Unknown, null, ['reason' => 'check_failed', 'error' => $exception::class]);
            }
        }

        return $findings;
    }

    public function snapshot(Context $context): Snapshot
    {
        $findings = $this->run($context, CheckRegistry::all($context));
        // Stable sort: severity first, check order within a severity.
        usort($findings, static fn (Finding $a, Finding $b): int => $a->severity->rank() <=> $b->severity->rank());

        return new Snapshot(
            $context->now,
            $context->runtime,
            FactCollector::collect($context),
            $findings,
            $context->modules,
            $context->libraries,
        );
    }
}
