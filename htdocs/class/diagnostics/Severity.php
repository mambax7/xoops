<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

enum Severity: string
{
    case Critical = 'critical';
    case Warning  = 'warning';
    case Unknown  = 'unknown';
    case Passed   = 'passed';
    /** The check does not apply to this site. Shown, never counted as a result. */
    case NotApplicable = 'not_applicable';

    /** Sort key: the findings that need attention come first. */
    public function rank(): int
    {
        return match ($this) {
            self::Critical => 0,
            self::Warning  => 1,
            self::Unknown  => 2,
            self::Passed   => 3,
            self::NotApplicable => 4,
        };
    }

    public function needsAttention(): bool
    {
        return $this === self::Critical || $this === self::Warning;
    }
}
