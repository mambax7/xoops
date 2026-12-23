<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Render;

use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Messages;
use Xoops\Diagnostics\Severity;
use Xoops\Diagnostics\Snapshot;

/** Shared selection logic for the text formats, so they always agree on content. */
final class ReportLines
{
    /** Facts shown in the short header of a pasted report. */
    public const HEADLINE_FACTS = [
        'xoops.version'      => 'XOOPS',
        'php.version'        => 'PHP',
        'php.cli_version'    => 'PHP (CLI)',
        'php.sapi'           => 'Server API',
        'os.family'          => 'OS',
        'db.server'          => 'Database',
        'db.charset'         => 'Charset',
        'smarty.version'     => 'Smarty',
        'theme.front'        => 'Theme',
        'theme.admin'        => 'Admin theme',
        'theme.template_set' => 'Template set',
        'debug.mode'         => 'Debug mode',
    ];

    /** @return list<array{0: string, 1: string}> label and value */
    public static function headline(Snapshot $snapshot): array
    {
        $values = [];
        foreach ($snapshot->facts as $fact) {
            $values[$fact->id] = $fact->value;
        }
        $lines = [];
        foreach (self::HEADLINE_FACTS as $id => $label) {
            if (isset($values[$id]) && $values[$id] !== '') {
                $lines[] = [$label, is_bool($values[$id]) ? ($values[$id] ? 'yes' : 'no') : (string) $values[$id]];
            }
        }

        return $lines;
    }

    /** @return list<Finding> everything except Passed */
    public static function attention(Snapshot $snapshot): array
    {
        return array_values(array_filter(
            $snapshot->findings,
            static fn (Finding $finding): bool => $finding->severity !== Severity::Passed && $finding->severity !== Severity::NotApplicable,
        ));
    }

    public static function line(Finding $finding): string
    {
        $subject = $finding->subject !== null && $finding->subject !== '*' && !ctype_digit($finding->subject)
            ? ' (' . $finding->subject . ')'
            : '';

        return Messages::title($finding->id) . $subject . ': ' . Messages::message($finding);
    }

    public static function summaryLine(Snapshot $snapshot): string
    {
        $s = $snapshot->summary();

        return sprintf('%d critical, %d warning, %d unknown, %d passed', $s['critical'], $s['warning'], $s['unknown'], $s['passed'])
            . ($s['not_applicable'] > 0 ? sprintf(', %d not applicable', $s['not_applicable']) : '');
    }
}
