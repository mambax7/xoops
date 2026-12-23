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
 * Reads version data from xoops_version.php as text, without executing it.
 *
 * Used on the command line, where module language constants are not loaded and
 * including the file could fail. It understands literal values only; anything
 * computed is reported as not readable, which the checks treat as Unknown.
 */
final class StaticModuleReader
{
    public function __construct(private readonly string $rootPath, private readonly string $libPath)
    {
    }

    /** @return array{version: ?string, min_php: ?string, min_xoops: ?string} */
    public function read(string $dirname): array
    {
        $empty = ['version' => null, 'min_php' => null, 'min_xoops' => null];
        if (preg_match('/^[A-Za-z0-9_\-]+$/', $dirname) !== 1) {
            return $empty;
        }
        $result = $empty;
        foreach ([$this->rootPath . '/modules/' . $dirname, $this->libPath . '/modules/' . $dirname] as $directory) {
            $file = $directory . '/xoops_version.php';
            if (!is_file($file) || filesize($file) > 524288) {
                continue;
            }
            $source = (string) file_get_contents($file);
            foreach (array_keys($result) as $key) {
                $result[$key] ??= self::literal($source, $key);
            }
        }

        return $result;
    }

    public function hasPreload(string $dirname): bool
    {
        $found = glob($this->rootPath . '/modules/' . $dirname . '/preloads/*.php');

        return is_array($found) && array_filter($found, static fn (string $f): bool => basename($f) !== 'index.php') !== [];
    }

    private static function literal(string $source, string $key): ?string
    {
        $quoted = preg_quote($key, '/');
        $value  = '(?:([\'"])(?<text>[^\'"\r\n]*)\1|(?<number>\d+(?:\.\d+)*))';
        $forms  = [
            '/\$modversion\[\s*[\'"]' . $quoted . '[\'"]\s*\]\s*=\s*' . $value . '\s*;/',
            '/^\s*[\'"]' . $quoted . '[\'"]\s*=>\s*' . $value . '\s*,/m',
        ];
        foreach ($forms as $pattern) {
            if (preg_match($pattern, $source, $match) === 1) {
                $found = ($match['text'] ?? '') !== '' ? $match['text'] : ($match['number'] ?? '');

                return $found === '' ? null : $found;
            }
        }

        return null;
    }
}
