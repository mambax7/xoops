<?php

declare(strict_types=1);

namespace Xoops\Diagnostics\Tests;

require_once dirname(__DIR__, 4) . '/support/diagnostics/bootstrap.php';

use PHPUnit\Framework\TestCase;
use Xoops\Diagnostics\Check;
use Xoops\Diagnostics\Check\ClockDriftCheck;
use Xoops\Diagnostics\Check\CookieDomainCheck;
use Xoops\Diagnostics\Check\DisplayErrorsCheck;
use Xoops\Diagnostics\Check\ExtensionsCheck;
use Xoops\Diagnostics\Check\LibraryVersionCheck;
use Xoops\Diagnostics\Check\ModuleRequirementsCheck;
use Xoops\Diagnostics\Check\ModuleUpdatePendingCheck;
use Xoops\Diagnostics\Check\PathOutsideDocrootCheck;
use Xoops\Diagnostics\Check\ProtectorCheck;
use Xoops\Diagnostics\Check\SqlStrictModeCheck;
use Xoops\Diagnostics\Check\TableEngineCheck;
use Xoops\Diagnostics\Check\TemplateSetCheck;
use Xoops\Diagnostics\Check\UrlConsistencyCheck;
use Xoops\Diagnostics\CheckRegistry;
use Xoops\Diagnostics\Collector;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\LibraryInfo;
use Xoops\Diagnostics\ModuleInfo;
use Xoops\Diagnostics\RequestInfo;
use Xoops\Diagnostics\Severity;

final class ChecksTest extends TestCase
{
    /** @return list<string> */
    private static function severities(Check $check, Context $context): array
    {
        return array_map(static fn (Finding $f): string => $f->severity->value, $check->run($context));
    }

    public function testStrictModeIsReadFromTheDatabase(): void
    {
        $check = new SqlStrictModeCheck();
        self::assertSame(['passed'], self::severities($check, Contexts::make(['db' => new FakeDatabase(['sql_mode' => [['STRICT_TRANS_TABLES,NO_ZERO_DATE']]])])));
        self::assertSame(['warning'], self::severities($check, Contexts::make(['db' => new FakeDatabase(['sql_mode' => [['']]])])));
        self::assertSame(['unknown'], self::severities($check, Contexts::make(['db' => new FakeDatabase()])));
    }

    public function testMixedTableEnginesAreAWarning(): void
    {
        $mixed = Contexts::make(['db' => new FakeDatabase(['information_schema' => [['InnoDB', '40'], ['MyISAM', '3']]])]);
        $one   = Contexts::make(['db' => new FakeDatabase(['information_schema' => [['InnoDB', '43']]])]);

        self::assertSame(['warning'], self::severities(new TableEngineCheck(), $mixed));
        self::assertSame('InnoDB: 40, MyISAM: 3', (new TableEngineCheck())->run($mixed)[0]->evidence['engines']);
        self::assertSame(['passed'], self::severities(new TableEngineCheck(), $one));
    }

    public function testClockDriftBeyondTolerance(): void
    {
        $now = 1798000000;
        self::assertSame(['passed'], self::severities(new ClockDriftCheck(), Contexts::make(['db' => new FakeDatabase(['UNIX_TIMESTAMP' => [[(string) ($now + 5)]]])])));
        self::assertSame(['warning'], self::severities(new ClockDriftCheck(), Contexts::make(['db' => new FakeDatabase(['UNIX_TIMESTAMP' => [[(string) ($now - 400)]]])])));
    }

    public function testUrlMismatchBetweenWwwAndBareDomain(): void
    {
        $check = new UrlConsistencyCheck();
        self::assertSame(['passed'], self::severities($check, Contexts::make()));
        self::assertSame(['warning'], self::severities($check, Contexts::make(['request' => new RequestInfo('https', 'www.example.org', '/var/www')])));
        self::assertSame(['warning'], self::severities($check, Contexts::make(['request' => new RequestInfo('http', 'example.org', '/var/www')])));
        self::assertSame(['passed'], self::severities($check, Contexts::make(['request' => new RequestInfo('https', 'example.org:443', '/var/www')])));
        self::assertSame(['unknown'], self::severities($check, Contexts::make(['runtime' => Context::RUNTIME_CLI])));
    }

    public function testCookieDomainMustCoverTheHost(): void
    {
        $check = new CookieDomainCheck();
        self::assertSame(['passed'], self::severities($check, Contexts::make(['cookieDomain' => ''])));
        self::assertSame(['passed'], self::severities($check, Contexts::make(['cookieDomain' => '.example.org'])));
        self::assertSame(['passed'], self::severities($check, Contexts::make(['cookieDomain' => 'example.org', 'siteUrl' => 'https://www.example.org', 'request' => null])));
        self::assertSame(['critical'], self::severities($check, Contexts::make(['cookieDomain' => 'other.test'])));
        // "ample.org" must not be accepted as a suffix of "example.org".
        self::assertSame(['critical'], self::severities($check, Contexts::make(['cookieDomain' => 'ample.org'])));
    }

    public function testWebOnlyChecksAreUnknownOnTheCli(): void
    {
        $cli = Contexts::make(['runtime' => Context::RUNTIME_CLI]);
        self::assertSame(['unknown'], self::severities(new DisplayErrorsCheck(), $cli));
        self::assertSame(['unknown'], self::severities(new ExtensionsCheck('php.extensions_required', ['mysqli'], Severity::Critical), $cli));
        self::assertSame(['unknown'], self::severities(new PathOutsideDocrootCheck('security.lib_in_docroot', '/srv/site/xoops_lib'), $cli));
        // Inside the XOOPS root is decidable without a document root.
        self::assertSame(['warning'], self::severities(new PathOutsideDocrootCheck('security.lib_in_docroot', Contexts::ROOT . '/xoops_lib'), $cli));
    }

    public function testMissingExtensionsAreReportedOneByOne(): void
    {
        $context  = Contexts::make(['php' => new FakePhp('8.4.2', [], ['mysqli', 'session'])]);
        $findings = (new ExtensionsCheck('php.extensions_required', ['mysqli', 'session', 'fileinfo', 'filter'], Severity::Critical))->run($context);

        self::assertSame(['fileinfo', 'filter'], array_map(static fn (Finding $f): ?string => $f->subject, $findings));
        self::assertSame(Severity::Critical, $findings[0]->severity);
    }

    public function testALoadedExtensionWithoutItsSymbolsCountsAsMissing(): void
    {
        $context  = Contexts::make(['php' => new FakePhp('8.4.2', [], ['mysqli', 'session', 'sodium'], ['mysqli'])]);
        $findings = (new ExtensionsCheck('php.extensions_required', ['mysqli' => ['mysqli_report', 'mysqli'], 'session' => []], Severity::Critical))->run($context);

        self::assertCount(1, $findings);
        self::assertSame('mysqli', $findings[0]->subject);
        self::assertSame('mysqli_report', $findings[0]->evidence['missing_symbols']);
        self::assertSame(['warning'], self::severities(new \Xoops\Diagnostics\Check\TwoFactorReadinessCheck(), $context));
        self::assertSame(['passed'], self::severities(new \Xoops\Diagnostics\Check\TwoFactorReadinessCheck(), Contexts::make(['php' => new FakePhp('8.4.2', [], ['sodium'])])));
    }

    public function testProtectorStates(): void
    {
        $module = static fn (bool $active, bool $preload = true): ModuleInfo => new ModuleInfo('protector', $active, '3.60', '3.60', null, null, null, false, $preload);
        $check  = new ProtectorCheck();

        $system = new ModuleInfo('system', true, '2.1.16', '2.1.16');

        // No module list is not the same as "not installed".
        self::assertSame(['unknown'], self::severities($check, Contexts::make()));
        self::assertSame('module_list_unavailable', $check->run(Contexts::make())[0]->evidence['reason']);
        self::assertSame(['warning'], self::severities($check, Contexts::make(['modules' => [$system]])));
        self::assertSame('not_installed', $check->run(Contexts::make(['modules' => [$system]]))[0]->evidence['state']);
        self::assertSame(['warning'], self::severities($check, Contexts::make(['modules' => [$module(false)]])));
        self::assertSame(['warning'], self::severities($check, Contexts::make(['modules' => [$module(true, false)], 'config' => ['protector_global_disabled' => 0]])));
        self::assertSame(['critical'], self::severities($check, Contexts::make(['modules' => [$module(true)], 'config' => ['protector_global_disabled' => 1]])));
        self::assertSame(['passed'], self::severities($check, Contexts::make(['modules' => [$module(true)], 'config' => ['protector_global_disabled' => 0]])));
        self::assertSame(['unknown'], self::severities($check, Contexts::make(['modules' => [$module(true)]])));
    }

    public function testACustomTemplateSetIsFlagged(): void
    {
        self::assertSame(['passed'], self::severities(new TemplateSetCheck(), Contexts::make(['config' => ['template_set' => 'default']])));
        self::assertSame(['warning'], self::severities(new TemplateSetCheck(), Contexts::make(['config' => ['template_set' => 'mysite']])));
    }

    public function testPendingModuleUpdates(): void
    {
        $modules = [
            new ModuleInfo('publisher', true, '1.08', '1.09', '8.2', '2.7.0', null, true),
            new ModuleInfo('pm', true, '1.20', '1.20', '8.2', '2.7.0', null, false),
            new ModuleInfo('legacy', true, '1.0', null, null, null, null, null),
        ];
        $findings = (new ModuleUpdatePendingCheck())->run(Contexts::make(['modules' => $modules]));

        self::assertSame(['publisher', '*'], array_map(static fn (Finding $f): ?string => $f->subject, $findings));
        self::assertSame(['warning', 'unknown'], array_map(static fn (Finding $f): string => $f->severity->value, $findings));
    }

    public function testUndeclaredRequirementsAreUnknownNeverPassed(): void
    {
        $modules = [
            new ModuleInfo('modern', true, '1.0', '1.0', '8.2', '2.7.0'),
            new ModuleInfo('future', true, '1.0', '1.0', '9.0', '2.7.0'),
            new ModuleInfo('newcore', true, '1.0', '1.0', null, '4.0.0'),
            new ModuleInfo('silent', true, '1.0', '1.0'),
            new ModuleInfo('off', false, '1.0', '1.0', '9.9', '9.9'),
        ];
        $findings = (new ModuleRequirementsCheck())->run(Contexts::make(['modules' => $modules]));
        $bySubject = [];
        foreach ($findings as $finding) {
            $bySubject[$finding->subject ?? ''] = $finding->severity->value;
        }

        self::assertSame(['future' => 'critical', 'newcore' => 'critical', '*' => 'unknown'], $bySubject);
        self::assertSame('silent', $findings[2]->evidence['modules']);
    }

    public function testAPreReleaseCoreSatisfiesItsOwnVersion(): void
    {
        $modules  = [new ModuleInfo('umami', true, '1.0.0', '1.0.0', '8.4', '2.8.0')];
        $findings = (new ModuleRequirementsCheck())->run(Contexts::make(['modules' => $modules, 'xoopsVersion' => 'XOOPS 2.8.0-Alpha3']));

        self::assertSame(['passed'], array_map(static fn (Finding $f): string => $f->severity->value, $findings));
    }

    public function testCaretConstraints(): void
    {
        self::assertTrue(LibraryVersionCheck::satisfiesCaret('1.6.2', '^1.6'));
        self::assertTrue(LibraryVersionCheck::satisfiesCaret('v3.8.1', '^v3.4.0'));
        self::assertTrue(LibraryVersionCheck::satisfiesCaret('5.4.3', '^5'));
        self::assertFalse(LibraryVersionCheck::satisfiesCaret('1.5.9', '^1.6'));
        self::assertFalse(LibraryVersionCheck::satisfiesCaret('2.0.0', '^1.6'));
        self::assertFalse(LibraryVersionCheck::satisfiesCaret('0.3.1', '^0.2.0'));
        self::assertNull(LibraryVersionCheck::satisfiesCaret('1.6.2', '>=1.6 <3'));
        self::assertNull(LibraryVersionCheck::satisfiesCaret('dev-main', '^1.6'));
    }

    public function testLibraryDriftAndPlatformPhp(): void
    {
        $libraries = [
            new LibraryInfo('php', '8.3.6', '^8.4'),
            new LibraryInfo('xoops/xmf', '1.6.0', '^1.6'),
            new LibraryInfo('xoops/helpers', null, '^1.2.1'),
        ];
        $findings = (new LibraryVersionCheck())->run(Contexts::make(['libraries' => $libraries]));

        self::assertSame(['php', 'xoops/helpers'], array_map(static fn (Finding $f): ?string => $f->subject, $findings));
    }

    public function testAThrowingCheckBecomesUnknownAndTheRestStillRuns(): void
    {
        $broken = new class () implements Check {
            public function id(): string
            {
                return 'publisher.broken';
            }

            public function run(Context $context): array
            {
                throw new \RuntimeException('SELECT secret FROM /var/www/private');
            }
        };
        $findings = (new Collector())->run(Contexts::make(), [$broken, new TemplateSetCheck()]);

        self::assertCount(2, $findings);
        self::assertSame(Severity::Unknown, $findings[0]->severity);
        self::assertSame('publisher.broken', $findings[0]->id);
        self::assertSame(['reason' => 'check_failed', 'error' => 'RuntimeException'], $findings[0]->evidence);
    }

    public function testChecksAfterTheTimeBudgetAreUnknown(): void
    {
        $slow = new class () implements Check {
            public function id(): string
            {
                return 'test.slow';
            }

            public function run(Context $context): array
            {
                usleep(30000);

                return [new Finding('test.slow', Severity::Passed)];
            }
        };
        $findings = (new Collector(0.01))->run(Contexts::make(), [$slow, new TemplateSetCheck()]);

        self::assertSame('passed', $findings[0]->severity->value);
        self::assertSame('time_budget_exceeded', $findings[1]->evidence['reason']);
    }

    public function testEvidenceIsScalarAndBounded(): void
    {
        $finding = new Finding('a.b', Severity::Warning, null, ['ok' => 1, 'list' => ['x'], 'long' => str_repeat('x', 500), 7 => 'numeric key']);

        self::assertSame(['ok', 'long'], array_keys($finding->evidence));
        self::assertSame(200, strlen((string) $finding->evidence['long']));
    }

    public function testEveryRegisteredCheckHasATitleAndUniqueId(): void
    {
        $ids = array_map(static fn (Check $c): string => $c->id(), CheckRegistry::all(Contexts::make()));

        self::assertSame($ids, array_unique($ids));
        foreach ($ids as $id) {
            self::assertNotSame($id, \Xoops\Diagnostics\Messages::title($id), 'No title for ' . $id);
            self::assertMatchesRegularExpression('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $id);
        }
    }
}
