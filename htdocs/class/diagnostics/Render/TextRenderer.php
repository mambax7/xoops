<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Render;

use Xoops\Diagnostics\Snapshot;

/** Plain text for the command line and for e-mail. */
final class TextRenderer
{
    public function render(Snapshot $snapshot): string
    {
        $out = ['XOOPS Support Snapshot', str_repeat('=', 22), ReportLines::summaryLine($snapshot), ''];
        foreach (ReportLines::headline($snapshot) as [$label, $value]) {
            $out[] = sprintf('%-14s %s', $label, $value);
        }
        $attention = ReportLines::attention($snapshot);
        if ($attention !== []) {
            $out[] = '';
            $out[] = 'Findings';
            $out[] = '--------';
            foreach ($attention as $finding) {
                $out[] = sprintf('[%-8s] %s', strtoupper($finding->severity->value), ReportLines::line($finding));
                $out[] = sprintf('%11s%s', '', $finding->id);
            }
        }
        if ($snapshot->modules !== []) {
            $out[] = '';
            $out[] = 'Modules';
            $out[] = '-------';
            foreach ($snapshot->modules as $module) {
                $out[] = sprintf(
                    '%-20s %-14s files %-14s %s',
                    $module->dirname,
                    $module->versionDb,
                    $module->versionFiles ?? 'unknown',
                    $module->active ? '' : 'inactive',
                );
            }
        }
        $out[] = '';
        $out[] = 'Generated ' . gmdate('Y-m-d H:i', $snapshot->generatedAt) . ' UTC, ' . $snapshot->runtime . '.';

        return implode("\n", array_map('rtrim', $out)) . "\n";
    }
}
