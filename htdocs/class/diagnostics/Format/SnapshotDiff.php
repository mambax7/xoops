<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Format;

/**
 * Compares two snapshot documents (as returned by SnapshotReader) and ranks
 * what changed.
 *
 * What is never reported: the generation time, the summary counts (they are
 * derived from the findings), message wording, and the order of entries.
 * Entries are matched by identity (fact ID, module dirname, package name,
 * finding ID plus subject), never by position.
 *
 * What decides significance:
 *  - Versions: a major or minor step is high, a patch step is medium.
 *  - Settings that change how the site behaves (template set, SQL mode,
 *    character set, debug mode, server API, session handler) are high.
 *  - A finding that becomes or appears as Critical or Warning is high. One
 *    that is resolved is medium. Movement in and out of Unknown is low.
 *  - A value that one side did not record (null) is not a change.
 *  - When one report came from the web and the other from the command line,
 *    differences that the runtime alone explains are low.
 */
final class SnapshotDiff
{
    private const VERSION_FACTS = ['xoops.version', 'php.version', 'php.cli_version', 'db.server', 'smarty.version'];
    private const HIGH_FACTS    = [
        'theme.template_set', 'db.sql_mode', 'db.charset', 'db.collation', 'php.sapi', 'debug.mode',
        'session.handler', 'xoops.environment', 'debug.error_screen', 'debug.file', 'preloads.modules',
    ];
    private const RANK = ['critical' => 0, 'warning' => 1, 'unknown' => 2, 'passed' => 3, 'not_applicable' => 4];

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return list<Change> most significant first
     */
    public function compare(array $before, array $after): array
    {
        $crossRuntime = ($before['runtime'] ?? null) !== ($after['runtime'] ?? null);
        $changes      = [];
        if ($crossRuntime) {
            $changes[] = new Change(
                'report',
                'runtime',
                (string) $before['runtime'],
                (string) $after['runtime'],
                Change::LOW,
                'One report is from the web, one from the command line. Request-dependent checks differ for that reason alone.',
            );
        }
        array_push(
            $changes,
            ...$this->facts($before['facts'], $after['facts'], $crossRuntime),
            ...$this->modules($before['modules'], $after['modules']),
            ...$this->libraries($before['libraries'], $after['libraries'], $crossRuntime),
            ...$this->findings($before['findings'], $after['findings'], $crossRuntime),
        );
        usort($changes, static fn (Change $a, Change $b): int => [$a->rank(), $a->area, $a->key] <=> [$b->rank(), $b->area, $b->key]);

        return $changes;
    }

    /** "high" for a major or minor step, "medium" otherwise. */
    public static function versionStep(string $before, string $after): string
    {
        $parse = static function (string $version): ?array {
            return preg_match('/(\d+)\.(\d+)/', $version, $m) === 1 ? [(int) $m[1], (int) $m[2]] : null;
        };
        $a = $parse($before);
        $b = $parse($after);

        return $a === null || $b === null || $a !== $b ? Change::HIGH : Change::MEDIUM;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return list<Change>
     */
    private function facts(array $before, array $after, bool $crossRuntime): array
    {
        $old     = array_column($before, 'value', 'id');
        $new     = array_column($after, 'value', 'id');
        $changes = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $id) {
            $id = (string) $id;
            $a  = $old[$id] ?? null;
            $b  = $new[$id] ?? null;
            if ($a === $b || $a === null || $b === null) {
                // Not recorded on one side: either an older format or a runtime that cannot see it.
                continue;
            }
            if (in_array($id, self::VERSION_FACTS, true)) {
                $significance = self::versionStep((string) $a, (string) $b);
            } elseif ($crossRuntime && $id === 'php.sapi') {
                $significance = Change::LOW;
            } else {
                $significance = in_array($id, self::HIGH_FACTS, true) ? Change::HIGH : Change::MEDIUM;
            }
            $changes[] = new Change('fact', $id, $a, $b, $significance);
        }

        return $changes;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return list<Change>
     */
    private function modules(array $before, array $after): array
    {
        $old     = array_column($before, null, 'dirname');
        $new     = array_column($after, null, 'dirname');
        $changes = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $dirname) {
            $dirname = (string) $dirname;
            $a       = $old[$dirname] ?? null;
            $b       = $new[$dirname] ?? null;
            if ($a === null) {
                $changes[] = new Change('module', $dirname, null, (string) $b['version_db'], Change::HIGH, 'Module added');
                continue;
            }
            if ($b === null) {
                $changes[] = new Change('module', $dirname, (string) $a['version_db'], null, Change::HIGH, 'Module removed');
                continue;
            }
            if ($a['active'] !== $b['active']) {
                $changes[] = new Change('module', $dirname . ' active', (bool) $a['active'], (bool) $b['active'], Change::HIGH);
            }
            foreach (['version_db' => 'installed version', 'version_files' => 'files version'] as $field => $label) {
                $x = $a[$field] ?? null;
                $y = $b[$field] ?? null;
                if ($x !== null && $y !== null && $x !== $y) {
                    $changes[] = new Change('module', $dirname . ' ' . $label, (string) $x, (string) $y, self::versionStep((string) $x, (string) $y));
                }
            }
            foreach (['min_php', 'min_xoops'] as $field) {
                $x = $a[$field] ?? null;
                $y = $b[$field] ?? null;
                if ($x !== null && $y !== null && $x !== $y) {
                    $changes[] = new Change('module', $dirname . ' ' . $field, (string) $x, (string) $y, Change::LOW);
                }
            }
            // A null map came from a migration or the command line: not recorded, so not compared.
            $x = $a['min_db'] ?? null;
            $y = $b['min_db'] ?? null;
            if (is_array($x) && is_array($y)) {
                foreach (array_unique([...array_keys($x), ...array_keys($y)]) as $engine) {
                    if (($x[$engine] ?? null) !== ($y[$engine] ?? null)) {
                        $changes[] = new Change('module', $dirname . ' min_db ' . $engine, $x[$engine] ?? null, $y[$engine] ?? null, Change::LOW);
                    }
                }
            }
        }

        return $changes;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return list<Change>
     */
    private function libraries(array $before, array $after, bool $crossRuntime): array
    {
        $old     = array_column($before, null, 'name');
        $new     = array_column($after, null, 'name');
        $changes = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $name) {
            $name = (string) $name;
            $a    = $old[$name]['installed'] ?? null;
            $b    = $new[$name]['installed'] ?? null;
            if ($name === 'php' && $crossRuntime) {
                continue; // the web server's PHP is only recorded by a web report
            }
            if (!isset($old[$name])) {
                $changes[] = new Change('library', $name, null, $b, Change::MEDIUM, 'Library added');
            } elseif (!isset($new[$name])) {
                $changes[] = new Change('library', $name, $a, null, Change::MEDIUM, 'Library removed');
            } elseif ($a !== null && $b !== null && $a !== $b) {
                $changes[] = new Change('library', $name, (string) $a, (string) $b, self::versionStep((string) $a, (string) $b));
            }
        }

        return $changes;
    }

    /**
     * @param list<array<string, mixed>> $before
     * @param list<array<string, mixed>> $after
     * @return list<Change>
     */
    private function findings(array $before, array $after, bool $crossRuntime): array
    {
        $index = static function (array $findings): array {
            $map = [];
            foreach ($findings as $finding) {
                $map[$finding['id'] . (isset($finding['subject']) ? ' (' . $finding['subject'] . ')' : '')] = $finding;
            }

            return $map;
        };
        $old     = $index($before);
        $new     = $index($after);
        $changes = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $key = (string) $key;
            $a   = $old[$key]['severity'] ?? null;
            $b   = $new[$key]['severity'] ?? null;
            // A check reports problems per subject ("module.update_pending (publisher)")
            // and a single Passed without one when nothing is wrong. Read the pair
            // as one transition, not as an entry that vanished plus one that appeared.
            $id      = (string) ($old[$key]['id'] ?? $new[$key]['id']);
            $subject = $old[$key]['subject'] ?? $new[$key]['subject'] ?? null;
            if ($subject === null && ($a === null || $b === null) && ($a ?? $b) === 'passed') {
                continue;
            }
            if ($subject !== null) {
                $a ??= isset($old[$id]) && $old[$id]['severity'] === 'passed' ? 'passed' : null;
                $b ??= isset($new[$id]) && $new[$id]['severity'] === 'passed' ? 'passed' : null;
            }
            if ($a === $b) {
                // Details of a passed check (how many items it looked at) are not news.
                if ($a !== 'passed' && ($old[$key]['evidence'] ?? []) != ($new[$key]['evidence'] ?? [])) {
                    $changes[] = new Change('finding', $key, $a, $b, Change::LOW, 'Same result, different details');
                }
                continue;
            }
            $changes[] = new Change('finding', $key, $a, $b, self::findingSignificance($a, $b, $crossRuntime), self::findingNote($a, $b));
        }

        return $changes;
    }

    private static function findingSignificance(?string $before, ?string $after, bool $crossRuntime): string
    {
        $attention = static fn (?string $severity): bool => $severity === 'critical' || $severity === 'warning';
        if ($crossRuntime && ($before === 'unknown' || $after === 'unknown')) {
            return Change::LOW;
        }
        if ($attention($after) && ($before === null || self::RANK[$after] < self::RANK[$before])) {
            return Change::HIGH;
        }
        if ($attention($before)) {
            return Change::MEDIUM;
        }

        return Change::LOW;
    }

    private static function findingNote(?string $before, ?string $after): string
    {
        $attention = static fn (?string $severity): bool => $severity === 'critical' || $severity === 'warning';

        return match (true) {
            $attention($after) && !$attention($before)                               => 'New problem',
            $attention($after) && self::RANK[$after] < self::RANK[(string) $before]   => 'Got worse',
            $attention($before) && $after === 'passed'                               => 'Resolved',
            $attention($before) && $after === null                                   => 'No longer reported',
            $attention($before) && $attention($after)                                => 'Improved',
            $after === 'unknown'                                                     => 'Can no longer be decided',
            default                                                                  => '',
        };
    }
}
