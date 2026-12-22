<?php
/**
 * Composer release checks for the control panel
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  System
 * @package   system
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */

use Composer\Semver\VersionParser;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ComposerUpdates
{
    private const CACHE_PREFIX = 'system_composer_release_';
    private const METADATA_URL = 'https://repo.packagist.org/p2/';
    private const STABLE_VERSION = '/\Av?\d{1,5}(?:\.\d+){0,3}(?:\+[0-9a-z.-]+)?\z/i';

    /**
     * Read the release checks available for the installed packages.
     *
     * @param array<int, array{name: string, version: string}> $packages
     * @return array{complete: bool, updates: array<string, string>}|null
     * @throws \TypeError If installed package fields have incompatible types.
     */
    public static function cached(array $packages): ?array
    {
        return self::collect($packages, null);
    }

    /**
     * Reuse successful package checks for a day and back off failed checks for an hour.
     * Packages the time limit leaves untouched are eligible on the next request.
     *
     * @param array<int, array{name: string, version: string}> $packages
     * @param callable(string): (string|false)|null $fetch
     * @return array{complete: bool, updates: array<string, string>}
     * @throws \TypeError If installed package fields have incompatible types.
     */
    public static function refresh(array $packages, ?callable $fetch = null): array
    {
        $result = self::collect($packages, $fetch ?? self::fetch(...));
        if (is_array($result)) {
            return $result;
        }

        return ['complete' => false, 'updates' => []];
    }

    private static function collect(array $packages, ?callable $fetch): ?array
    {
        $parser = new VersionParser();
        $deadline = microtime(true) + 12;
        $result = ['complete' => true, 'updates' => []];
        $seen = false;
        foreach ($packages as ['name' => $name, 'version' => $installed]) {
            $line = self::releaseLine($parser, $installed);
            if (null === $line || !preg_match('#\A[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*\z#', $name)) {
                $result['complete'] = false;
                continue;
            }
            ['current' => $current, 'prefix' => $prefix] = $line;
            $key = self::CACHE_PREFIX . hash('sha256', $name . "\0" . $installed);
            $latest = self::cachedVersion($key, $parser, $current, $prefix);
            if (null === $latest) {
                $failed = '1' === self::readCache($key . '_failed');
                $seen = $seen || $failed;
                if (!$failed && null !== $fetch && microtime(true) < $deadline) {
                    $seen = true;
                    $latest = self::latestOnLine($parser, $name, $current, $prefix, $fetch);
                    self::cacheVersion($key, $latest);
                    // A successful check can have finished while this request was fetching.
                    $latest ??= self::cachedVersion($key, $parser, $current, $prefix);
                }
            }
            if (null === $latest) {
                $result['complete'] = false;
                continue;
            }
            $seen = true;
            if ('' !== $latest) {
                $result['updates'][$name] = $latest;
            }
        }

        return $seen ? $result : null;
    }

    private static function readCache(string $key): mixed
    {
        try {
            return @XoopsCache::read($key);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function cachedVersion(string $key, VersionParser $parser, string $current, string $prefix): ?string
    {
        $version = self::readCache($key);
        if ('' === $version) {
            return '';
        }
        if (!is_string($version)) {
            return null;
        }
        try {
            return null !== self::newerVersion($parser, $version, $current, $prefix) ? $version : null;
        } catch (\UnexpectedValueException $e) {
            return null;
        }
    }

    private static function cacheVersion(string $key, ?string $version): void
    {
        // A failed request must never overwrite another request's successful check.
        try {
            $written = null === $version
                ? @XoopsCache::write($key . '_failed', '1', 3600)
                : @XoopsCache::write($key, $version, 86400);
        } catch (\Throwable $e) {
            $written = false;
        }
        if (!$written) {
            XoopsLogger::getInstance()->log('warning', 'Could not cache a Composer release check.');
        }
    }

    /** @return array{current: string, prefix: string}|null */
    private static function releaseLine(VersionParser $parser, string $installed): ?array
    {
        try {
            $current = $parser->normalize($installed);
        } catch (\UnexpectedValueException $e) {
            return null;
        }
        if (str_ends_with($current, '-dev') || !preg_match('/\A(\d+)\.(\d+)\./', $current, $parts)) {
            return null;
        }

        // Before 1.0, a new minor release can break callers.
        $prefix = '0' === $parts[1] ? '0.' . $parts[2] . '.' : $parts[1] . '.';

        return ['current' => $current, 'prefix' => $prefix];
    }

    private static function latestOnLine(
        VersionParser $parser,
        string $name,
        string $current,
        string $prefix,
        callable $fetch,
    ): ?string {
        try {
            $body = $fetch(self::METADATA_URL . $name . '.json');
            $data = is_string($body) ? json_decode($body, false, 64, JSON_THROW_ON_ERROR) : null;
            $releases = $data->packages->{$name} ?? null;
            if (!is_array($releases)) {
                return null;
            }
            $latest = '';
            foreach ($releases as $release) {
                $version = $release->version ?? null;
                if (!is_string($version) || '' === $version) {
                    return null;
                }
                $normalized = self::newerVersion($parser, $version, $current, $prefix);
                if (null !== $normalized) {
                    $current = $normalized;
                    $latest = $version;
                }
            }

            return $latest;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function newerVersion(VersionParser $parser, string $version, string $current, string $prefix): ?string
    {
        if (strlen($version) > 64 || !preg_match(self::STABLE_VERSION, $version)) {
            return null;
        }
        $normalized = $parser->normalize($version);

        return str_starts_with($normalized, $prefix) && version_compare($normalized, $current, '>') ? $normalized : null;
    }

    private static function fetch(string $url): string|false
    {
        XoopsLoad::load('xoopshttpget');
        $http = new XoopsHttpGet($url);
        $http->setTimeouts(1, 2);

        return @$http->fetch();
    }
}
