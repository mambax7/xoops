<?php
/**
 * Module release comparison and cache isolation checks.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   class
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

define('XOOPS_ROOT_PATH', dirname(__DIR__, 3) . '/htdocs');
define('XOOPS_PATH', XOOPS_ROOT_PATH . '/xoops_lib');
define('XOOPS_TRUST_PATH', XOOPS_PATH);
define('XOOPS_URL', 'http://localhost');
define('XOOPS_VERSION', 'XOOPS 2.7.8');

$fixture = sys_get_temp_dir() . '/xoops-module-releases-' . bin2hex(random_bytes(8));
define('XOOPS_VAR_PATH', $fixture);
if (!mkdir($fixture . '/caches/xoops_cache', 0700, true)) {
    throw new RuntimeException('Could not create the cache fixture.');
}

try {
    require XOOPS_ROOT_PATH . '/class/xoopsload.php';
    require XOOPS_ROOT_PATH . '/kernel/object.php';
    require XOOPS_ROOT_PATH . '/kernel/module.php';
    require XOOPS_ROOT_PATH . '/modules/system/class/maintenance.php';
    require XOOPS_ROOT_PATH . '/modules/system/class/ModuleReleases.php';

    $module = new class extends XoopsModule {
        public function getVar($key, $format = 's')
        {
            return $this->vars[$key]['value'];
        }
    };
    $module->setVar('dirname', 'newbb');
    $module->setVar('version', '5.1.0');
    $module->setInfo('version', '5.1.0');
    $module->setInfo('module_status', 'RC-1');
    $module->setInfo('module_github_repository', 'XoopsModules25x/newbb');
    if ('unchecked' !== SystemModuleReleases::forModule($module)['state']) {
        throw new RuntimeException('An empty cache should show that the release has not been checked.');
    }

    $beta = [
        'tag_name' => '5.1.0-Beta.6', 'prerelease' => true,
        'draft' => false, 'published_at' => '2024-10-01T00:00:00Z',
    ];
    $stable = [
        'tag_name' => '5.00_FINAL', 'prerelease' => false,
        'draft' => false, 'published_at' => '2024-09-01T00:00:00Z',
    ];
    $urls = [];
    $result = SystemModuleReleases::forModule($module, true, static function (string $url) use ($beta, $stable, &$urls) {
        $urls[] = $url;

        return ['status' => 200, 'body' => json_encode(
            str_ends_with($url, '/latest') ? $stable : array_fill(0, 30, $beta),
            JSON_THROW_ON_ERROR,
        )];
    });
    if ($urls !== [
        'https://api.github.com/repos/XoopsModules25x/newbb/releases?per_page=30',
        'https://api.github.com/repos/XoopsModules25x/newbb/releases/latest',
    ]) {
        throw new RuntimeException('NewBB should request its published releases from XoopsModules25x.');
    }
    if ('5.1.0-Beta.6' !== ($result['tag'] ?? null) || true === ($result['newer'] ?? null)) {
        throw new RuntimeException('A published beta should be shown behind the locally installed RC.');
    }

    XoopsLoad::load('XoopsCache');
    // Some modules use this maintenance operation when leaving their admin pages.
    $maintenance = (new ReflectionClass(SystemMaintenance::class))->newInstanceWithoutConstructor();
    if (!XoopsCache::write('ordinary_fixture', 'cached', 60) || !$maintenance->CleanCache([3])
        || false !== XoopsCache::read('ordinary_fixture')) {
        throw new RuntimeException('The ordinary cache cleanup failed.');
    }
    if ($result !== SystemModuleReleases::forModule($module)) {
        throw new RuntimeException('The GitHub release was lost when the ordinary cache was cleared.');
    }

    $module->setInfo('module_status', 'Beta 7');
    if ($result !== SystemModuleReleases::forModule($module)) {
        throw new RuntimeException('The space-separated Beta 7 status should still use prereleases.');
    }

    $result = SystemModuleReleases::forModule($module, true, static function () use ($module, $result, $beta, $stable) {
        $calls = 0;
        $snapshot = SystemModuleReleases::forModule($module, true, static function () use (&$calls) {
            ++$calls;

            return ['status' => 503, 'body' => ''];
        });
        if (0 !== $calls || $result !== $snapshot) {
            throw new RuntimeException('An overlapping refresh interrupted the current refresh.');
        }

        return ['status' => 200, 'body' => json_encode([$stable, $beta], JSON_THROW_ON_ERROR)];
    });
    if ('5.1.0-Beta.6' !== ($result['tag'] ?? null) || ($result['stale'] ?? false)) {
        throw new RuntimeException('The active refresh did not finish normally.');
    }

    $failed = SystemModuleReleases::forModule($module, true, static fn (): array => ['status' => 503, 'body' => '']);
    if ('5.1.0-Beta.6' !== ($failed['tag'] ?? null) || true !== ($failed['stale'] ?? null)
        || $failed !== SystemModuleReleases::forModule($module)) {
        throw new RuntimeException('A failed refresh did not preserve and mark the previous published release.');
    }

    $snapshotFiles = glob($fixture . '/caches/module_releases/*.json');
    if (false === $snapshotFiles || 1 !== count($snapshotFiles)) {
        throw new RuntimeException('Expected a single release snapshot.');
    }
    $path = $snapshotFiles[0];
    $snapshot = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $snapshot['expires'] = time() - 1;
    unset($snapshot['stale']);
    if (false === file_put_contents($path, json_encode($snapshot, JSON_THROW_ON_ERROR))) {
        throw new RuntimeException('Could not expire the fixture snapshot.');
    }
    if ('unchecked' !== SystemModuleReleases::forModule($module)['state']) {
        throw new RuntimeException('An expired snapshot should be unchecked until a refresh is attempted.');
    }
    $expired = SystemModuleReleases::forModule($module, true, static fn (): array => ['status' => 503, 'body' => '']);
    if ($failed !== $expired || $expired !== SystemModuleReleases::forModule($module)) {
        throw new RuntimeException('A failed refresh erased the last successful result after its TTL expired.');
    }

    $module->setInfo('module_status', ['Beta 7']);
    set_error_handler(static function (int $severity, string $message): bool {
        throw new ErrorException($message, 0, $severity);
    }, E_WARNING);
    try {
        if ('5.00_FINAL' !== (SystemModuleReleases::forModule($module)['tag'] ?? null)) {
            throw new RuntimeException('A non-string module status changed release channels.');
        }
    } finally {
        restore_error_handler();
    }

    $module->setVar('version', '4.99.0');
    $result = SystemModuleReleases::forModule($module);
    if ('5.00_FINAL' !== ($result['tag'] ?? null) || true !== ($result['newer'] ?? null)) {
        throw new RuntimeException('A stable local version should get the newer stable release.');
    }

    $installable = clone $module;
    $installable->setNew();
    $installable->assignVar('dirname', null);
    $installable->assignVar('version', null);
    $installable->setInfo('dirname', 'moduleinstaller');
    $installable->setInfo('version', '1.7.0');
    $installable->setInfo('module_status', 'Alpha 1');
    $manifest = &$installable->getInfo();
    unset($manifest['module_github_repository']);
    unset($manifest);
    if ('unchecked' !== (SystemModuleReleases::forModule($installable)['state'] ?? null)) {
        throw new RuntimeException('A registered installable module should use its manifest before it has a database row.');
    }

    $result = SystemModuleReleases::forModule($installable, true, static function (string $url): array {
        if ('https://api.github.com/repos/XoopsModules27x/moduleinstaller/releases/latest' === $url) {
            return ['status' => 404, 'body' => ''];
        }
        if ('https://api.github.com/repos/XoopsModules27x/moduleinstaller/releases?per_page=30' !== $url) {
            throw new RuntimeException('ModuleInstaller for XOOPS 2.7 should query its 27x repository.');
        }

        return ['status' => 200, 'body' => json_encode([
            ['tag_name' => 'v1.7.0_Alpha2', 'prerelease' => true, 'draft' => false, 'published_at' => '2026-12-01T00:00:00Z'],
        ], JSON_THROW_ON_ERROR)];
    });
    if ('v1.7.0_Alpha2' !== ($result['tag'] ?? null) || true !== ($result['newer'] ?? null)
        || 'https://github.com/XoopsModules27x/moduleinstaller/releases/tag/v1.7.0_Alpha2' !== ($result['url'] ?? null)
        || $result !== SystemModuleReleases::forModule($installable)) {
        throw new RuntimeException('The release should be compared to the version and status of the files ready to install.');
    }
    $installable->setInfo('module_status', 'Final');
    if ('no_release' !== (SystemModuleReleases::forModule($installable)['state'] ?? null)) {
        throw new RuntimeException('An active 2.7.x prerelease channel must keep the repository selected for stable local modules.');
    }

    $installable->setInfo('dirname', 'wgsimpleacc');
    $installable->setInfo('version', '1.3.4');
    $installable->setInfo('module_status', 'Final');
    $queries = [];
    $response = static fn (array $releases): array => [
        'status' => 200, 'body' => json_encode($releases, JSON_THROW_ON_ERROR),
    ];
    $account = [
        'tag_name' => '1_3_4_final', 'prerelease' => false,
        'draft' => false, 'published_at' => '2026-05-18T17:54:10Z',
    ];
    $lookup = static function (string $url) use (&$queries, $account, $response): array {
        $queries[] = $url;

        return $response([$account]);
    };
    if ('unchecked' !== (SystemModuleReleases::forModule($installable, false, $lookup)['state'] ?? null) || [] !== $queries) {
        throw new RuntimeException('Viewing an unchecked module must not call GitHub.');
    }
    $result = SystemModuleReleases::forModule($installable, true, $lookup);
    if (['https://api.github.com/repos/XoopsModules27x/wgsimpleacc/releases?per_page=30'] !== $queries
        || 'https://github.com/XoopsModules27x/wgsimpleacc/releases/tag/1_3_4_final' !== ($result['url'] ?? null)
        || false !== ($result['newer'] ?? null) || $result !== SystemModuleReleases::forModule($installable)) {
        throw new RuntimeException('The published 2.7.x wgSimpleAcc release should match local version 1.3.4.');
    }

    $installable->setInfo('module_github_repository', 'DifferentOwner/account');
    $queries = [];
    $result = SystemModuleReleases::forModule($installable, true, $lookup);
    if (['https://api.github.com/repos/DifferentOwner/account/releases?per_page=30'] !== $queries
        || 'https://github.com/DifferentOwner/account/releases/tag/1_3_4_final' !== ($result['url'] ?? null)) {
        throw new RuntimeException('The manifest should override repository discovery and its cached result.');
    }
    $installable->setInfo('module_github_repository', 'DifferentOwner/..');
    $queries = [];
    if (null !== SystemModuleReleases::forModule($installable, true, $lookup) || [] !== $queries) {
        throw new RuntimeException('An invalid manifest repository must not be queried or replaced by a guess.');
    }

    $manifest = &$installable->getInfo();
    unset($manifest['module_github_repository']);
    unset($manifest);
    $installable->setInfo('dirname', 'wgblocks');
    $installable->setInfo('version', '1.2.1');
    $installable->setInfo('module_status', 'Beta');
    $queries = [];
    $blocks27 = 'https://api.github.com/repos/XoopsModules27x/wgblocks/releases?per_page=30';
    $blocks25 = 'https://api.github.com/repos/XoopsModules25x/wgblocks/releases?per_page=30';
    $result = SystemModuleReleases::forModule($installable, true, static function (string $url) use (&$queries, $blocks27, $response): array {
        $queries[] = $url;
        if ($url === $blocks27) {
            return $response([]);
        }

        return $response([[
            'tag_name' => 'v110stable', 'name' => 'V1.1.0 Stable', 'prerelease' => false,
            'draft' => false, 'published_at' => '2025-06-07T12:25:18Z',
        ]]);
    });
    if ([$blocks27, $blocks25] !== $queries || 'https://github.com/XoopsModules25x/wgblocks/releases/tag/v110stable' !== ($result['url'] ?? null)
        || false !== ($result['newer'] ?? null) || $result !== SystemModuleReleases::forModule($installable)) {
        throw new RuntimeException('An empty 2.7.x repository should use the published 2.5.x release and compare its version correctly.');
    }
    $queries = [];
    $result = SystemModuleReleases::forModule($installable, true, static function (string $url) use (&$queries): array {
        $queries[] = $url;

        return ['status' => 403, 'body' => ''];
    });
    if ([$blocks27] !== $queries || 'unavailable' !== ($result['state'] ?? null)) {
        throw new RuntimeException('A failed 2.7.x request must not switch to 2.5.x.');
    }

    $installable->setInfo('dirname', 'legacy-fixture');
    $queries = [];
    $legacy27 = 'https://api.github.com/repos/XoopsModules27x/legacy-fixture/releases?per_page=30';
    $legacy25 = 'https://api.github.com/repos/XoopsModules25x/legacy-fixture/releases?per_page=30';
    $result = SystemModuleReleases::forModule($installable, true, static function (string $url) use (&$queries, $legacy27, $response, $stable): array {
        $queries[] = $url;

        return $url === $legacy27 ? ['status' => 404, 'body' => ''] : $response([$stable]);
    });
    if ([$legacy27, $legacy25] !== $queries || '5.00_FINAL' !== ($result['tag'] ?? null)) {
        throw new RuntimeException('A missing 2.7.x repository should fall back to 2.5.x.');
    }
    $oldCache = $fixture . '/caches/module_releases/' . hash('sha256', XOOPS_URL . '|XoopsModules27x/legacy-fixture') . '.json';
    file_put_contents($oldCache, json_encode([
        'expires' => time() + 60, 'releases' => ['latest' => '', 'stable' => ''],
    ], JSON_THROW_ON_ERROR));
    if ('5.00_FINAL' !== (SystemModuleReleases::forModule($installable)['tag'] ?? null)) {
        throw new RuntimeException('A blank snapshot from before repository discovery must allow fallback.');
    }

    $installable->setInfo('module_github_repository', 'FixtureOwner/private-module');
    $result = SystemModuleReleases::forModule($installable, true, static fn (): array => ['status' => 404, 'body' => '']);
    if ('unavailable' !== ($result['state'] ?? null)) {
        throw new RuntimeException('A missing manifest-declared repository must be reported as unavailable.');
    }

    $installable->setInfo('dirname', 'xoopsinfo');
    $installable->setInfo('version', '2.2.0 Alpha2');
    $installable->setInfo('module_status', 'Alpha 2');
    $infoRepository = 'XoopsModules25x/xoopsinfo';
    $infoTag = '2.20_Alpha-1';
    $infoCache = $fixture . '/caches/module_releases/' . hash('sha256', XOOPS_URL . '|' . $infoRepository) . '.json';
    $installable->setInfo('module_github_repository', $infoRepository);
    file_put_contents($infoCache, json_encode([
        'expires' => time() + 3600,
        'releases' => ['latest' => $infoTag, 'latest_version' => '2.20.0-alpha1', 'stable' => ''],
    ], JSON_THROW_ON_ERROR));
    $result = SystemModuleReleases::forModule($installable);
    if ($infoTag !== ($result['tag'] ?? null) || false !== ($result['newer'] ?? null)) {
        throw new RuntimeException('The cached XOOPS Info decimal tag represents 2.2.0 Alpha 1, older than local Alpha 2.');
    }

    $installable->setInfo('version', '2.2.0-alpha.2');
    $installable->setInfo('module_status', false);
    $result = SystemModuleReleases::forModule($installable, true, static function (string $url) use ($response, $infoTag): array {
        return str_ends_with($url, '/latest') ? ['status' => 404, 'body' => ''] : $response([[
            'tag_name' => $infoTag, 'prerelease' => true, 'draft' => false, 'published_at' => '2020-07-10T07:09:54Z',
        ]]);
    });
    if ($infoTag !== ($result['tag'] ?? null) || false !== ($result['newer'] ?? null)) {
        throw new RuntimeException('A fresh legacy release should be compared correctly with a SemVer manifest without module_status.');
    }

    $result = SystemModuleReleases::forModule($installable, true, static function (string $url) use ($response): array {
        return str_ends_with($url, '/latest') ? ['status' => 404, 'body' => ''] : $response([[
            'tag_name' => 'v2.2.0-alpha.10', 'prerelease' => true, 'draft' => false, 'published_at' => '2026-12-08T00:00:00Z',
        ]]);
    });
    if ('v2.2.0-alpha.10' !== ($result['tag'] ?? null) || true !== ($result['newer'] ?? null)) {
        throw new RuntimeException('A matching SemVer prerelease should still compare its numeric identifier and show an update.');
    }

    $batch = [];
    for ($index = 0; $index < 21; ++$index) {
        $candidate = clone $installable;
        $candidate->setInfo('dirname', 'batch-' . $index);
        $candidate->setInfo('module_github_repository', 'FixtureOwner/batch-' . $index);
        $batch[] = $candidate;
    }
    $queries = [];
    $request = static function (string $url) use (&$queries, $response, $stable): array {
        $queries[] = $url;

        return $response([$stable]);
    };
    $clock = static fn (): float => 10.0;
    $next = SystemModuleReleases::refreshModules($batch, '', $request, $clock);
    if (null === $next || !str_starts_with($next, '20-') || 20 !== count($queries)
        || 'unchecked' !== SystemModuleReleases::forModule($batch[20])['state']) {
        throw new RuntimeException('The request cap must leave the unattempted module unchecked.');
    }
    $queries = [];
    if (null !== SystemModuleReleases::refreshModules($batch, $next, $request, $clock)
        || ['https://api.github.com/repos/FixtureOwner/batch-20/releases?per_page=30'] !== $queries) {
        throw new RuntimeException('The continuation must resume at the unfinished module.');
    }
    $queries = [];
    $reordered = array_merge([$batch[20]], array_slice($batch, 0, 20));
    SystemModuleReleases::refreshModules($reordered, $next, $request, $clock);
    if ('https://api.github.com/repos/FixtureOwner/batch-20/releases?per_page=30' !== ($queries[0] ?? null)) {
        throw new RuntimeException('A continuation must restart if the ordered module list changes.');
    }
    foreach ([403, 429] as $status) {
        $calls = 0;
        $next = SystemModuleReleases::refreshModules($batch, '', static function () use (&$calls, $status): array {
            ++$calls;

            return ['status' => $status, 'body' => ''];
        }, $clock);
        if (null === $next || !str_starts_with($next, '0-') || 1 !== $calls || !SystemModuleReleases::forModule($batch[0])['stale']) {
            throw new RuntimeException('A rejected request must pause the batch and preserve the previous release.');
        }
    }
    $slowModule = clone $installable;
    $slowModule->setInfo('module_github_repository', 'FixtureOwner/slow');
    $now = 10.0;
    $timeouts = [];
    $next = SystemModuleReleases::refreshModules([$slowModule, $batch[1]], '',
        static function (string $url, int $timeout) use (&$now, &$timeouts, $response, $beta): array {
            $timeouts[] = $timeout;
            $now = 22.0;

            return $response([$beta]);
        },
        static function () use (&$now): float { return $now; },
    );
    if (null === $next || !str_starts_with($next, '0-') || [4000] !== $timeouts
        || 'unchecked' !== SystemModuleReleases::forModule($slowModule)['state']) {
        throw new RuntimeException('A deadline reached between GitHub calls must leave the unfinished result unchecked.');
    }

    // A repository with a new owner: both requests go through the transport and count against the budget.
    $list = 'https://api.github.com/repositories/286066540/releases?per_page=30';
    $queries = [];
    $moved = static function (string $url) use (&$queries, $response, $stable, $list): array {
        $queries[] = $url;

        return $url === $list ? $response([$stable]) : ['status' => 301, 'body' => '{}', 'redirect' => $list];
    };
    $result = SystemModuleReleases::forModule($batch[0], true, $moved);
    if (['https://api.github.com/repos/FixtureOwner/batch-0/releases?per_page=30', $list] !== $queries
        || '5.00_FINAL' !== ($result['tag'] ?? null)) {
        throw new RuntimeException('The releases of a moved repository should be read at its new place.');
    }
    $queries = [];
    $next = SystemModuleReleases::refreshModules($batch, '', $moved, $clock);
    if (null === $next || !str_starts_with($next, '10-') || 20 !== count($queries)) {
        throw new RuntimeException('A redirect must count against the request budget.');
    }
    $queries = [];
    SystemModuleReleases::forModule($batch[0], true, static function (string $url) use (&$queries): array {
        $queries[] = $url;

        return ['status' => 301, 'body' => '', 'redirect' => 'https://example.com/repositories/1/releases'];
    });
    if (1 !== count($queries)) {
        throw new RuntimeException('A redirect to another host must not be followed.');
    }

    // The 2.7.x repository only has releases for a newer XOOPS, the 2.5.x repository has one that fits.
    $manifest = &$installable->getInfo();
    unset($manifest['module_github_repository']);
    unset($manifest);
    $installable->setInfo('dirname', 'needs-more');
    $installable->setInfo('version', '1.0.0');
    $newer = ['tag_name' => 'v6.0.0', 'body' => 'New. <!-- min_xoops: 2.8.0, min_php: 8.2 -->'] + $stable;
    $result = SystemModuleReleases::forModule($installable, true, static function (string $url) use ($response, $newer, $stable): array {
        if (!str_contains($url, 'XoopsModules27x')) {
            return $response([$stable]);
        }

        return str_ends_with($url, '/latest') ? ['status' => 200, 'body' => json_encode($newer, JSON_THROW_ON_ERROR)] : $response([$newer]);
    });
    if ('https://github.com/XoopsModules25x/needs-more/releases/tag/5.00_FINAL' !== ($result['url'] ?? null)) {
        throw new RuntimeException('A repository without a fitting release should not hide the next one.');
    }

    // After an update of XOOPS or PHP the stored choice is no longer used.
    $needsCache = $fixture . '/caches/module_releases/' . hash('sha256', XOOPS_URL . '|XoopsModules27x/needs-more') . '.json';
    $snapshot = json_decode(file_get_contents($needsCache), true, 512, JSON_THROW_ON_ERROR);
    $snapshot['site']['min_xoops'] = '2.7.7';
    file_put_contents($needsCache, json_encode($snapshot, JSON_THROW_ON_ERROR));
    if ('unchecked' !== SystemModuleReleases::forModule($installable)['state']) {
        throw new RuntimeException('A choice made for another version of the site must be checked again.');
    }
    echo "PASS: module release discovery, comparison and cache isolation\n";
} finally {
    foreach (['xoops_cache', 'module_releases'] as $name) {
        $path = $fixture . '/caches/' . $name;
        if (is_dir($path)) {
            foreach (new FilesystemIterator($path) as $file) {
                if ($file->isFile()) {
                    unlink($file->getPathname());
                }
            }
            rmdir($path);
        }
    }
    rmdir($fixture . '/caches');
    rmdir($fixture);
}
