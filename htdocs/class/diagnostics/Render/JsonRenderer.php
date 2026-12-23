<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Render;

use Xoops\Diagnostics\Messages;
use Xoops\Diagnostics\Snapshot;

/**
 * The shareable report, format version 1. Everything written here is on the
 * allowlist; admin-only evidence never reaches this class's output.
 */
final class JsonRenderer
{
    /** @return array<string, mixed> */
    public function document(Snapshot $snapshot, ?string $siteUrl = null): array
    {
        $facts = [];
        foreach ($snapshot->facts as $fact) {
            $facts[] = ['id' => $fact->id, 'value' => $fact->value];
        }
        $modules = [];
        foreach ($snapshot->modules as $module) {
            $modules[] = [
                'dirname'       => $module->dirname,
                'active'        => $module->active,
                'version_db'    => $module->versionDb,
                'version_files' => $module->versionFiles,
                'min_php'       => $module->minPhp,
                'min_xoops'     => $module->minXoops,
                'min_db'        => $module->minDb,
            ];
        }
        $libraries = [];
        foreach ($snapshot->libraries as $library) {
            $libraries[] = ['name' => $library->name, 'installed' => $library->installed, 'expected' => $library->expected];
        }
        $findings = [];
        foreach ($snapshot->findings as $finding) {
            $row = ['id' => $finding->id, 'severity' => $finding->severity->value];
            if ($finding->subject !== null) {
                $row['subject'] = $finding->subject;
            }
            if ($finding->evidence !== []) {
                $row['evidence'] = $finding->evidence;
            }
            $row['message'] = Messages::message($finding);
            $findings[]     = $row;
        }

        return [
            'schema'         => Snapshot::SCHEMA,
            'format_version' => Snapshot::FORMAT_VERSION,
            'generated_at'   => gmdate('Y-m-d\TH:i:s\Z', $snapshot->generatedAt),
            'runtime'        => $snapshot->runtime,
            'site_url'       => $siteUrl,
            'summary'        => $snapshot->summary(),
            'facts'          => $facts,
            'modules'        => $modules,
            'libraries'      => $libraries,
            'findings'       => $findings,
        ];
    }

    public function render(Snapshot $snapshot, ?string $siteUrl = null): string
    {
        return json_encode(
            $this->document($snapshot, $siteUrl),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        ) . "\n";
    }
}
