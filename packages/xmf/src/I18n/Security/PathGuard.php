<?php

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

namespace Xmf\I18n\Security;

use Xmf\I18n\Locale\LocaleTag;

/**
 * Fail-closed filesystem path validation for the Xmf\I18n engine.
 *
 * Every read path is resolved against an allow-listed root and rejected if it
 * escapes that root (realpath containment), uses an unexpected extension, or
 * contains traversal/NUL bytes. Component validators are fail-closed: they
 * never silently rewrite an unsafe value (e.g. collapsing '../evil' to
 * 'evil') — an invalid component is always rejected via PathException.
 *
 * @category  Xmf\I18n\Security\PathGuard
 * @package   Xmf
 * @author    MAMBA <mambax7@gmail.com>
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class PathGuard
{
    /**
     * Resolve a child path and assert it lives inside $root.
     *
     * @param string $root     an existing directory (the boundary); rejected if empty
     * @param string $relative untrusted relative path
     *
     * @return string the absolute, contained path
     *
     * @throws PathException on traversal, NUL bytes, or escape outside $root
     */
    public static function resolve(string $root, string $relative): string
    {
        if (str_contains($relative, "\0") || str_contains($root, "\0")) {
            throw new PathException('NUL byte in path.');
        }

        if (self::isAbsoluteOrUnc($relative)) {
            throw new PathException("Relative path must not be absolute or UNC: {$relative}");
        }

        $realRoot = realpath($root);
        if (false === $realRoot) {
            throw new PathException("Boundary root does not exist: {$root}");
        }
        $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/');

        // Normalise without touching the filesystem (target may not exist yet).
        $candidate  = $realRoot . '/' . ltrim(str_replace('\\', '/', $relative), '/');
        $normalized = self::canonicalize($candidate);

        // On Windows, realpath() may return a different drive-letter / segment
        // case than the candidate; compare case-insensitively there so a valid
        // contained path is not falsely rejected (the original case is returned).
        $isWindows = '\\' === DIRECTORY_SEPARATOR;
        $cmpRoot   = $isWindows ? strtolower($realRoot) : $realRoot;
        $cmpPath   = $isWindows ? strtolower($normalized) : $normalized;

        if ($cmpPath !== $cmpRoot && !str_starts_with($cmpPath, $cmpRoot . '/')) {
            throw new PathException("Path escapes boundary: {$relative}");
        }

        // Lexical containment alone does not catch a symlink/junction *inside*
        // $root whose real target lives outside it. Re-assert containment
        // against the real (symlink-resolved) path of the nearest existing
        // ancestor — the final target itself may not exist yet.
        $realTarget = self::resolveRealContainmentPath($normalized);
        $cmpReal    = $isWindows ? strtolower($realTarget) : $realTarget;
        if ($cmpReal !== $cmpRoot && !str_starts_with($cmpReal, $cmpRoot . '/')) {
            throw new PathException("Path escapes boundary via symlink: {$relative}");
        }

        return $normalized;
    }

    /** True when $relative is a drive-letter/UNC/rooted absolute path rather than a relative one. */
    private static function isAbsoluteOrUnc(string $relative): bool
    {
        if (str_starts_with($relative, '/') || str_starts_with($relative, '\\')) {
            return true;
        }

        return 1 === preg_match('#^[A-Za-z]:[/\\\\]#', $relative);
    }

    /**
     * Resolve the real (symlink/junction-following) path of the nearest
     * existing ancestor of a lexically-canonicalized $path, re-appending
     * whatever trailing components do not yet exist on disk. Never touches a
     * non-existent filesystem entry, and never throws.
     */
    private static function resolveRealContainmentPath(string $path): string
    {
        $real = realpath($path);
        if (false !== $real) {
            return rtrim(str_replace('\\', '/', $real), '/');
        }

        $dir  = dirname($path);
        $tail = [basename($path)];

        while (false === ($real = realpath($dir))) {
            $parent = dirname($dir);
            if ($parent === $dir) {
                // Reached the filesystem root without finding an existing
                // ancestor; fall back to the already lexically-contained path.
                return rtrim(str_replace('\\', '/', $path), '/');
            }
            array_unshift($tail, basename($dir));
            $dir = $parent;
        }

        $real = rtrim(str_replace('\\', '/', $real), '/');

        return $real . '/' . implode('/', $tail);
    }

    /** Resolve "." / ".." segments lexically (no filesystem access). */
    public static function canonicalize(string $path): string
    {
        $path   = str_replace('\\', '/', $path);
        $isAbs  = str_starts_with($path, '/') || 1 === preg_match('#^[A-Za-z]:/#', $path);
        $prefix = '';
        if (1 === preg_match('#^([A-Za-z]:)/#', $path, $m)) {
            $prefix = $m[1];
            $path   = substr($path, strlen($prefix));
        }

        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ('' === $seg || '.' === $seg) {
                continue;
            }
            if ('..' === $seg) {
                array_pop($out);
                continue;
            }
            $out[] = $seg;
        }

        $result = implode('/', $out);

        return $prefix . ($isAbs ? '/' . $result : $result);
    }

    /**
     * Assert a path has one of the allowed extensions (lower-cased, no dot).
     *
     * @param list<string> $allowed
     *
     * @throws PathException
     */
    public static function assertExtension(string $path, array $allowed = ['php']): void
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            throw new PathException("Disallowed file extension '.{$ext}' for {$path}");
        }
    }

    /** Windows reserved device names, case-insensitive, with or without an extension. */
    private const DEVICE_NAMES = [
        'CON', 'PRN', 'AUX', 'NUL',
        'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9',
        'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9',
    ];

    /**
     * Shared predicate consulted by every component validator (throwing and
     * non-throwing alike): true when $value is unsafe for Windows-specific
     * reasons a plain character-class regex would miss — a trailing '.' or
     * space (both silently stripped by Windows when resolving a path), or a
     * reserved device name (e.g. "CON", "CON.php").
     */
    private static function isUnsafeName(string $value): bool
    {
        if (str_ends_with($value, '.') || str_ends_with($value, ' ')) {
            return true;
        }

        $base = $value;
        $dot  = strpos($base, '.');
        if (false !== $dot) {
            $base = substr($base, 0, $dot);
        }

        return in_array(strtoupper($base), self::DEVICE_NAMES, true);
    }

    /**
     * Validate a module/pack dirname component. Fail-closed: never rewrites.
     *
     * @throws PathException
     */
    public static function dirname(string $value): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,49}$/', $value) || self::isUnsafeName($value)) {
            throw new PathException("Invalid dirname component: {$value}");
        }

        return $value;
    }

    /**
     * Validate a translation-domain component. Fail-closed: never rewrites.
     *
     * @throws PathException
     */
    public static function domain(string $value): string
    {
        if (1 !== preg_match('/^[a-z][a-z0-9_]{0,31}$/', $value) || self::isUnsafeName($value)) {
            throw new PathException("Invalid domain component: {$value}");
        }

        return $value;
    }

    /**
     * Validate a locale tag component, delegating canonical-form checking to
     * {@see LocaleTag::assertCanonical()}. Fail-closed: never rewrites.
     *
     * @throws PathException
     */
    public static function locale(string $value): string
    {
        return LocaleTag::assertCanonical($value);
    }

    /**
     * Non-throwing probe: is $value a safe, single, flat path component?
     *
     * The exact non-throwing twin of the throwing validators above: rejects
     * '', NUL bytes, path separators, '.', '..', a trailing '.'/space, a
     * reserved Windows device name, and anything not matching a conservative
     * safe-component shape. Never rewrites the value.
     */
    public static function isSafeComponent(string $value): bool
    {
        if ('' === $value || str_contains($value, "\0")) {
            return false;
        }
        if (str_contains($value, '/') || str_contains($value, '\\')) {
            return false;
        }
        if ('.' === $value || '..' === $value) {
            return false;
        }
        if (self::isUnsafeName($value)) {
            return false;
        }

        return 1 === preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $value);
    }
}
