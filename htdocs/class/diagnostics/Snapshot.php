<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

final readonly class Snapshot
{
    public const SCHEMA         = 'xoops-support-snapshot';
    public const FORMAT_VERSION = 1;

    /**
     * @param list<Fact>        $facts
     * @param list<Finding>     $findings  sorted by severity, then in check order
     * @param list<ModuleInfo>  $modules
     * @param list<LibraryInfo> $libraries
     */
    public function __construct(
        public int $generatedAt,
        public string $runtime,
        public array $facts,
        public array $findings,
        public array $modules,
        public array $libraries,
    ) {
    }

    /** @return array{critical: int, warning: int, passed: int, unknown: int, not_applicable: int} */
    public function summary(): array
    {
        $summary = ['critical' => 0, 'warning' => 0, 'passed' => 0, 'unknown' => 0, 'not_applicable' => 0];
        foreach ($this->findings as $finding) {
            ++$summary[$finding->severity->value];
        }

        return $summary;
    }
}
