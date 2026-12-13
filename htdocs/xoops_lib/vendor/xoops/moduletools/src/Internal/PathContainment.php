<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

use Xoops\Helpers\Utility\Filesystem;

/**
 * Whether one directory lies inside another, for recursive copies that must never walk
 * their own output, and whether a file operation stays inside an allowed base.
 *
 * @internal
 */
final class PathContainment
{
    public static function isAllowedPath(string $path, ?string $allowedBasePath): bool
    {
        if (!self::isSafePath($path)) {
            return false;
        }
        if ($allowedBasePath !== null) {
            return Filesystem::isWithin($path, $allowedBasePath);
        }
        foreach (['XOOPS_ROOT_PATH', 'XOOPS_UPLOAD_PATH'] as $constant) {
            if (defined($constant) && Filesystem::isWithin($path, (string) constant($constant))) {
                return true;
            }
        }
        return false;
    }

    /**
     * A symlink, or a Windows junction: PHP reports a junction as is_dir() but not is_link(),
     * and its filetype() as "unknown".
     */
    public static function isLink(string $path): bool
    {
        return \is_link($path) || 'unknown' === @\filetype($path);
    }

    /**
     * Whether `$path` is `$root` or below it. On Windows a backslash separates directories and
     * paths compare case-insensitively; elsewhere a backslash is an ordinary file-name character.
     */
    public static function isInside(string $path, string $root): bool
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            $path = \rtrim(\str_replace('\\', '/', $path), '/') . '/';
            $root = \rtrim(\str_replace('\\', '/', $root), '/') . '/';

            return 0 === \strncasecmp($path, $root, \strlen($root));
        }

        return \str_starts_with(\rtrim($path, '/') . '/', \rtrim($root, '/') . '/');
    }

    /**
     * Whether the existing directory `$path` is `$root` or below it, by device and inode, so a
     * case-insensitive filesystem (macOS APFS) cannot hide containment behind another spelling.
     * `$path` must be resolved (realpath): lexical ancestors of a link can skip the physical root.
     */
    public static function isInsideByIdentity(string $path, string $root): bool
    {
        $rootStat = @\stat($root);
        if (false === $rootStat || 0 === $rootStat['ino']) {
            return false;
        }
        $dir = $path;
        do {
            $stat = @\stat($dir);
            if (false !== $stat && $stat['ino'] === $rootStat['ino'] && $stat['dev'] === $rootStat['dev']) {
                return true;
            }
            $parent = $dir;
            $dir = \dirname($dir);
        } while ($dir !== $parent);

        return false;
    }

    public static function isSafePath(string $path): bool
    {
        return '' !== $path
            && !str_contains($path, "\0")
            && !str_contains($path, '://')
            && !str_contains($path, '..');
    }

    public static function normalizeMode(mixed $mode): ?int
    {
        if (is_string($mode) && preg_match('/^[0-7]{1,4}\z/', $mode)) {
            $mode = octdec($mode);
        }
        return is_int($mode) && $mode >= 0 && $mode <= 0777 ? $mode : null;
    }
}
