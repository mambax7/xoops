<?php
/**
 * Writes the list of texts that a complete language pack translates.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * Usage: php tools/build-language-contract.php 2.8.0           writes the list
 *        php tools/build-language-contract.php 2.8.0 --check   only says whether it is up to date
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

$version = $argv[1] ?? '';
if (1 !== preg_match('/\A\d+\.\d+\.\d+\z/', $version)) {
    fwrite(STDERR, "Name the version, for example 2.8.0.\n");
    exit(2);
}
$root = dirname(__DIR__);
define('XOOPS_ROOT_PATH', $root . '/htdocs');
require $root . '/htdocs/xoops_lib/vendor/autoload.php';

$legacy = new \Xmf\I18n\Parser\LegacyDefineParser();
$arrays = new \Xmf\I18n\Parser\ArrayCatalogParser();
$constants = [];
// What a running site shows. The installer and the upgrade are gone by then, and site themes have packs of their own.
$skip = ['htdocs/install', 'htdocs/themes', 'htdocs/uploads', 'htdocs/xoops_data', 'htdocs/xoops_lib/vendor'];
$relative = static fn (SplFileInfo $file): string => str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    new RecursiveDirectoryIterator($root . '/htdocs', FilesystemIterator::SKIP_DOTS),
    static fn (SplFileInfo $file): bool => !in_array($relative($file), $skip, true),
));
foreach ($files as $file) {
    $path = $relative($file);
    if (1 !== preg_match('~/(?:language/english|locale/en(?:_US)?)(?:/.+)?\.php\z~', $path) || 'index.php' === $file->getFilename()) {
        continue;
    }
    // The same way in which LanguagePackValidator reads a pack.
    if (str_contains($path, '/locale/')) {
        $names = array_keys($arrays->parseFile($file->getPathname()));
    } else {
        $names = array_map(static fn (object $entry): string => $entry->key, $legacy->parseFile($file->getPathname()));
        $names = array_merge($names, array_diff(array_column($legacy->skippedDynamic(), 'name'), ['(dynamic)']));
    }
    foreach ($names as $name) {
        // The same text can be in several files; the first path in the alphabet names it.
        if (!isset($constants[$name]) || strcmp($path, $constants[$name]) < 0) {
            $constants[$name] = $path;
        }
    }
}
ksort($constants, SORT_STRING);
$list = json_encode([
    'core_version' => $version,
    'source' => 'English files of XOOPS, written by tools/build-language-contract.php',
    'total' => count($constants),
    'constants' => $constants,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

$target = $root . '/htdocs/class/language/contracts/' . $version . '/required-constants.json';
$current = is_file($target) ? json_decode((string) file_get_contents($target), true, 512, JSON_THROW_ON_ERROR)['constants'] : [];
$added = array_diff_key($constants, $current);
$removed = array_diff_key($current, $constants);
printf("%d texts, %d new, %d no longer used\n", count($constants), count($added), count($removed));
if (in_array('--check', $argv, true)) {
    exit([] === $added && [] === $removed ? 0 : 1);
}
if (strlen($list) !== file_put_contents($target, $list)) {
    fwrite(STDERR, "Could not write {$target}\n");
    exit(1);
}
