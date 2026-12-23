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
    public static function read(string $libPath): array
    {
        $installed = self::json($libPath . '/vendor/composer/installed.json');
        $expected  = self::json($libPath . '/composer.dist.json');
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
        foreach ((array) ($expected['require'] ?? []) as $name => $constraint) {
            if (!is_string($name) || !str_contains($name, '/')) {
                continue; // php and ext-* are platform requirements, not libraries
            }
            $libraries[] = new LibraryInfo($name, $versions[$name] ?? null, is_string($constraint) ? $constraint : null);
        }

        return $libraries;
    }

    public static function platformPhp(string $libPath): ?string
    {
        $expected   = self::json($libPath . '/composer.dist.json');
        $constraint = $expected['require']['php'] ?? null;

        return is_string($constraint) ? $constraint : null;
    }

    /** @return array<mixed>|null */
    private static function json(string $file): ?array
    {
        if (!is_file($file) || filesize($file) > 4194304) {
            return null;
        }
        // A warning must not reach the output: it would break a JSON report on the command line.
        set_error_handler(static fn (): bool => true);
        try {
            $text = file_get_contents($file);
        } finally {
            restore_error_handler();
        }
        $data = is_string($text) ? json_decode($text, true) : null;

        return is_array($data) ? $data : null;
    }
}
