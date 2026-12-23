<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

require_once dirname(__DIR__, 4) . '/support/diagnostics/bootstrap.php';

use PHPUnit\Framework\TestCase;
use Xoops\Diagnostics\Check;
use Xoops\Diagnostics\Check\AnonymousAdminCheck;
use Xoops\Diagnostics\Check\DebugModeCheck;
use Xoops\Diagnostics\Check\DiskSpaceCheck;
use Xoops\Diagnostics\Check\HttpsCheck;
use Xoops\Diagnostics\Check\PhpIniCheck;
use Xoops\Diagnostics\Check\PhpSupportCheck;
use Xoops\Diagnostics\Check\UploadsIndexCheck;
use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Format\SnapshotReader;
use Xoops\Diagnostics\ModuleInfo;
use Xoops\Diagnostics\Overview;
use Xoops\Diagnostics\Render\HtmlRenderer;
use Xoops\Diagnostics\Render\JsonRenderer;
use Xoops\Diagnostics\Severity;

final class OverviewTest extends TestCase
{
    /** @return list<string> */
    private static function severities(Check $check, Context $context): array
    {
        return array_map(static fn (Finding $f): string => $f->severity->value, $check->run($context));
    }

    public function testProductionOnlyChecksDoNotApplyToADevelopmentSite(): void
    {
        $production  = Contexts::make(['siteUrl' => 'http://example.org', 'config' => ['debug_mode' => 1]]);
        $development = Contexts::make(['siteUrl' => 'http://example.lo', 'config' => ['debug_mode' => 1, 'environment' => 'development']]);

        self::assertSame(['warning'], self::severities(new DebugModeCheck(), $production));
        self::assertSame(['warning'], self::severities(new HttpsCheck(), $production));
        self::assertSame(['not_applicable'], self::severities(new DebugModeCheck(), $development));
        self::assertSame(['not_applicable'], self::severities(new HttpsCheck(), $development));
        // A development site with debug off and https still passes; nothing is hidden.
        $clean = Contexts::make(['config' => ['debug_mode' => 0, 'environment' => 'development']]);
        self::assertSame(['passed'], self::severities(new DebugModeCheck(), $clean));
        self::assertSame(['passed'], self::severities(new HttpsCheck(), $clean));
    }

    public function testPhpIsJudgedBySecuritySupportNotByNewerReleases(): void
    {
        $dates = ['8.1' => '2025-12-31', '8.2' => '2026-12-31', '8.3' => '2027-12-31', '8.4' => '2028-12-31'];
        $check = new PhpSupportCheck($dates, '2026-12-23');
        $on    = static fn (string $php, string $today): Context => Contexts::make(['php' => new FakePhp($php), 'now' => (int) strtotime($today . ' 12:00 UTC')]);

        self::assertSame(['passed'], self::severities($check, $on('8.3.6', '2026-12-23')));
        self::assertSame(['warning'], self::severities($check, $on('8.2.30', '2026-12-23')));
        self::assertSame(['critical'], self::severities($check, $on('8.2.30', '2027-01-02')));
        self::assertSame(['critical'], self::severities($check, $on('7.4.33', '2026-12-23')));
        // A branch the table has never heard of is unknown, however old the table is.
        self::assertSame(['unknown'], self::severities($check, $on('8.7.0', '2030-06-01')));
        // A date in the past stays true when the table is years old.
        self::assertSame(['critical'], self::severities($check, $on('8.4.2', '2031-01-01')));
        self::assertSame('2028-12-31', $check->run($on('8.4.2', '2026-12-23'))[0]->evidence['until']);
    }

    public function testShippedSupportTableLoads(): void
    {
        $root  = XOOPS_ROOT_PATH;
        $check = PhpSupportCheck::fromDataFile($root . '/class/diagnostics/data/support-dates.php');

        self::assertSame(['passed'], self::severities($check, Contexts::make(['php' => new FakePhp('8.6.1')])));
    }

    public function testPhpIniSettings(): void
    {
        $context = Contexts::make(['php' => new FakePhp('8.4.2', ['allow_url_include' => '1', 'log_errors' => '0', 'expose_php' => 'Off'])]);

        self::assertSame(['critical'], self::severities(new PhpIniCheck('security.allow_url_include', 'allow_url_include', false, Severity::Critical), $context));
        self::assertSame(['warning'], self::severities(new PhpIniCheck('php.log_errors', 'log_errors', true, Severity::Warning), $context));
        self::assertSame(['passed'], self::severities(new PhpIniCheck('security.expose_php', 'expose_php', false, Severity::Warning), $context));
        self::assertSame(['unknown'], self::severities(new PhpIniCheck('x.y', 'session.use_trans_sid', false, Severity::Warning), $context));
    }

    public function testDiskSpaceThresholds(): void
    {
        $with = static function (float $free): Context {
            $files       = new FakeFilesystem();
            $files->disk = ['free' => $free, 'total' => 100.0 * 1073741824];

            return Contexts::make(['files' => $files]);
        };

        self::assertSame(['passed'], self::severities(new DiskSpaceCheck(), $with(40.0 * 1073741824)));
        self::assertSame(['warning'], self::severities(new DiskSpaceCheck(), $with(10.0 * 1073741824)));
        self::assertSame(['critical'], self::severities(new DiskSpaceCheck(), $with(3.0 * 1073741824)));
        self::assertSame(['unknown'], self::severities(new DiskSpaceCheck(), Contexts::make()));
    }

    public function testAnonymousAdminRightsAreCritical(): void
    {
        self::assertSame(['critical'], self::severities(new AnonymousAdminCheck(), Contexts::make(['db' => new FakeDatabase(['group_permission' => [['2']]])])));
        self::assertSame(['passed'], self::severities(new AnonymousAdminCheck(), Contexts::make(['db' => new FakeDatabase(['group_permission' => [['0']]])])));
        self::assertSame(['unknown'], self::severities(new AnonymousAdminCheck(), Contexts::make()));
    }

    public function testUploadFoldersWithoutAnIndexFile(): void
    {
        $uploads = Contexts::ROOT . '/uploads';
        $files   = new FakeFilesystem([], [$uploads . '/*' => [$uploads . '/avatars', $uploads . '/files']], [$uploads . '/index.php', $uploads . '/avatars/index.html']);
        $finding = (new UploadsIndexCheck())->run(Contexts::make(['files' => $files]))[0];

        self::assertSame(Severity::Warning, $finding->severity);
        self::assertSame(['folders_checked' => 3, 'without_index' => 1], $finding->evidence);
    }

    public function testOverviewTilesComeFromTheSnapshotAndNothingElse(): void
    {
        $files        = new FakeFilesystem();
        $files->disk  = ['free' => 10.0 * 1073741824, 'total' => 100.0 * 1073741824];
        $files->trees = [Contexts::ROOT . '/uploads' => ['bytes' => 5242880, 'files' => 12, 'complete' => true]];
        $context      = Contexts::make([
            'files'   => $files,
            'config'  => ['debug_mode' => 1, 'environment' => 'development', 'theme_set' => 'xbootstrap5', 'template_set' => 'default', 'mail_method' => 'mail', 'mail_from_set' => false],
            'php'     => new FakePhp('8.4.2', ['upload_max_filesize' => '750M', 'post_max_size' => '64M']),
            'modules' => [
                new ModuleInfo('system', true, '2.1.13', '2.1.15', null, null, null, true),
                new ModuleInfo('publisher', true, '2.0.1', '2.0.1', '8.4', '2.8.0', null, false),
            ],
        ]);
        $snapshot = (new Collector())->snapshot($context);
        $tiles    = [];
        foreach ((new Overview($snapshot))->tiles() as $tile) {
            foreach ($tile['rows'] as [$label, $value, $tone]) {
                $tiles[$tile['title']][$label] = [$value, $tone];
            }
        }

        self::assertSame(['2 (2 active)', ''], $tiles['Modules']['Installed']);
        self::assertSame(['1', Overview::WARN], $tiles['Modules']['Update pending']);
        self::assertSame(['On (development)', ''], $tiles['Security']['Debug mode']);
        self::assertSame(['90%', Overview::WARN], $tiles['Storage']['Disk used']);
        self::assertSame(['5 MB', ''], $tiles['Storage']['Uploads']);
        self::assertSame(['64 MB', ''], $tiles['Storage']['Largest upload']);
        self::assertSame(['mail, no From address', Overview::WARN], $tiles['Users and mail']['Mail']);

        $summary = $snapshot->summary();
        self::assertGreaterThan(0, $summary['not_applicable']);
        self::assertSame(count($snapshot->findings), array_sum($summary));

        $json     = (new JsonRenderer())->render($snapshot);
        $document = (new SnapshotReader())->read($json);
        self::assertContains('not_applicable', array_column($document['findings'], 'severity'));

        $page = (new HtmlRenderer())->render($snapshot, 'http://x', ['json' => $json, 'markdown' => '', 'bbcode' => ''], 'admin.php', '');
        foreach (['data-xo-tab="overview"', 'data-xo-panel="compare"', 'Needs attention', 'Why it matters', 'Not applicable <span', 'Core and server'] as $expected) {
            self::assertStringContainsString($expected, $page);
        }
        self::assertSame(substr_count($page, '<section'), substr_count($page, '</section>'));
    }
}
