<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

require_once dirname(__DIR__, 4) . '/support/diagnostics/bootstrap.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Xoops\Diagnostics\Check\DisplayErrorsCheck;
use Xoops\Diagnostics\Check\LeftoverDirectoryCheck;
use Xoops\Diagnostics\Check\LibraryVersionCheck;
use Xoops\Diagnostics\Check\ModuleFilesCheck;
use Xoops\Diagnostics\Check\ModuleRequirementsCheck;
use Xoops\Diagnostics\Check\ModuleUpdatePendingCheck;
use Xoops\Diagnostics\Check\PhpIniCheck;
use Xoops\Diagnostics\Check\ProtectorCheck;
use Xoops\Diagnostics\Check\UrlConsistencyCheck;
use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\ContextFactory;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Format\SnapshotDiff;
use Xoops\Diagnostics\Format\SnapshotFormatException;
use Xoops\Diagnostics\Format\SnapshotReader;
use Xoops\Diagnostics\LibraryInfo;
use Xoops\Diagnostics\ModuleInfo;
use Xoops\Diagnostics\Render\HtmlRenderer;
use Xoops\Diagnostics\Render\JsonRenderer;
use Xoops\Diagnostics\RequestInfo;
use Xoops\Diagnostics\Severity;
use Xoops\Diagnostics\StaticModuleReader;

/**
 * The report has to work on the sites that need it: those where something is broken.
 */
final class RobustnessTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/xoops-diagnostics-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/modules', 0777, true);
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    /** A stand-in for XoopsModule: the four methods the collector calls. */
    private function module(string $dirname, string $version, bool $active = true, ?\Throwable $failure = null, string $prints = ''): object
    {
        mkdir($this->root . '/modules/' . $dirname, 0777, true);
        file_put_contents($this->root . '/modules/' . $dirname . '/xoops_version.php', '<?php');

        return new class ($dirname, $version, $active, $failure, $prints) {
            public function __construct(
                private string $dirname,
                private string $version,
                private bool $active,
                private ?\Throwable $failure,
                private string $prints,
            ) {
            }

            public function getVar(string $name, string $format = 's'): mixed
            {
                return ['dirname' => $this->dirname, 'version' => $this->version, 'isactive' => $this->active][$name] ?? null;
            }

            public function loadInfo(string $dirname, bool $verbose = true): void
            {
                echo $this->prints;
                if ($this->failure !== null) {
                    throw $this->failure;
                }
            }

            public function getInfo(string $name): mixed
            {
                return ['version' => $this->version, 'min_php' => '8.4', 'min_xoops' => '2.8.0'][$name] ?? false;
            }

            public function versionCompare(string $a, string $b): bool
            {
                return version_compare($a, $b, '<');
            }
        };
    }

    /** @param list<Finding> $findings */
    private static function severities(array $findings): array
    {
        return array_map(static fn (Finding $f): string => $f->severity->value, $findings);
    }

    private static function page(\Xoops\Diagnostics\Snapshot $snapshot): string
    {
        $json = (new JsonRenderer())->render($snapshot);

        return (new HtmlRenderer())->render($snapshot, 'https://example.org', ['json' => $json, 'markdown' => '', 'bbcode' => ''], '', '');
    }

    public function testOneBrokenModuleDoesNotEmptyTheModuleList(): void
    {
        $objects = [
            $this->module('news', '1.0'),
            $this->module('broken', '2.0', true, new \Error('Undefined constant "_MI_BROKEN_NAME"')),
            $this->module('wiki', '3.1', false),
        ];
        $modules = ContextFactory::describeModules($objects, $this->root, new StaticModuleReader($this->root, $this->root));

        self::assertSame(['news', 'broken', 'wiki'], array_map(static fn (ModuleInfo $m): string => $m->dirname, $modules));
        self::assertSame([null, 'metadata_error', null], array_map(static fn (ModuleInfo $m): ?string => $m->problem, $modules));
        self::assertSame('2.0', $modules[1]->versionDb);
        self::assertNull($modules[1]->versionFiles);

        $context  = Contexts::make(['modules' => $modules]);
        $findings = (new ModuleFilesCheck())->run($context);
        self::assertSame(['critical'], self::severities($findings));
        self::assertSame('broken', $findings[0]->subject);
        // The broken module is reported once, by its own check, and not again as "version unknown".
        self::assertSame(['passed'], self::severities((new ModuleUpdatePendingCheck())->run($context)));
    }

    public function testAMissingModuleFolderIsAFindingAndPrintsNothing(): void
    {
        $gone = $this->module('gone', '1.2', false, null, 'Module File for gone Not Found!');
        unlink($this->root . '/modules/gone/xoops_version.php');
        $loud = $this->module('loud', '1.0', true, null, 'Module File for loud Not Found!');

        ob_start();
        $modules = ContextFactory::describeModules([$gone, $loud], $this->root, new StaticModuleReader($this->root, $this->root));
        $printed = ob_get_clean();

        self::assertSame('', $printed);
        self::assertSame('folder_missing', $modules[0]->problem);
        self::assertNull($modules[1]->problem);
        $findings = (new ModuleFilesCheck())->run(Contexts::make(['modules' => $modules]));
        // Inactive: a warning. An active module without files would be critical.
        self::assertSame(['warning'], self::severities($findings));
        self::assertSame('folder_missing', $findings[0]->evidence['state']);
    }

    public function testProtectorIsUnknownNotMissingWhenTheModuleListIsUnavailable(): void
    {
        $check = new ProtectorCheck();

        $none = $check->run(Contexts::make(['runtime' => Context::RUNTIME_CLI]));
        self::assertSame(['unknown'], self::severities($none));
        self::assertSame('module_list_unavailable', $none[0]->evidence['reason']);

        $unreadable = $check->run(Contexts::make(['modules' => [new ModuleInfo('protector', true, '3.60', null, problem: 'metadata_error')]]));
        self::assertSame(['unknown'], self::severities($unreadable));
    }

    public function testTextThatIsNotUtf8DoesNotStopTheReport(): void
    {
        $latin1   = "1.0 B\xEAta";
        $snapshot = (new Collector())->snapshot(Contexts::make([
            'modules'   => [new ModuleInfo('legacy', true, $latin1, $latin1, null, null, null, true)],
            'libraries' => [new LibraryInfo('vendor/package', $latin1, '^1.0')],
        ]));
        $json = (new JsonRenderer())->render($snapshot);

        self::assertIsArray(json_decode($json, true, 512, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('1.0 B', $json);
        // The page renders too.
        self::assertStringContainsString('legacy', self::page($snapshot));
    }

    public function testLongEvidenceIsCutBetweenCharactersAndKeepsItsCount(): void
    {
        $finding = new Finding('x.y', Severity::Unknown, null, ['list' => str_repeat('é', 150)]);

        self::assertSame(1, preg_match('//u', (string) $finding->evidence['list']));
        self::assertLessThanOrEqual(200, strlen((string) $finding->evidence['list']));
        self::assertStringEndsWith('...', (string) $finding->evidence['list']);

        $modules = [];
        for ($i = 0; $i < 60; ++$i) {
            $modules[] = new ModuleInfo('module_number_' . $i, true, '1.0', '1.0', null, null, null, false);
        }
        $findings = (new ModuleRequirementsCheck())->run(Contexts::make(['modules' => $modules]));
        self::assertSame(60, $findings[0]->evidence['count']);
        self::assertStringEndsWith('...', (string) $findings[0]->evidence['modules']);
    }

    /** @return iterable<string, array{0: callable(array<string, mixed>): array<string, mixed>}> */
    public static function damagedSnapshots(): iterable
    {
        $set = static fn (string $list, string $field, mixed $value): callable => static function (array $d) use ($list, $field, $value): array {
            $d[$list][0][$field] = $value;

            return $d;
        };
        yield 'fact id is a list' => [$set('facts', 'id', [])];
        yield 'fact value is a map' => [$set('facts', 'value', ['a' => 1])];
        yield 'module dirname is a list' => [$set('modules', 'dirname', ['x'])];
        yield 'module version_db is a list' => [$set('modules', 'version_db', [])];
        yield 'module active is a text' => [$set('modules', 'active', 'yes')];
        yield 'module min_db is a text' => [$set('modules', 'min_db', '5.7')];
        yield 'library installed is a list' => [$set('libraries', 'installed', [])];
        yield 'library name is a number' => [$set('libraries', 'name', 7)];
        yield 'finding id is a list' => [$set('findings', 'id', [])];
        yield 'finding subject is a list' => [$set('findings', 'subject', ['a'])];
        yield 'finding evidence is a text' => [$set('findings', 'evidence', 'x')];
        yield 'finding severity is a list' => [$set('findings', 'severity', [])];
        yield 'generated_at is a list' => [static fn (array $d): array => ['generated_at' => []] + $d];
    }

    #[DataProvider('damagedSnapshots')]
    public function testADamagedSnapshotIsRefusedWithAMessage(callable $damage): void
    {
        $modules  = [new ModuleInfo('system', true, '2.1.16', '2.1.16', '8.4', '2.8.0', ['mysql' => '5.7'], false)];
        $good     = (new JsonRenderer())->render((new Collector())->snapshot(Contexts::make([
            'modules'   => $modules,
            'libraries' => [new LibraryInfo('xoops/xmf', '1.6.0', '^1.6')],
        ])));
        $reader   = new SnapshotReader();
        $document = json_decode($good, true, 512, JSON_THROW_ON_ERROR);
        // The undamaged document is accepted and compares with itself.
        self::assertSame([], (new SnapshotDiff())->compare($reader->read($good), $reader->read($good)));

        $this->expectException(SnapshotFormatException::class);
        $damaged = $reader->read(json_encode($damage($document), JSON_THROW_ON_ERROR));
        // Not reached for a refused document; a document that passes must at least compare.
        (new SnapshotDiff())->compare($damaged, $reader->read($good));
    }

    public function testAModuleBelowTwoMinimumsIsOneFinding(): void
    {
        $module   = new ModuleInfo('future', true, '1.0', '1.0', '9.0', '3.0.0', null, false);
        $findings = (new ModuleRequirementsCheck())->run(Contexts::make(['modules' => [$module]]));

        self::assertSame(['critical'], self::severities($findings));
        self::assertSame('future', $findings[0]->subject);
        self::assertSame('9.0', $findings[0]->evidence['php_minimum']);
        self::assertSame('3.0.0', $findings[0]->evidence['xoops_minimum']);
    }

    public function testAPhpMinimumThatTheCommandLineCannotCompareIsNotPassed(): void
    {
        $module   = new ModuleInfo('phponly', true, '1.0', '1.0', '9.0', null, null, false);
        $findings = (new ModuleRequirementsCheck())->run(Contexts::make(['runtime' => Context::RUNTIME_CLI, 'modules' => [$module]]));

        self::assertSame(['unknown'], self::severities($findings));
        self::assertSame('php_minimum_not_visible_on_cli', $findings[0]->evidence['reason']);
    }

    public function testChangedDatabaseMinimumsAreCompared(): void
    {
        $render = static fn (string $version): array => (new SnapshotReader())->read((new JsonRenderer())->render((new Collector())->snapshot(
            Contexts::make(['modules' => [new ModuleInfo('news', true, '1.0', '1.0', null, null, ['mysql' => $version], false)]])
        )));
        $changes = (new SnapshotDiff())->compare($render('5.7'), $render('8.0'));
        $keys    = array_map(static fn ($change): string => $change->key, $changes);

        self::assertContains('news min_db mysql', $keys);
    }

    public function testLibraryRowsAreGreenOnlyWhenTheConstraintWasEvaluated(): void
    {
        self::assertTrue(LibraryVersionCheck::state(new LibraryInfo('a/a', '1.2.3', '^1.2')));
        self::assertFalse(LibraryVersionCheck::state(new LibraryInfo('a/b', '2.0.0', '^1.2')));
        self::assertFalse(LibraryVersionCheck::state(new LibraryInfo('a/c', null, '^1.2')));
        self::assertNull(LibraryVersionCheck::state(new LibraryInfo('a/d', '1.0.0', '>=2.0')));
        self::assertNull(LibraryVersionCheck::state(new LibraryInfo('a/e', 'dev-main', '^1.0')));
        self::assertNull(LibraryVersionCheck::state(new LibraryInfo('a/f', '1.0.0', null)));
        // As Composer reads a caret below 0.1: the patch number is fixed.
        self::assertTrue(LibraryVersionCheck::satisfiesCaret('0.0.3', '^0.0.3'));
        self::assertFalse(LibraryVersionCheck::satisfiesCaret('0.0.4', '^0.0.3'));
        self::assertTrue(LibraryVersionCheck::satisfiesCaret('0.3.9', '^0.3.1'));

        $html = self::page((new Collector())->snapshot(Contexts::make(['libraries' => [new LibraryInfo('a/d', '1.0.0', '>=2.0')]])));
        self::assertStringNotContainsString('>Matches<', $html);
    }

    public function testASiteWithoutComposerDistJsonListsItsLibrariesWithoutComparingThem(): void
    {
        mkdir($this->root . '/lib/vendor/composer', 0777, true);
        file_put_contents($this->root . '/lib/vendor/composer/installed.json', json_encode([
            'packages' => [
                ['name' => 'xoops/xmf', 'version' => 'v1.6.2'],
                ['name' => 'smarty/smarty', 'version' => '5.4.1'],
                ['name' => 'phpunit/phpunit', 'version' => '12.0.0'],
            ],
            'dev-package-names' => ['phpunit/phpunit'],
        ]));

        // No composer.dist.json anywhere: the installed libraries, without the development tools.
        $libraries = \Xoops\Diagnostics\LibraryReader::read($this->root . '/lib', [$this->root . '/nowhere']);
        self::assertSame(['smarty/smarty', 'xoops/xmf'], array_map(static fn (LibraryInfo $l): string => $l->name, $libraries));
        self::assertSame('1.6.2', $libraries[1]->installed);
        self::assertNull($libraries[1]->expected);

        $findings = (new LibraryVersionCheck())->run(Contexts::make(['libraries' => $libraries]));
        self::assertSame(['not_applicable'], self::severities($findings));
        self::assertSame('no_expected_versions', $findings[0]->evidence['reason']);
        self::assertSame(2, $findings[0]->evidence['count']);
        $html = self::page((new Collector())->snapshot(Contexts::make(['libraries' => $libraries])));
        self::assertStringContainsString('>Not compared<', $html);
        self::assertStringNotContainsString('>Matches<', $html);

        // A Git checkout keeps composer.dist.json in another folder: then the versions are compared.
        mkdir($this->root . '/checkout');
        file_put_contents($this->root . '/checkout/composer.dist.json', json_encode(['require' => ['php' => '^8.4', 'xoops/xmf' => '^1.6']]));
        $compared = \Xoops\Diagnostics\LibraryReader::read($this->root . '/lib', [$this->root . '/checkout']);
        self::assertSame(['xoops/xmf'], array_map(static fn (LibraryInfo $l): string => $l->name, $compared));
        self::assertSame('^1.6', $compared[0]->expected);
        self::assertSame('^8.4', \Xoops\Diagnostics\LibraryReader::platformPhp($this->root . '/lib', [$this->root . '/checkout']));
        self::assertSame(['passed'], self::severities((new LibraryVersionCheck())->run(Contexts::make(['libraries' => $compared]))));
    }

    public function testAvatarsWithoutTheirFileAreCounted(): void
    {
        $uploads = Contexts::ROOT . '/uploads/';
        $cut     = 'avatars/cavt_6769d8a1b2c3d4e5.'; // 30 characters: the end of the name was lost
        self::assertSame(\Xoops\Diagnostics\Check\AvatarFilesCheck::COLUMN_LENGTH, strlen($cut));
        $rows = [['avatars/savt_ok.png'], [$cut], ['avatars/deleted.gif'], ['blank.gif'], ['../mainfile.php'], ['']];
        $run  = static fn (array $files, ?array $answer): array => (new \Xoops\Diagnostics\Check\AvatarFilesCheck())->run(Contexts::make([
            'files' => new FakeFilesystem([], [], $files),
            'db'    => new FakeDatabase(['avatar ORDER BY' => $answer]),
        ]));

        $findings = $run([$uploads . 'avatars/savt_ok.png'], $rows);
        self::assertSame(['warning'], self::severities($findings));
        self::assertSame(['checked' => 3, 'missing' => 2, 'cut_off' => 1, 'complete' => true], $findings[0]->evidence);
        // Counts only: no file name leaves the site.
        self::assertStringNotContainsString('cavt_', json_encode($findings[0]->evidence, JSON_THROW_ON_ERROR));

        $allThere = $run([$uploads . 'avatars/savt_ok.png', $uploads . $cut, $uploads . 'avatars/deleted.gif'], $rows);
        self::assertSame(['passed'], self::severities($allThere));
        self::assertSame(['passed'], self::severities($run([], [])));
        self::assertSame(['unknown'], self::severities($run([], null)));

        // An upload folder that cannot be seen says nothing about the avatars.
        $unseen = (new \Xoops\Diagnostics\Check\AvatarFilesCheck())->run(Contexts::make([
            'files' => $this->createStub(\Xoops\Diagnostics\Probe\FilesystemProbe::class), // isDir() is false
            'db'    => new FakeDatabase(['avatar ORDER BY' => $rows]),
        ]));
        self::assertSame(['unknown'], self::severities($unseen));

        // Names of older uploads can contain other characters. Only paths that lead out of uploads are skipped.
        $names = $run([$uploads . 'avatars/my photo (1).png'], [
            ['avatars/my photo (1).png'], ['avatars/é+a..b.png'], ['avatars/../../mainfile.php'], ['..\\mainfile.php'], ['/etc/passwd'], ['C:/x.png'],
        ]);
        self::assertSame(['checked' => 2, 'missing' => 1, 'cut_off' => 0, 'complete' => true], $names[0]->evidence);

        // More entries than the check reads: it says so, and counts only what it read.
        $many = $run([], array_fill(0, 5001, ['avatars/savt_gone.png']));
        self::assertSame(['checked' => 5000, 'missing' => 5000, 'cut_off' => 0, 'complete' => false], $many[0]->evidence);

        // What the warning asks for: the two entries without a file are deleted under
        // System > Avatars and the images uploaded again under new names. The warning is gone.
        $repaired = $run(
            [$uploads . 'avatars/savt_ok.png', $uploads . 'avatars/savt_new1.png', $uploads . 'avatars/savt_new2.gif'],
            [['avatars/savt_ok.png'], ['avatars/savt_new1.png'], ['avatars/savt_new2.gif'], ['blank.gif']],
        );
        self::assertSame(['passed'], self::severities($repaired));
        self::assertSame(['checked' => 3, 'missing' => 0, 'cut_off' => 0, 'complete' => true], $repaired[0]->evidence);
        self::assertStringContainsString(
            'Delete these entries under System > Avatars. The members concerned get the blank avatar and can upload their image again.',
            \Xoops\Diagnostics\Messages::message($findings[0]),
        );
    }

    public function testIniValuesAreReadAsPhpReadsThem(): void
    {
        foreach (['1', 'On', 'yes', 'TRUE', '2', ' on '] as $on) {
            self::assertTrue(PhpIniCheck::enabled($on), $on);
        }
        foreach (['0', 'Off', 'no', 'false', '', 'none'] as $off) {
            self::assertFalse(PhpIniCheck::enabled($off), $off);
        }
        $run = static fn (string $value): string => (new DisplayErrorsCheck())->run(
            Contexts::make(['php' => new FakePhp('8.4.2', ['display_errors' => $value])])
        )[0]->severity->value;
        self::assertSame('warning', $run('stderr'));
        self::assertSame('warning', $run('2'));
        self::assertSame('warning', $run('stdout'));
        self::assertSame('passed', $run('0'));
        self::assertSame('passed', $run('Off'));
    }

    public function testThePortInEffectIsCompared(): void
    {
        $run = static fn (string $siteUrl, string $scheme, string $host): string => (new UrlConsistencyCheck())->run(
            Contexts::make(['siteUrl' => $siteUrl, 'request' => new RequestInfo($scheme, $host, Contexts::ROOT)])
        )[0]->severity->value;

        self::assertSame('passed', $run('https://example.org', 'https', 'example.org'));
        self::assertSame('passed', $run('https://example.org:443', 'https', 'example.org'));
        self::assertSame('passed', $run('https://example.org', 'https', 'example.org:443'));
        self::assertSame('warning', $run('https://example.org', 'https', 'example.org:8443'));
        self::assertSame('passed', $run('http://example.org:8080', 'http', 'example.org:8080'));
    }

    public function testALeftoverFolderIsNamedNotNumbered(): void
    {
        $files    = new FakeFilesystem([], [Contexts::ROOT . '/upgrade*' => [Contexts::ROOT . '/upgrade-old']]);
        $findings = (new LeftoverDirectoryCheck('security.upgrade_dir', 'upgrade*', Severity::Warning))->run(Contexts::make(['files' => $files]));

        self::assertSame('upgrade-old', $findings[0]->subject);
        self::assertSame([], $findings[0]->evidence);
    }

    public function testTheCollectorCanRunWithoutATimeLimit(): void
    {
        $slow = new class implements \Xoops\Diagnostics\Check {
            public function id(): string
            {
                return 'test.slow';
            }

            public function run(Context $context): array
            {
                usleep(20000);

                return [new Finding('test.slow', Severity::Passed)];
            }
        };
        $limited   = (new Collector(0.01))->run(Contexts::make(), [$slow, $slow]);
        $unlimited = (new Collector(0.0))->run(Contexts::make(), [$slow, $slow]);

        self::assertSame(['passed', 'unknown'], self::severities($limited));
        self::assertSame(['passed', 'passed'], self::severities($unlimited));
    }

    public function testModuleMetadataIsReadFromCodeNotFromComments(): void
    {
        mkdir($this->root . '/modules/sample', 0777, true);
        file_put_contents($this->root . '/modules/sample/xoops_version.php', <<<'PHP'
            <?php
            // $modversion['version'] = '1.0';
            /* $modversion['min_php'] = '5.6'; */
            $modversion['version'] = '2.0';
            $modversion['min_php'] = '8.4';
            $modversion['config'][] = ['version' => '9.9'];
            PHP);
        mkdir($this->root . '/modules/listed', 0777, true);
        file_put_contents($this->root . '/modules/listed/xoops_version.php', <<<'PHP'
            <?php
            $modversion = [
                'blocks'    => [['version' => '7.7']],
                'version'   => '3.1',
                'min_xoops' => '2.8.0',
                'min_php'   => PHP_VERSION,
            ];
            PHP);
        $reader = new StaticModuleReader($this->root, $this->root);

        self::assertSame(['version' => '2.0', 'min_php' => '8.4', 'min_xoops' => null], $reader->read('sample'));
        self::assertSame(['version' => '3.1', 'min_php' => null, 'min_xoops' => '2.8.0'], $reader->read('listed'));
    }
}
