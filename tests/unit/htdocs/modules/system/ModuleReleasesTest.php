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

    public function testRetainsDifferentResultsForMissingAndEmptyRepositories(): void
    {
        $fetch = new ReflectionMethod(SystemModuleReleases::class, 'fetchReleases');
        $missing = $fetch->invoke(null, 'Example/module', static fn (): array => ['status' => 404, 'body' => '']);
        $empty = $fetch->invoke(null, 'Example/module', static fn (): array => ['status' => 200, 'body' => '[]']);

        $this->assertSame(['missing' => true], $missing);
        $this->assertTrue($empty['empty']);
        $this->assertNull($fetch->invoke(null, 'Example/module', static fn (): array => ['status' => 403, 'body' => '']));
    }

    public function testSelectsManifestRepositoryOrFallsBackToCanonicalOrganizations(): void
    {
        $repositories = new ReflectionMethod(SystemModuleReleases::class, 'repositories');

        $this->assertSame(['Example/module'], $repositories->invoke(null, ['module_github_repository' => 'Example/module'], 'sample'));
        $this->assertSame([], $repositories->invoke(null, ['module_github_repository' => 'Example/..'], 'sample'));
        $this->assertSame([], $repositories->invoke(null, [], 'system'));
        $this->assertSame(['XoopsModules27x/sample', 'XoopsModules25x/sample'], $repositories->invoke(null, [], 'sample'));
    }
}
