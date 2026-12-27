<?php
/**
 * Version and publication ordering for GitHub module releases.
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

namespace modulessystem;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SystemModuleReleases;

require_once XOOPS_ROOT_PATH . '/modules/system/class/ModuleReleases.php';

final class ModuleReleasesTest extends TestCase
{
    /** @return array<string, array{string, string|null}> */
    public static function versionCases(): array
    {
        return [
            'status contains a space' => ['5.1.0-Beta 7', '5.1.0-beta7'],
            'release candidate' => ['5.1.0-RC-1', '5.1.0-rc1'],
            'published tag' => ['v2.0.0-Beta2', '2.0.0-beta2'],
            'legacy final' => ['5.00_FINAL', '5.0.0'],
            'invalid tag' => ['maintenance', null],
        ];
    }

    #[DataProvider('versionCases')]
    public function testNormalizesModuleAndReleaseVersions(string $tag, ?string $expected): void
    {
        $normalize = new ReflectionMethod(SystemModuleReleases::class, 'normalizeVersion');
        $this->assertSame($expected, $normalize->invoke(null, $tag));
    }

    public function testPublicationDateWinsOverVersionAndInputOrder(): void
    {
        $stable = (object) ['tag_name' => '3.0.0', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-01-03T00:00:00Z'];
        $maintenance = (object) ['tag_name' => '2.9.5', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-01-05T00:00:00Z'];
        $beta = (object) ['tag_name' => '4.0.0-beta.1', 'draft' => false, 'prerelease' => true, 'published_at' => '2026-01-07T00:00:00Z'];
        $draft = (object) ['tag_name' => '4.0.0', 'draft' => true, 'prerelease' => false, 'published_at' => '2026-01-08T00:00:00Z'];

        $select = new ReflectionMethod(SystemModuleReleases::class, 'selectReleases');
        $this->assertSame(
            [
                'latest' => '4.0.0-beta.1',
                'stable' => '2.9.5',
                'latest_version' => '4.0.0-beta1',
                'stable_version' => '2.9.5',
            ],
            $select->invoke(null, [$stable, $draft, $beta, $maintenance]),
        );
    }

    public function testLeavesOutReleasesForANewerSite(): void
    {
        defined('XOOPS_VERSION') || require_once XOOPS_ROOT_PATH . '/include/version.php';
        $release = static fn (string $tag, string $day, ?string $notes): object => (object) [
            'tag_name' => $tag, 'draft' => false, 'prerelease' => false, 'published_at' => "2026-01-{$day}T00:00:00Z", 'body' => $notes,
        ];
        $select = new ReflectionMethod(SystemModuleReleases::class, 'selectReleases');
        $stable = static fn (string $notes): string => $select->invoke(null, [
            $release('1.0.0', '01', null), $release('1.5.0', '02', $notes),
        ])['stable'];
        $xoops = explode('-', trim(str_replace('XOOPS', '', XOOPS_VERSION)))[0];

        $this->assertSame('1.0.0', $stable('New! <!-- min_xoops: 99.0.0, min_php: 7.4 -->'));
        $this->assertSame('1.0.0', $stable("<!-- min_xoops: 2.5.10,\nmin_php: 99.1 -->"));
        $this->assertSame('1.5.0', $stable('<!-- min_xoops: ' . $xoops . '-Beta1, min_php: ' . PHP_VERSION . ' -->'));
        $this->assertSame('1.5.0', $stable('In the text only: min_xoops: 99.0.0'));
        $this->assertSame('1.5.0', $stable('<!-- min_xoops: soon -->'));
    }

    /** @return array<string, array{int, string, bool}> */
    public static function redirects(): array
    {
        $new = 'https://api.github.com/repositories/286066540/releases';

        return [
            'list' => [301, $new . '?per_page=30', true],
            'latest' => [301, $new . '/latest', true],
            'temporary' => [307, $new . '/latest', true],
            'no redirect' => [200, $new, false],
            'other host' => [301, 'https://api.github.com.example.com/repositories/1/releases', false],
            'no https' => [301, 'http://api.github.com/repositories/1/releases', false],
            'other path' => [301, 'https://api.github.com/repositories/1/../../user', false],
            'line break' => [301, $new . "\n", false],
            'empty' => [301, '', false],
        ];
    }

    #[DataProvider('redirects')]
    public function testFollowsOnlyARepositoryWithANewPlace(int $status, string $target, bool $follow): void
    {
        $moved = new ReflectionMethod(SystemModuleReleases::class, 'movedTo');
        $this->assertSame($follow ? $target : null, $moved->invoke(null, $status, $target));
    }

    public function testRetainsDifferentResultsForMissingAndEmptyRepositories(): void
    {
        $fetch = new ReflectionMethod(SystemModuleReleases::class, 'fetchReleases');
        $missing = $fetch->invoke(null, 'Example/module', static fn (): array => ['status' => 404, 'body' => '']);
        $empty = $fetch->invoke(null, 'Example/module', static fn (): array => ['status' => 200, 'body' => '[]']);

        $this->assertSame(['missing' => true], $missing);
        $this->assertTrue($empty['empty']);
        $this->assertNull($fetch->invoke(null, 'Example/module', static fn (): array => ['status' => 403, 'body' => '']));
    }

    public function testTheNamedRepositoryCountsAndXoopsModulesIsTheDefault(): void
    {
        $repository = new ReflectionMethod(SystemModuleReleases::class, 'repository');

        $this->assertSame('tad0616/sample', $repository->invoke(null, ['module_github_repository' => 'tad0616/sample'], 'sample'));
        $this->assertNull($repository->invoke(null, ['module_github_repository' => 'Example/..'], 'sample'));
        $this->assertNull($repository->invoke(null, ['module_github_repository' => ''], 'sample'));
        $this->assertNull($repository->invoke(null, [], 'system'));
        $this->assertNull($repository->invoke(null, [], null));
        $this->assertSame('XoopsModules/sample', $repository->invoke(null, [], 'sample'));
    }
}
