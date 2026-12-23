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

/** For the XOOPS forums. XOOPS BBCode has no [list]/[*]; lists are [ol][li]. */
final class BbcodeRenderer
{
    public function render(Snapshot $snapshot): string
    {
        $out   = ['[size=large][b]XOOPS Support Snapshot[/b][/size]', '', '[b]' . ReportLines::summaryLine($snapshot) . '[/b]', ''];
        $out[] = '[ol]';
        foreach (ReportLines::headline($snapshot) as [$label, $value]) {
            $out[] = '[li][b]' . $label . ':[/b] ' . self::text($value) . '[/li]';
        }
        $out[]     = '[/ol]';
        $attention = ReportLines::attention($snapshot);
        if ($attention !== []) {
            $out[] = '';
            $out[] = '[size=large][b]Findings[/b][/size]';
            $out[] = '[ol]';
            foreach ($attention as $finding) {
                $out[] = '[li][b]' . ucfirst($finding->severity->value) . '[/b] (' . $finding->id . ') ' . self::text(ReportLines::line($finding)) . '[/li]';
            }
            $out[] = '[/ol]';
        }
        if ($snapshot->modules !== []) {
            $out[] = '';
            $out[] = '[size=large][b]Modules[/b][/size]';
            $out[] = '[ol]';
            foreach ($snapshot->modules as $module) {
                $files = $module->versionFiles ?? 'unknown';
                $out[] = '[li]' . self::text($module->dirname) . ' ' . self::text($module->versionDb)
                    . ($files !== $module->versionDb ? ' (files: ' . self::text($files) . ')' : '')
                    . ($module->active ? '' : ' (inactive)') . '[/li]';
            }
            $out[] = '[/ol]';
        }
        $out[] = '';
        $out[] = '[i]Generated ' . gmdate('Y-m-d H:i', $snapshot->generatedAt) . ' UTC, ' . $snapshot->runtime . '.[/i]';

        return implode("\n", $out) . "\n";
    }

    private static function text(string $text): string
    {
        return str_replace(['[', ']'], ['(', ')'], $text);
    }
}
