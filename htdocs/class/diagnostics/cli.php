<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot on the command line
 *
 * For the case where the control panel does not load. It reads mainfile.php
 * for paths and the database connection but does not start XOOPS: no session,
 * no Smarty, no module code. It prints the shareable report only.
 *
 *   php class/diagnostics/cli.php                         text report
 *   php class/diagnostics/cli.php --format=json           json | markdown | bbcode | text
 *   php class/diagnostics/cli.php --diff=before.json      compare a saved snapshot with now
 *   php class/diagnostics/cli.php --diff=a.json,b.json    compare two saved snapshots (no site needed)
 *
 * Exit code: 0 no critical finding, 1 at least one critical finding, 2 could not run.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\ContextFactory;
use Xoops\Diagnostics\Format\SnapshotDiff;
use Xoops\Diagnostics\Format\SnapshotFormatException;
use Xoops\Diagnostics\Format\SnapshotReader;
use Xoops\Diagnostics\Render\BbcodeRenderer;
use Xoops\Diagnostics\Render\JsonRenderer;
use Xoops\Diagnostics\Render\MarkdownRenderer;
use Xoops\Diagnostics\Render\TextRenderer;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/autoload.php';

$options = getopt('', ['format::', 'diff::', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "Usage: php cli.php [--format=text|json|markdown|bbcode] [--diff=before.json[,after.json]]\n");
    exit(0);
}
$format = is_string($options['format'] ?? null) ? $options['format'] : 'text';
if (!in_array($format, ['text', 'json', 'markdown', 'bbcode'], true)) {
    fwrite(STDERR, "Unknown format. Use text, json, markdown or bbcode.\n");
    exit(2);
}
$diffFiles = is_string($options['diff'] ?? null) && $options['diff'] !== '' ? explode(',', $options['diff'], 2) : [];

$readFile = static function (string $file): array {
    if (!is_file($file) || !is_readable($file)) {
        throw new SnapshotFormatException('Cannot read ' . $file);
    }

    return (new SnapshotReader())->read((string) file_get_contents($file));
};
$printDiff = static function (array $before, array $after): void {
    $changes = (new SnapshotDiff())->compare($before, $after);
    if ($changes === []) {
        fwrite(STDOUT, "No differences found.\n");

        return;
    }
    $show = static fn ($value): string => $value === null ? '-' : (is_bool($value) ? ($value ? 'yes' : 'no') : (string) $value);
    foreach ($changes as $change) {
        fwrite(STDOUT, sprintf(
            "[%-6s] %-8s %-44s %s -> %s%s\n",
            strtoupper($change->significance),
            $change->area,
            $change->key,
            $show($change->before),
            $show($change->after),
            $change->note !== '' ? '  (' . $change->note . ')' : '',
        ));
    }
};

try {
    if (count($diffFiles) === 2) {
        $printDiff($readFile($diffFiles[0]), $readFile($diffFiles[1]));
        exit(0);
    }

    $mainfile = dirname(__DIR__, 2) . '/mainfile.php';
    if (!is_file($mainfile)) {
        fwrite(STDERR, "mainfile.php not found. Run this script from inside a XOOPS installation.\n");
        exit(2);
    }
    $xoopsOption['nocommon'] = true;
    require $mainfile;
    if (!defined('XOOPS_ROOT_PATH') || !defined('XOOPS_PATH') || !defined('XOOPS_VAR_PATH')) {
        fwrite(STDERR, "mainfile.php did not define the XOOPS paths.\n");
        exit(2);
    }
    if (!defined('XOOPS_VERSION') && is_file(XOOPS_ROOT_PATH . '/include/version.php')) {
        include XOOPS_ROOT_PATH . '/include/version.php';
    }

    $snapshot = (new Collector())->snapshot(ContextFactory::fromCli());

    if (count($diffFiles) === 1) {
        $printDiff($readFile($diffFiles[0]), (new SnapshotReader())->read((new JsonRenderer())->render($snapshot)));
        exit(0);
    }

    fwrite(STDOUT, match ($format) {
        'json'     => (new JsonRenderer())->render($snapshot),
        'markdown' => (new MarkdownRenderer())->render($snapshot),
        'bbcode'   => (new BbcodeRenderer())->render($snapshot),
        default    => (new TextRenderer())->render($snapshot),
    });
    exit($snapshot->summary()['critical'] > 0 ? 1 : 0);
} catch (SnapshotFormatException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(2);
} catch (\Throwable $exception) {
    // The class only: messages can carry paths and credentials.
    fwrite(STDERR, 'The snapshot could not be generated (' . $exception::class . ").\n");
    exit(2);
}
