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

/** For GitHub issues and discussions. */
final class MarkdownRenderer
{
    public function render(Snapshot $snapshot): string
    {
        $out   = ["### XOOPS Support Snapshot", '', '**' . ReportLines::summaryLine($snapshot) . '**', ''];
        $out[] = '| | |';
        $out[] = '|---|---|';
        foreach (ReportLines::headline($snapshot) as [$label, $value]) {
            $out[] = '| ' . $label . ' | ' . self::cell($value) . ' |';
        }
        $attention = ReportLines::attention($snapshot);
        if ($attention !== []) {
            $out[] = '';
            $out[] = '#### Findings';
            $out[] = '';
            foreach ($attention as $finding) {
                $out[] = '- **' . ucfirst($finding->severity->value) . '** `' . $finding->id . '` ' . self::cell(ReportLines::line($finding));
            }
        }
        if ($snapshot->modules !== []) {
            $out[] = '';
            $out[] = '#### Modules';
            $out[] = '';
            $out[] = '| Module | Installed | Files | Active |';
            $out[] = '|---|---|---|---|';
            foreach ($snapshot->modules as $module) {
                $out[] = sprintf(
                    '| %s | %s | %s | %s |',
                    self::cell($module->dirname),
                    self::cell($module->versionDb),
                    self::cell($module->versionFiles ?? 'unknown'),
                    $module->active ? 'yes' : 'no',
                );
            }
        }
        $out[] = '';
        $out[] = '_Generated ' . gmdate('Y-m-d H:i', $snapshot->generatedAt) . ' UTC, ' . $snapshot->runtime . '._';

        return implode("\n", $out) . "\n";
    }

    private static function cell(string $text): string
    {
        return str_replace(['|', "\n", "\r"], ['\\|', ' ', ''], $text);
    }
}
