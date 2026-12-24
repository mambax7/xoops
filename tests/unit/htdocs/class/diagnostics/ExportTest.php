<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

require_once dirname(__DIR__, 4) . '/support/diagnostics/bootstrap.php';

use PHPUnit\Framework\TestCase;
use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Format\Change;
use Xoops\Diagnostics\Format\SnapshotDiff;
use Xoops\Diagnostics\Format\SnapshotFormatException;
use Xoops\Diagnostics\Format\SnapshotReader;
use Xoops\Diagnostics\LibraryInfo;
use Xoops\Diagnostics\ModuleInfo;
use Xoops\Diagnostics\Render\BbcodeRenderer;
use Xoops\Diagnostics\Render\HtmlRenderer;
use Xoops\Diagnostics\Render\JsonRenderer;
use Xoops\Diagnostics\Render\MarkdownRenderer;
use Xoops\Diagnostics\Render\TextRenderer;
use Xoops\Diagnostics\RequestInfo;
use Xoops\Diagnostics\Snapshot;
use Xoops\Diagnostics\StaticModuleReader;

final class ExportTest extends TestCase
{
    private const SECRET_ROOT   = '/home/acct4711/public_html';
    private const SECRET_PREFIX = 'zq9secret_';
    private const SECRET_HOST   = 'intranet.private-host.example';

    /** A site with problems in every category and private values in every admin-only place. */
    private static function site(array $with = []): Context
    {
        $root = self::SECRET_ROOT;

        return Contexts::make(array_merge([
            'rootPath'     => $root,
            'libPath'      => $root . '/xoops_lib',
            'varPath'      => $root . '/xoops_data',
            'siteUrl'      => 'http://' . self::SECRET_HOST,
            'cookieDomain' => 'wrong.example',
            'request'      => new RequestInfo('https', 'www.' . self::SECRET_HOST, $root),
            'config'       => ['debug_mode' => 1, 'template_set' => 'custom', 'theme_set' => 'xbootstrap5', 'cpanel' => 'modern', 'mail_method' => 'smtp', 'mail_from_set' => false],
            'files'        => new FakeFilesystem(
                [$root . '/mainfile.php', $root . '/xoops_data/data/secure.php'],
                [$root . '/install*' => [$root . '/install'], $root . '/upgrade*' => [$root . '/upgrade']],
                [$root . '/xoops_data/data/secure.php'],
            ),
            'db'           => new FakeDatabase([
                'VERSION()'          => [['11.4.4-MariaDB']],
                'sql_mode'           => [['']],
                'character_set'      => [['latin1']],
                'collation'          => [['latin1_swedish_ci']],
                'information_schema' => [['InnoDB', '40'], ['MyISAM', '2']],
                'UNIX_TIMESTAMP'     => [['1798000000']],
            ], self::SECRET_PREFIX),
            'php'          => new FakePhp('8.4.2', ['display_errors' => '1'], ['mysqli']),
            'modules'      => [
                new ModuleInfo('protector', true, '3.60', '3.60', '8.2', '2.7.0', null, false, true),
                new ModuleInfo('publisher', true, '1.08', '1.09', '8.2', '2.7.0', ['mysql' => '5.7'], true),
            ],
            'libraries'    => [new LibraryInfo('xoops/xmf', '1.5.0', '^1.6')],
        ], $with));
    }

    private static function snapshot(array $with = []): Snapshot
    {
        return (new Collector())->snapshot(self::site($with));
    }

    public function testNoPrivateValueReachesAnyExport(): void
    {
        $snapshot = self::snapshot();
        $exports  = [
            (new JsonRenderer())->render($snapshot),
            (new MarkdownRenderer())->render($snapshot),
            (new BbcodeRenderer())->render($snapshot),
            (new TextRenderer())->render($snapshot),
        ];
        foreach ($exports as $export) {
            foreach ([self::SECRET_ROOT, 'acct4711', self::SECRET_PREFIX, self::SECRET_HOST, 'wrong.example'] as $private) {
                self::assertStringNotContainsString($private, $export);
            }
        }
        // The administrator's own screen does show the path, marked as not exported.
        $screen = (new HtmlRenderer())->render($snapshot, 'http://x', ['json' => '', 'markdown' => '', 'bbcode' => ''], 'admin.php', '');
        self::assertStringContainsString(self::SECRET_ROOT . '/install', $screen);
        self::assertStringContainsString('not exported', $screen);
    }

    public function testCriticalFindingsComeFirstAndFactsAreNotCounted(): void
    {
        $snapshot = self::snapshot();
        $summary  = $snapshot->summary();

        self::assertSame('critical', $snapshot->findings[0]->severity->value);
        self::assertSame(count($snapshot->findings), array_sum($summary));
        self::assertGreaterThan(15, count($snapshot->facts));
        self::assertGreaterThanOrEqual(3, $summary['critical']);
    }

    public function testJsonRoundTripsThroughTheReader(): void
    {
        $json     = (new JsonRenderer())->render(self::snapshot());
        $document = (new SnapshotReader())->read($json);

        self::assertSame(1, $document['format_version']);
        self::assertSame(1, $document['read_from_version']);
        self::assertSame('web', $document['runtime']);
        self::assertNull($document['site_url']);
    }

    public function testTheScreenEscapesEverything(): void
    {
        $snapshot = self::snapshot(['config' => ['template_set' => '<script>alert(1)</script>']]);
        $screen   = (new HtmlRenderer())->render($snapshot, 'http://x', ['json' => '</textarea><b>', 'markdown' => '', 'bbcode' => ''], 'admin.php', '');

        self::assertStringNotContainsString('<script>alert(1)</script>', $screen);
        self::assertStringNotContainsString('</textarea><b>', $screen);
    }

    public function testReaderRefusesWhatItDoesNotUnderstand(): void
    {
        $reader   = new SnapshotReader();
        $document = json_decode((new JsonRenderer())->render(self::snapshot()), true);
        $cases    = [
            'not json'        => '{nope',
            'another schema'  => json_encode(['schema' => 'wp-support-snapshot', 'format_version' => 1]),
            'newer version'   => json_encode(['format_version' => 2] + $document),
            'extra field'     => json_encode($document + ['database_password' => 'x']),
            'extra in module' => json_encode(array_replace_recursive($document, ['modules' => [0 => ['path' => '/x']]])),
            'bad severity'    => json_encode(array_replace_recursive($document, ['findings' => [0 => ['severity' => 'fine']]])),
            'nested evidence' => json_encode(array_replace_recursive($document, ['findings' => [0 => ['evidence' => ['x' => ['y']]]]])),
        ];
        foreach ($cases as $name => $json) {
            try {
                $reader->read((string) $json);
                self::fail('Accepted: ' . $name);
            } catch (SnapshotFormatException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function testAnOlderFormatIsBroughtForwardOneVersionAtATime(): void
    {
        // Pretend the current format is version 3. Version 2 renamed nothing but
        // required "site_url"; version 3 added "min_db" to modules.
        $v1 = json_decode((new JsonRenderer())->render(self::snapshot()), true);
        unset($v1['site_url']);
        foreach ($v1['modules'] as &$module) {
            unset($module['min_db']);
        }
        unset($module);
        $steps  = [];
        $reader = new SnapshotReader([
            1 => static function (array $doc) use (&$steps): array {
                $steps[] = '1 to 2';

                return $doc + ['site_url' => null];
            },
            2 => static function (array $doc) use (&$steps): array {
                $steps[]        = '2 to 3';
                $doc['modules'] = array_map(static fn (array $m): array => $m + ['min_db' => null], $doc['modules']);

                return $doc;
            },
        ], 3);
        $document = $reader->read((string) json_encode($v1));

        self::assertSame(['1 to 2', '2 to 3'], $steps);
        self::assertSame(3, $document['format_version']);
        self::assertSame(1, $document['read_from_version']);
        self::assertArrayHasKey('min_db', $document['modules'][0]);

        // What the old version did not record must not show up as a change.
        $current = json_decode((new JsonRenderer())->render(self::snapshot()), true);
        self::assertSame([], (new SnapshotDiff())->compare($document, $current));

        $this->expectException(SnapshotFormatException::class);
        (new SnapshotReader([], 3))->read((string) json_encode($v1));
    }

    /** @return array<string, Change> */
    private static function diff(array $beforeWith, array $afterWith): array
    {
        $reader = new SnapshotReader();
        $before = $reader->read((new JsonRenderer())->render(self::snapshot($beforeWith)));
        $after  = $reader->read((new JsonRenderer())->render(self::snapshot($afterWith)));
        $byKey  = [];
        foreach ((new SnapshotDiff())->compare($before, $after) as $change) {
            $byKey[$change->area . ':' . $change->key] = $change;
        }

        return $byKey;
    }

    public function testARegeneratedReportHasNoDifferences(): void
    {
        $tomorrow                           = self::site()->db;
        $tomorrow->answers['UNIX_TIMESTAMP'] = [['1798086400']];

        self::assertSame([], self::diff(['now' => 1798000000], ['now' => 1798086400, 'db' => $tomorrow]));
    }

    public function testVersionStepsAreRankedByTheirSize(): void
    {
        $changes = self::diff(
            ['php' => new FakePhp('8.3.12', ['display_errors' => '1'], ['mysqli'])],
            ['php' => new FakePhp('8.4.2', ['display_errors' => '1'], ['mysqli']), 'xoopsVersion' => 'XOOPS 2.8.0-Beta1'],
        );

        self::assertSame(Change::HIGH, $changes['fact:php.version']->significance);
        self::assertSame(Change::MEDIUM, $changes['fact:xoops.version']->significance);
        self::assertSame(Change::HIGH, SnapshotDiff::versionStep('1.08', '1.09'));
        self::assertSame(Change::MEDIUM, SnapshotDiff::versionStep('8.4.1', '8.4.2'));
    }

    public function testNewProblemsAreHighAndResolvedOnesMedium(): void
    {
        $root    = self::SECRET_ROOT;
        $cleaned = new FakeFilesystem([$root . '/mainfile.php', $root . '/xoops_data/data/secure.php'], [], [$root . '/xoops_data/data/secure.php']);
        $changes = self::diff(['config' => ['debug_mode' => 0, 'template_set' => 'default']], ['files' => $cleaned]);

        self::assertSame(Change::HIGH, $changes['finding:security.debug_mode']->significance);
        self::assertSame('New problem', $changes['finding:security.debug_mode']->note);
        self::assertSame(Change::HIGH, $changes['fact:theme.template_set']->significance);
        self::assertSame(Change::MEDIUM, $changes['finding:security.install_dir (install)']->significance);
        self::assertSame('Resolved', $changes['finding:security.install_dir (install)']->note);
        self::assertSame('passed', $changes['finding:security.install_dir (install)']->after);
        self::assertArrayNotHasKey('finding:security.install_dir', $changes);
        self::assertSame(Change::HIGH, array_values($changes)[0]->significance, 'Most significant first');
    }

    public function testModuleChanges(): void
    {
        $changes = self::diff([], ['modules' => [
            new ModuleInfo('protector', false, '3.60', '3.60', '8.2', '2.7.0', null, false, true),
            new ModuleInfo('newbb', true, '5.10', '5.10', '8.2', '2.7.0', null, false),
        ]]);

        self::assertSame('Module added', $changes['module:newbb']->note);
        self::assertSame('Module removed', $changes['module:publisher']->note);
        self::assertSame(Change::HIGH, $changes['module:protector active']->significance);
    }

    public function testWebAgainstCliDoesNotInventProblems(): void
    {
        $changes = self::diff([], ['runtime' => Context::RUNTIME_CLI]);

        self::assertSame(Change::LOW, $changes['report:runtime']->significance);
        foreach ($changes as $key => $change) {
            self::assertNotSame(Change::HIGH, $change->significance, $key);
        }
    }

    public function testStaticModuleReaderUnderstandsBothStyles(): void
    {
        $root = sys_get_temp_dir() . '/xo-diag-' . bin2hex(random_bytes(4));
        mkdir($root . '/modules/classic/preloads', 0777, true);
        mkdir($root . '/modules/modern', 0777, true);
        mkdir($root . '/modules/computed', 0777, true);
        file_put_contents($root . '/modules/classic/xoops_version.php', "<?php\n\$modversion['version'] = '1.08-Stable';\n\$modversion[\"min_php\"]   = '8.2';\n\$modversion['min_xoops'] = '2.7.0';\nthrow new Exception('never executed');");
        file_put_contents($root . '/modules/classic/preloads/core.php', '<?php');
        file_put_contents($root . '/modules/modern/xoops_version.php', "<?php\n\$modversion = [\n    'name'    => _MI_UNDEFINED,\n    'version' => 2.5,\n    'min_php' => '8.4',\n];");
        file_put_contents($root . '/modules/computed/xoops_version.php', "<?php\n\$modversion['version'] = SOME_CONSTANT . '.1';");
        $reader = new StaticModuleReader($root, $root . '/lib');

        self::assertSame(['version' => '1.08-Stable', 'min_php' => '8.2', 'min_xoops' => '2.7.0'], $reader->read('classic'));
        self::assertSame(['version' => '2.5', 'min_php' => '8.4', 'min_xoops' => null], $reader->read('modern'));
        self::assertNull($reader->read('computed')['version']);
        self::assertNull($reader->read('../etc')['version']);
        self::assertTrue($reader->hasPreload('classic'));
        self::assertFalse($reader->hasPreload('modern'));
    }
}
