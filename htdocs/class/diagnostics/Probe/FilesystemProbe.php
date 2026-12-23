<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

interface FilesystemProbe
{
    public function isDir(string $path): bool;

    public function isFile(string $path): bool;

    public function isWritable(string $path): bool;

    /**
     * @return list<string> directories matching a glob pattern
     */
    public function directoriesMatching(string $pattern): array;

    /**
     * Size and file count below a directory. The walk stops after $maxEntries
     * so a huge tree cannot stall the report; "complete" is false then.
     *
     * @return array{bytes: int, files: int, complete: bool}|null null when the directory cannot be read
     */
    public function tree(string $path, int $maxEntries = 20000): ?array;

    /**
     * @return array{free: float, total: float}|null bytes on the volume holding $path
     */
    public function diskSpace(string $path): ?array;
}
