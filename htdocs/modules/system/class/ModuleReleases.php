<?php
/**
 * Fetch and cache published GitHub module releases.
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
 */

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * GitHub release checks for modules with a declared or discoverable repository.
 */
final class SystemModuleReleases
{
    private const CACHE_TTL = 86400;
    private const REFRESH_SECONDS = 12;
    private const REFRESH_REQUEST_LIMIT = 20;
    private const DEFERRED_REQUEST = 0;
    private const NO_PUBLISHED_RELEASES = ['latest' => '', 'stable' => '', 'empty' => true];
    private const LEGACY_RELEASE_VERSIONS = [
        // XOOPS Info used the decimal version 2.20 in the manifest at this tag.
        'xoopsmodules25x/xoopsinfo' => ['2.20_Alpha-1' => '2.2.0-alpha1'],
    ];

    /**
     * Refresh a module list within one request budget.
     *
     * @param array<int, XoopsModule> $modules
     * @param string $cursor Resume position and fingerprint of the original module order.
     * @param callable|null $request Optional transport receiving the URL and timeout in milliseconds.
     * @param callable|null $clock Optional monotonic clock returning seconds.
     * @return string|null Resume cursor, or null when done.
     */
    public static function refreshModules(array $modules, string $cursor = '', ?callable $request = null, ?callable $clock = null): ?string
    {
        $modules = array_values($modules);
        $directories = array_map(static function (XoopsModule $module): string {
            $dirname = $module->isNew() ? $module->getInfo('dirname') : $module->getVar('dirname', 'n');

            return is_string($dirname) ? $dirname : '';
        }, $modules);
        $fingerprint = hash('sha256', serialize($directories));
        $offset = 0;
        if (1 === preg_match('/\A([0-9]{1,9})-([0-9a-f]{64})\z/', $cursor, $parts)
            && $parts[2] === $fingerprint && (int) $parts[1] < count($modules)) {
            $offset = (int) $parts[1];
        }
        $clock ??= static fn (): float => hrtime(true) / 1e9;
        $request ??= static fn (string $url, int $milliseconds): ?array => self::request($url, $milliseconds);
        $deadline = $clock() + self::REFRESH_SECONDS;
        $remaining = self::REFRESH_REQUEST_LIMIT;
        $paused = false;
        $fetch = static function (string $url) use ($clock, $request, $deadline, &$remaining, &$paused): ?array {
            $milliseconds = (int) (($deadline - $clock()) * 1000);
            if ($paused || $remaining <= 0 || $milliseconds <= 0) {
                $paused = true;

                return ['status' => self::DEFERRED_REQUEST, 'body' => ''];
            }
            --$remaining;
            $response = $request($url, min(4000, $milliseconds));
            $paused = in_array($response['status'] ?? null, [403, 429], true);

            return $response;
        };

        foreach (array_slice($modules, $offset, null, true) as $index => $module) {
            if ($remaining <= 0 || $clock() >= $deadline) {
                return $index . '-' . $fingerprint;
            }
            self::forModule($module, true, $fetch);
            if ($paused) {
                return $index . '-' . $fingerprint;
            }
        }

        return null;
    }

    /**
     * Get cached results or check the declared repository or XOOPS organizations.
     *
     * @param XoopsModule $module Installed module or a new module with loaded manifest metadata.
     * @param bool $refresh Whether to request a new snapshot.
     * @param callable|null $request Optional transport returning a status and response body.
     * @return array<string, bool|string>|null Display data, or null if there is no valid source.
     * @throws \Throwable If loading the module metadata fails.
     */
    public static function forModule(XoopsModule $module, bool $refresh = false, ?callable $request = null): ?array
    {
        $isNew = $module->isNew();
        $info = $module->getInfo();
        if (!is_array($info)) {
            return null;
        }
        $dirname = $isNew ? ($info['dirname'] ?? null) : $module->getVar('dirname', 'n');
        $declared = array_key_exists('module_github_repository', $info);
        $repositories = self::repositories($info, $dirname);
        if ([] === $repositories) {
            return null;
        }

        $manifestVersion = $info['version'] ?? null;
        $local = is_scalar($manifestVersion) ? self::normalizeVersion((string) $manifestVersion) : null;
        $installed = $isNew ? $local : self::normalizeVersion((string) $module->getVar('version', 'n'));
        $status = $info['module_status'] ?? null;
        if (is_string($status) && null !== $installed && $installed === $local && !str_contains($installed, '-')) {
            $installed = self::normalizeVersion($local . '-' . $status) ?? $installed;
        }

        $directory = XOOPS_VAR_PATH . '/caches/module_releases';
        foreach ($repositories as $repository) {
            $cachePath = $directory . '/' . hash('sha256', XOOPS_URL . '|' . $repository) . '.json';
            $snapshot = $refresh
                ? self::refresh($cachePath, $repository, $request ?? static fn (string $url): ?array => self::request($url))
                : self::readSnapshot($cachePath);
            if (null === $snapshot) {
                return ['state' => 'unchecked'];
            }
            $releases = $snapshot['releases'] ?? null;
            if (!is_array($releases)) {
                return ['state' => 'unavailable'];
            }
            $missing = true === ($releases['missing'] ?? false);
            $empty = true === ($releases['empty'] ?? false)
                || (!isset($releases['latest_version']) && '' === ($releases['latest'] ?? null) && '' === ($releases['stable'] ?? null));
            $stale = true === ($snapshot['stale'] ?? false);
            if (!$missing && !$empty) {
                return self::releaseResult($repository, $releases, $installed, $stale);
            }
            if ($stale || ($missing && $declared)) {
                return ['state' => 'unavailable'];
            }
        }

        return ['state' => 'no_release', 'stale' => false];
    }

    /** @return array<string, bool|string> */
    private static function releaseResult(string $repository, array $releases, ?string $installed, bool $stale): array
    {
        $allowPrerelease = null !== $installed && str_contains($installed, '-');
        $channel = $allowPrerelease ? 'latest' : 'stable';
        $tag = $releases[$channel] ?? '';
        $version = is_string($tag)
            ? (self::LEGACY_RELEASE_VERSIONS[strtolower($repository)][$tag]
                ?? $releases[$channel . '_version']
                ?? self::normalizeVersion($tag))
            : null;
        if (!is_string($tag) || '' === $tag || !is_string($version) || '' === $version) {
            return ['state' => 'no_release', 'stale' => $stale];
        }

        return [
            'state' => 'release',
            'tag' => $tag,
            'url' => 'https://github.com/' . $repository . '/releases/tag/' . rawurlencode($tag),
            'prerelease' => str_contains($version, '-'),
            'newer' => null !== $installed && version_compare($version, $installed, '>'),
            'stale' => $stale,
        ];
    }

    /** @return array<int, string> */
    private static function repositories(array $info, mixed $dirname): array
    {
        if (in_array($dirname, ['system', 'pm', 'profile', 'protector'], true)) {
            return [];
        }

        if (array_key_exists('module_github_repository', $info)) {
            $declared = $info['module_github_repository'];
            return is_string($declared) && self::isRepository($declared) ? [$declared] : [];
        }
        if (!is_string($dirname) || !self::isRepository('XoopsModules27x/' . $dirname)) {
            return [];
        }

        return ['XoopsModules27x/' . $dirname, 'XoopsModules25x/' . $dirname, 'XoopsModules/' . $dirname];
    }

    private static function isRepository(string $repository): bool
    {
        return 1 === preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,37}[A-Za-z0-9])?\/(?!\.{1,2}\z)[A-Za-z0-9_.-]{1,100}\z/', $repository);
    }

    private static function normalizeVersion(string $version): ?string
    {
        if (!preg_match(
            '/^v?(\d{1,6})[._](\d{1,6})(?:[._](\d{1,6}))?(?:[._ -]*(alpha|beta|rc|final|stable)[._ -]*(\d{0,6}))?$/iD',
            trim($version),
            $parts,
        )) {
            return null;
        }

        $base = sprintf('%d.%d.%d', $parts[1], $parts[2], $parts[3] ?? 0);
        $status = strtolower($parts[4] ?? '');
        if (in_array($status, ['alpha', 'beta', 'rc'], true)) {
            return $base . '-' . $status . (int) ($parts[5] ?? 0);
        }

        return $base;
    }

    /**
     * Serialize refreshes per repository while normal page loads read the last complete snapshot.
     *
     * @return array<string, mixed>|null
     */
    private static function refresh(string $path, string $repository, callable $request): ?array
    {
        // NewBB's legacy admin cleanup clears the shared xoops_cache directory.
        $directory = dirname($path);
        if (!is_dir($directory) && !self::fileOperation(static fn (): bool => mkdir($directory, 0700)) && !is_dir($directory)) {
            self::warnCacheFailure();

            return ['expires' => time()];
        }

        // Keep the lock file in place so all concurrent requests lock the same file.
        $lock = self::fileOperation(static fn () => fopen($path . '.lock', 'c'));
        if (false === $lock) {
            self::warnCacheFailure();

            return self::failedSnapshot($path);
        }
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                return self::readSnapshot($path);
            }

            try {
                $releases = self::fetchReleases($repository, $request);
            } catch (\Throwable $error) {
                $releases = null;
            }
            if (true === ($releases['deferred'] ?? false)) {
                return self::readSnapshot($path);
            }
            $snapshot = null === $releases
                ? self::failedSnapshot($path)
                : ['expires' => time() + self::CACHE_TTL, 'releases' => $releases, 'site' => self::site()];
            if (!self::writeSnapshot($path, $snapshot)) {
                self::warnCacheFailure();
            }

            return $snapshot;
        } finally {
            fclose($lock);
        }
    }

    /** @return array<string, mixed> */
    private static function failedSnapshot(string $path): array
    {
        $snapshot = self::readSnapshot($path, true) ?? ['expires' => time() + 300];
        $snapshot['stale'] = true;

        return $snapshot;
    }

    /** @return array<string, mixed>|null */
    private static function readSnapshot(string $path, bool $includeExpired = false): ?array
    {
        $body = is_file($path) ? self::fileOperation(static fn (): string|false => file_get_contents($path)) : false;
        $snapshot = is_string($body) ? json_decode($body, true) : null;
        $expires = $snapshot['expires'] ?? null;

        // After an update of XOOPS or PHP, other releases may fit.
        if (!is_int($expires) || (isset($snapshot['site']) && self::site() !== $snapshot['site'])) {
            return null;
        }
        if ($expires > time() || (isset($snapshot['releases']) && ($includeExpired || ($snapshot['stale'] ?? false) === true))) {
            return $snapshot;
        }

        return null;
    }

    /** @param array<string, mixed> $snapshot */
    private static function writeSnapshot(string $path, array $snapshot): bool
    {
        $body = json_encode($snapshot);
        if (false === $body) {
            return false;
        }

        $temp = self::fileOperation(static fn (): string|false => tempnam(dirname($path), 'xor'));
        if (false === $temp) {
            return false;
        }
        try {
            return realpath(dirname($temp)) === realpath(dirname($path))
                && strlen($body) === self::fileOperation(static fn (): int|false => file_put_contents($temp, $body))
                && self::fileOperation(static fn (): bool => rename($temp, $path));
        } finally {
            if (is_file($temp) && !self::fileOperation(static fn (): bool => unlink($temp))) {
                self::warnCacheFailure();
            }
        }
    }

    /**
     * Return native filesystem failure values without exposing path warnings in admin views.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private static function fileOperation(callable $operation): mixed
    {
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }

    private static function warnCacheFailure(): void
    {
        trigger_error('Could not cache the module release check.', E_USER_WARNING);
    }

    /**
     * GitHub answers for a repository with a new owner or name with an address that holds its number.
     * The second request uses the same transport, so it counts against the budget.
     *
     * @return array{status: int, body: string, redirect?: string}|null
     */
    private static function ask(string $url, callable $request): ?array
    {
        $response = $request($url);
        $moved = self::movedTo($response['status'] ?? 0, $response['redirect'] ?? '');

        return null === $moved ? $response : $request($moved);
    }

    /** The releases of the same repository at its new place, or null for any other answer. */
    private static function movedTo(int $status, string $target): ?string
    {
        return in_array($status, [301, 302, 307, 308], true)
            && 1 === preg_match('~\Ahttps://api\.github\.com/repositories/[0-9]{1,20}/releases(?:/latest|\?per_page=30)?\z~', $target)
            ? $target : null;
    }

    /** @return array<string, bool|string>|null */
    private static function fetchReleases(string $repository, callable $request): ?array
    {
        $base = 'https://api.github.com/repos/' . $repository . '/releases';
        $response = self::ask($base . '?per_page=30', $request);
        if (self::DEFERRED_REQUEST === ($response['status'] ?? null)) {
            return ['deferred' => true];
        }
        if (404 === ($response['status'] ?? null)) {
            return ['missing' => true];
        }
        $entries = 200 === ($response['status'] ?? null) ? json_decode($response['body']) : null;
        if (!is_array($entries)) {
            return null;
        }
        if ([] === $entries) {
            return self::NO_PUBLISHED_RELEASES;
        }

        $releases = self::selectReleases($entries);
        if ('' === $releases['stable']) {
            // An active prerelease series can push the last stable release off page one.
            $response = self::ask($base . '/latest', $request);
            if (self::DEFERRED_REQUEST === ($response['status'] ?? null)) {
                return ['deferred' => true];
            }
            if (404 === ($response['status'] ?? null)) {
                return $releases;
            }
            $stable = 200 === ($response['status'] ?? null) ? json_decode($response['body']) : null;
            if (!($stable instanceof \stdClass)) {
                return null;
            }
            $entries[] = $stable;
            $releases = self::selectReleases($entries);
        }

        return $releases;
    }

    /**
     * One repository can hold versions for several lines of XOOPS. The text of a release can name
     * what it needs in a comment: <!-- min_xoops: 2.8.0, min_php: 8.4 -->. Without it, every release fits.
     * Suffixes do not count, as in XoopsModule::versionCompare().
     */
    private static function fitsThisSite(mixed $notes): bool
    {
        if (!is_string($notes)) {
            return true;
        }
        foreach (self::site() as $name => $version) {
            if (1 === preg_match('/<!--[^>]*\b' . $name . ':\s*(\d{1,6}(?:\.\d{1,6}){0,3})/', $notes, $needed)
                && version_compare($version, $needed[1], '<')) {
                return false;
            }
        }

        return true;
    }

    /** @return array{min_xoops: string, min_php: string} The versions of this site, by the names of the needs. */
    private static function site(): array
    {
        return [
            'min_xoops' => explode('-', trim(str_ireplace('XOOPS', '', XOOPS_VERSION)))[0],
            'min_php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
        ];
    }

    /**
     * Select by publication time. A version comparison is only used for the update indicator.
     * Releases that ask for a newer XOOPS or PHP are left out.
     *
     * @param array<int, mixed> $entries GitHub release objects.
     * @return array{latest: string, stable: string, latest_version: string, stable_version: string, empty?: true}
     */
    private static function selectReleases(array $entries): array
    {
        $latest = $stable = '';
        $latestVersion = $stableVersion = '';
        $latestDate = $stableDate = '';
        $needsMore = false;
        foreach ($entries as $release) {
            if (!($release instanceof \stdClass) || false !== ($release->draft ?? null)
                || !is_string($release->tag_name ?? null) || '' === $release->tag_name || !is_bool($release->prerelease ?? null)
                || !is_string($release->published_at ?? null)
                || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $release->published_at)) {
                continue;
            }
            if (!self::fitsThisSite($release->body ?? null)) {
                $needsMore = true;
                continue;
            }
            $version = self::normalizeVersion($release->tag_name);
            // Some old releases spell out the version only in the title (e.g. v110stable).
            if (null === $version && is_string($release->name ?? null)) {
                $version = self::normalizeVersion($release->name);
            }
            // An unlabelled GitHub prerelease cannot be compared safely with the stable version.
            if (null === $version || $release->prerelease !== str_contains($version, '-')) {
                continue;
            }
            if ($release->published_at > $latestDate) {
                $latestDate = $release->published_at;
                $latest = $release->tag_name;
                $latestVersion = $version;
            }
            if (!$release->prerelease && $release->published_at > $stableDate) {
                $stableDate = $release->published_at;
                $stable = $release->tag_name;
                $stableVersion = $version;
            }
        }

        // Without a release that fits, the next repository may have one.
        return ['latest' => $latest, 'stable' => $stable, 'latest_version' => $latestVersion, 'stable_version' => $stableVersion]
            + ($needsMore && '' === $latest ? ['empty' => true] : []);
    }

    /** @return array{status: int, body: string, redirect: string}|null */
    private static function request(string $url, int $milliseconds = 4000): ?array
    {
        if (!extension_loaded('curl')) {
            return null;
        }
        // The API host is fixed and repository paths are validated. ask() decides about redirects.
        $request = curl_init($url);
        if (false === $request) {
            return null;
        }
        $body = '';
        if (!curl_setopt_array($request, [
            CURLOPT_USERAGENT => 'XOOPS-Module-Releases/1.0',
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json'],
            CURLOPT_CONNECTTIMEOUT_MS => min(2000, $milliseconds),
            CURLOPT_TIMEOUT_MS => $milliseconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 1048576) {
                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]) || false === curl_exec($request)) {
            return null;
        }

        return [
            'status' => (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE),
            'body' => $body,
            'redirect' => (string) curl_getinfo($request, CURLINFO_REDIRECT_URL),
        ];
    }
}
