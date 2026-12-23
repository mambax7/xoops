<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Format;

use Xoops\Diagnostics\Snapshot;

/**
 * Reads an exported snapshot of any supported format version and returns it in
 * the current version's shape, so everything downstream (the comparison, the
 * screens) handles one shape only.
 *
 * Rules for the format:
 *  - Any change to the set of fields is a new format version. A version never
 *    gains optional fields quietly; that is what keeps the allowlist testable.
 *  - Each new version ships one migration from the version before it. A file
 *    that is several versions old is brought forward one step at a time.
 *  - A migration fills what the old version did not record with null. The
 *    comparison treats null as "not recorded" and does not report it as a change.
 *  - A file written by a newer XOOPS is refused with a clear message. Guessing
 *    at fields that are not understood would compare the wrong things.
 */
final class SnapshotReader
{
    private const TOP_LEVEL = [
        'schema', 'format_version', 'generated_at', 'runtime', 'site_url',
        'summary', 'facts', 'modules', 'libraries', 'findings',
    ];
    private const SEVERITIES = ['critical', 'warning', 'unknown', 'passed', 'not_applicable'];
    private const MAX_BYTES  = 1048576;

    /**
     * @param array<int, callable(array<string, mixed>): array<string, mixed>> $migrations
     *        keyed by the version they read; each returns the next version's shape
     */
    public function __construct(
        private readonly array $migrations = [],
        private readonly int $currentVersion = Snapshot::FORMAT_VERSION,
    ) {
    }

    /**
     * @return array<string, mixed> the document in the current format version
     */
    public function read(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new SnapshotFormatException('The file is too large to be a support snapshot.');
        }
        try {
            $document = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new SnapshotFormatException('The text is not valid JSON.');
        }
        if (!is_array($document) || ($document['schema'] ?? null) !== Snapshot::SCHEMA) {
            throw new SnapshotFormatException('This is not a XOOPS support snapshot.');
        }
        $version = $document['format_version'] ?? null;
        if (!is_int($version) || $version < 1) {
            throw new SnapshotFormatException('The snapshot has no valid format version.');
        }
        if ($version > $this->currentVersion) {
            throw new SnapshotFormatException(sprintf(
                'This snapshot uses format version %d. This XOOPS reads up to version %d. Compare it on the newer site.',
                $version,
                $this->currentVersion,
            ));
        }
        $original = $version;
        while ($version < $this->currentVersion) {
            if (!isset($this->migrations[$version])) {
                throw new SnapshotFormatException(sprintf('Format version %d can no longer be read.', $version));
            }
            $document = ($this->migrations[$version])($document);
            ++$version;
            $document['format_version'] = $version;
        }
        $document = $this->validate($document);
        $document['read_from_version'] = $original;

        return $document;
    }

    /**
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    private function validate(array $document): array
    {
        $unexpected = array_diff(array_keys($document), self::TOP_LEVEL);
        if ($unexpected !== []) {
            throw new SnapshotFormatException('Unexpected field: ' . implode(', ', array_map('strval', $unexpected)));
        }
        foreach (['generated_at', 'runtime', 'facts', 'modules', 'libraries', 'findings'] as $required) {
            if (!array_key_exists($required, $document)) {
                throw new SnapshotFormatException('Missing field: ' . $required);
            }
        }
        if (!in_array($document['runtime'], ['web', 'cli'], true)) {
            throw new SnapshotFormatException('Invalid runtime.');
        }
        foreach (['facts', 'modules', 'libraries', 'findings'] as $list) {
            if (!is_array($document[$list]) || !array_is_list($document[$list])) {
                throw new SnapshotFormatException('Field "' . $list . '" must be a list.');
            }
        }
        // Every field is checked for its type as well: the comparison works on
        // these values directly, and a list where a text belongs must end in a
        // clear refusal, not in an error page.
        if (!is_string($document['generated_at'])) {
            throw new SnapshotFormatException('Invalid "generated_at".');
        }
        foreach (['xoops_version', 'site_url'] as $optional) {
            if (isset($document[$optional]) && !is_string($document[$optional])) {
                throw new SnapshotFormatException('Invalid "' . $optional . '".');
            }
        }
        if (isset($document['summary']) && !is_array($document['summary'])) {
            throw new SnapshotFormatException('Invalid "summary".');
        }
        foreach ($document['facts'] as $fact) {
            $this->shape($fact, 'fact', ['id', 'value'], ['id']);
            $this->text($fact['id'], 'fact id');
            $this->scalar($fact['value'] ?? null, 'fact value');
        }
        foreach ($document['modules'] as $module) {
            $this->shape(
                $module,
                'module',
                ['dirname', 'active', 'version_db', 'version_files', 'min_php', 'min_xoops', 'min_db'],
                ['dirname', 'active', 'version_db'],
            );
            $this->text($module['dirname'], 'module dirname');
            if (!is_bool($module['active'])) {
                throw new SnapshotFormatException('A module "active" value is not true or false.');
            }
            foreach (['version_db', 'version_files', 'min_php', 'min_xoops'] as $field) {
                $this->optionalText($module[$field] ?? null, 'module ' . $field);
            }
            $minDb = $module['min_db'] ?? null;
            if ($minDb !== null) {
                if (!is_array($minDb)) {
                    throw new SnapshotFormatException('A module "min_db" value is not a map.');
                }
                foreach ($minDb as $version) {
                    $this->optionalText($version, 'module min_db version');
                }
            }
        }
        foreach ($document['libraries'] as $library) {
            $this->shape($library, 'library', ['name', 'installed', 'expected'], ['name']);
            $this->text($library['name'], 'library name');
            $this->optionalText($library['installed'] ?? null, 'library installed version');
            $this->optionalText($library['expected'] ?? null, 'library expected version');
        }
        foreach ($document['findings'] as $finding) {
            $this->shape($finding, 'finding', ['id', 'severity', 'subject', 'evidence', 'message'], ['id', 'severity']);
            $this->text($finding['id'], 'finding id');
            if (!in_array($finding['severity'], self::SEVERITIES, true)) {
                throw new SnapshotFormatException('Invalid severity in a finding.');
            }
            $this->optionalText($finding['subject'] ?? null, 'finding subject');
            $this->optionalText($finding['message'] ?? null, 'finding message');
            $evidence = $finding['evidence'] ?? [];
            if (!is_array($evidence)) {
                throw new SnapshotFormatException('A finding "evidence" value is not a map.');
            }
            foreach ($evidence as $value) {
                $this->scalar($value, 'evidence value');
            }
        }

        return $document;
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $required
     */
    private function shape(mixed $item, string $what, array $allowed, array $required): void
    {
        if (!is_array($item)) {
            throw new SnapshotFormatException('Invalid ' . $what . ' entry.');
        }
        if (array_diff(array_keys($item), $allowed) !== []) {
            throw new SnapshotFormatException('Unexpected field in a ' . $what . ' entry.');
        }
        foreach ($required as $key) {
            if (!array_key_exists($key, $item)) {
                throw new SnapshotFormatException('A ' . $what . ' entry is missing "' . $key . '".');
            }
        }
    }

    private function text(mixed $value, string $what): void
    {
        if (!is_string($value) || $value === '') {
            throw new SnapshotFormatException('A ' . $what . ' is not a text.');
        }
    }

    private function optionalText(mixed $value, string $what): void
    {
        if ($value !== null && !is_string($value)) {
            throw new SnapshotFormatException('A ' . $what . ' is not a text.');
        }
    }

    private function scalar(mixed $value, string $what): void
    {
        if (!(is_scalar($value) || $value === null)) {
            throw new SnapshotFormatException('A ' . $what . ' is not a plain value.');
        }
    }
}
