<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * Installed and expected library versions, read from Composer's metadata files
 * as data. No Composer class is loaded and nothing is requested from the network.
 */
final class LibraryReader
{
    /**
     * @return list<LibraryInfo>
     */
    /**
     * @param list<string> $otherFolders further places to look for composer.dist.json,
     *                                   for example the folder above the web root of a Git checkout
     */
    public static function read(string $libPath, array $otherFolders = []): array
    {
        $installed = self::json($libPath . '/vendor/composer/installed.json');
        $expected  = self::expected($libPath, $otherFolders);
        if ($installed === null && $expected === null) {
            return [];
        }
        $versions = [];
        foreach ((array) ($installed['packages'] ?? $installed ?? []) as $package) {
            if (is_array($package) && isset($package['name'], $package['version']) && is_string($package['name'])) {
                $versions[$package['name']] = ltrim((string) $package['version'], 'v');
            }
        }
        $libraries = [];
        if ($expected === null) {
            // No composer.dist.json: the file was removed, or the site was not built from a
            // release package, which has it in xoops_lib. The installed libraries are
            // still listed, without an expected version; development tools are left out.
            $development = array_flip(array_filter((array) ($installed['dev-package-names'] ?? []), 'is_string'));
            foreach ($versions as $name => $version) {
                if (!isset($development[$name])) {
                    $libraries[] = new LibraryInfo($name, $version, null);
                }
            }
            usort($libraries, static fn (LibraryInfo $a, LibraryInfo $b): int => strcmp($a->name, $b->name));

            return $libraries;
        }
        foreach ((array) ($expected['require'] ?? []) as $name => $constraint) {
            if (!is_string($name) || !str_contains($name, '/')) {
                continue; // php and ext-* are platform requirements, not libraries
            }
            $libraries[] = new LibraryInfo($name, $versions[$name] ?? null, is_string($constraint) ? $constraint : null);
        }

        return $libraries;
    }

    /** @param list<string> $otherFolders */
    public static function platformPhp(string $libPath, array $otherFolders = []): ?string
    {
        $expected   = self::expected($libPath, $otherFolders);
        $constraint = $expected['require']['php'] ?? null;

        return is_string($constraint) ? $constraint : null;
    }

    /**
     * @param list<string> $otherFolders
     * @return array<mixed>|null
     */
    private static function expected(string $libPath, array $otherFolders): ?array
    {
        foreach ([$libPath, ...$otherFolders] as $folder) {
            $data = self::json($folder . '/composer.dist.json');
            if ($data !== null) {
                return $data;
            }
        }

        return null;
    }

    /** @return array<mixed>|null */
    private static function json(string $file): ?array
    {
        // A warning must not reach the output: it would break a JSON report on the command line.
        // That includes the one open_basedir raises for a folder PHP may not look into.
        set_error_handler(static fn (): bool => true);
        try {
            $text = is_file($file) && filesize($file) <= 4194304 ? file_get_contents($file) : null;
        } finally {
            restore_error_handler();
        }
        $data = is_string($text) ? json_decode($text, true) : null;

        return is_array($data) ? $data : null;
    }
}
