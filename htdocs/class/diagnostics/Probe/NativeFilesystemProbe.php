<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

final class NativeFilesystemProbe implements FilesystemProbe
{
    public function isDir(string $path): bool
    {
        return is_dir($path);
    }

    public function isFile(string $path): bool
    {
        return is_file($path);
    }

    public function isWritable(string $path): bool
    {
        return is_writable($path);
    }

    public function directoriesMatching(string $pattern): array
    {
        $found = glob($pattern, GLOB_ONLYDIR);

        return is_array($found) ? array_values($found) : [];
    }

    public function tree(string $path, int $maxEntries = 20000): ?array
    {
        if (!is_dir($path) || !is_readable($path)) {
            return null;
        }
        $bytes = 0;
        $files = 0;
        $seen  = 0;
        try {
            // SELF_FIRST: folders count against the limit too, so a tree of many
            // empty folders cannot run past it. A folder that cannot be opened
            // throws, and the whole measurement is then reported as unavailable
            // rather than as a total that leaves the folder out.
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST,
            );
            foreach ($iterator as $file) {
                if (++$seen > $maxEntries) {
                    return ['bytes' => $bytes, 'files' => $files, 'complete' => false];
                }
                if ($file->isFile() && !$file->isLink()) {
                    $bytes += (int) $file->getSize();
                    ++$files;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return ['bytes' => $bytes, 'files' => $files, 'complete' => true];
    }

    public function diskSpace(string $path): ?array
    {
        if (!function_exists('disk_free_space') || !function_exists('disk_total_space') || !is_dir($path)) {
            return null;
        }
        // Both functions warn where the host forbids them (open_basedir, disabled
        // quota access). The check reports that case as Unknown, so the warning is
        // swallowed here instead of reaching the page.
        set_error_handler(static fn (): bool => true);
        try {
            $free  = disk_free_space($path);
            $total = disk_total_space($path);
        } finally {
            restore_error_handler();
        }

        return is_float($free) && is_float($total) && $total > 0 ? ['free' => $free, 'total' => $total] : null;
    }
}
