<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class LanguagePackImprovementsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
        $this->root = sys_get_temp_dir() . '/xoops-pack-quality-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    private function put(string $path, string $bytes): void
    {
        $target = $this->root . '/' . $path;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0700, true);
        }
        file_put_contents($target, $bytes);
    }

    private function pack(string $type = 'core'): LanguagePackInfo
    {
        return new LanguagePackInfo('arabic', 'ar', 'Arabic', 'العربية', true, 'active', 100, 1, 1, '', '', '', '2.8.0', type: $type, component: $type === 'core' ? 'xoops' : 'example');
    }

    public function testRejectedNetworkRequestExplainsWhyAndPropagatesToManifest(): void
    {
        $policy = new LanguagePackSecurityPolicy(resolver: static fn () => ['127.0.0.1']);
        $client = new LanguageRemoteClient($policy);
        $fetcher = new LanguageManifestFetcher($this->root, $policy, $client);
        try {
            $fetcher->fetchIndex();
            self::fail('Private addresses must not be contacted.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('DNS', $error->getMessage());
            self::assertStringNotContainsString('127.0.0.1', $error->getMessage());
        }
    }

    private function locale(string $folder, string $native, string $english, bool $enabled = false): \Xmf\I18n\Xoops\Registry\LocaleRow
    {
        return new \Xmf\I18n\Xoops\Registry\LocaleRow(7, $folder, $folder, $native, $english, 'ltr', 'UTF-8', 'en_US', $enabled, false, 30, 'xx.svg', '2.8.0', 90);
    }

    public function testMissingNamesAreFilledAndEnteredNamesAreKept(): void
    {
        $changed = InstalledLanguagePackDiscovery::rowsWithBetterNames([
            $this->locale('german', '', ''),
            $this->locale('french', 'French', 'French'),
            $this->locale('tchinese', '', ''),
            $this->locale('spanish', 'Castellano', 'Spanish'),
            $this->locale('english', 'English', 'English'),
        ], [
            ['folder' => 'german', 'native_name' => 'Deutsch', 'english_name' => 'German'],
            ['folder' => 'french', 'native_name' => 'Français', 'english_name' => 'French'],
            ['folder' => 'spanish', 'native_name' => 'Español', 'english_name' => 'Spanish'],
        ]);

        self::assertSame([
            ['german', 'Deutsch', 'German'],
            ['french', 'Français', 'French'],
            ['tchinese', 'Chinese (Traditional)', 'Chinese (Traditional)'],
        ], array_map(static fn ($row): array => [$row->legacyFolder, $row->nativeName, $row->englishName], $changed));
        self::assertEquals($this->locale('german', 'Deutsch', 'German'), $changed[0], 'Everything but the names stays.');
    }

    /**
     * cURL keeps only the last entry for a host and port, so one entry has to name every address.
     */
    public function testAllAddressesOfAHostShareOneEntry(): void
    {
        $entry = new ReflectionMethod(LanguageRemoteClient::class, 'resolveEntry');
        self::assertSame(
            'example.com:443:192.0.2.10,192.0.2.11,[2001:db8::1]',
            $entry->invoke(null, 'example.com', ['192.0.2.10', '192.0.2.11', '2001:db8::1'])
        );
    }

    /**
     * Without this entry, a new version of XOOPS refuses every language pack.
     */
    public function testThisVersionKnowsTheTextsThatAPackNeeds(): void
    {
        $source = (string) file_get_contents(XOOPS_ROOT_PATH . '/include/version.php');
        self::assertSame(1, preg_match("/'XOOPS_VERSION', 'XOOPS ([^']+)'/", $source, $match));
        $folder  = XOOPS_ROOT_PATH . '/class/language/contracts/';
        $aliases = json_decode((string) file_get_contents($folder . 'versions.json'), true, 4, JSON_THROW_ON_ERROR);

        self::assertFileExists($folder . ($aliases[$match[1]] ?? $match[1]) . '/required-constants.json');
    }

    /**
     * The progress of every language pack is counted with this list.
     */
    public function testTheListOfTextsMatchesTheEnglishFiles(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(XOOPS_ROOT_PATH) . '/tools/build-language-contract.php') . ' 2.8.0 --check 2>&1', $output, $code);
        self::assertSame(0, $code, 'Run "php tools/build-language-contract.php 2.8.0" and commit the list. ' . implode("\n", $output));
    }

    /** @return array<string, array{int, bool}> */
    public static function progress(): array
    {
        return ['complete' => [10, true], 'enough' => [7, true], 'too little' => [6, false]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('progress')]
    public function testAPackWithSeventyPercentIsAccepted(int $texts, bool $accepted): void
    {
        $names = array_map(static fn (int $number): string => '_TEXT' . $number, range(1, 10));
        $this->put('contracts/2.8.0/required-constants.json', json_encode(['constants' => array_fill_keys($names, 'global.php')], JSON_THROW_ON_ERROR));
        $defines = array_map(static fn (string $name): string => "define('{$name}', 'x');", array_slice($names, 0, $texts));
        $this->put('pack/htdocs/language/german/global.php', '<?php ' . implode(' ', $defines));

        $result = (new LanguagePackValidator($this->root . '/contracts'))->validate($this->root . '/pack', '2.8.0');
        self::assertSame([$accepted, 10 - $texts], [$result->passed(), $result->getMissingCount()]);
    }

    /**
     * The numbers are fixed by libcurl. They are written out here because a constant that
     * PHP does not define was the bug: it replaced every message with an engine error.
     */
    #[\PHPUnit\Framework\Attributes\RequiresPhpExtension('curl')]
    #[\PHPUnit\Framework\Attributes\DataProvider('transferErrors')]
    public function testFailedTransferNamesItsCause(int $error, string $expected): void
    {
        $describe = new ReflectionMethod(LanguageRemoteClient::class, 'describeTransferError');
        self::assertStringContainsString($expected, $describe->invoke(null, $error));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function transferErrors(): array
    {
        return [
            'proxy name not resolved'         => [5, 'DNS lookup failed'],
            'host name not resolved'          => [6, 'DNS lookup failed'],
            'connection refused'              => [7, 'HTTPS connection failed'],
            'timeout'                         => [28, 'timed out'],
            'certificate rejected'            => [60, 'curl.cainfo'],
            'certificate bundle not readable' => [77, 'curl.cainfo'],
            'any other error'                 => [56, 'cURL error 56'],
        ];
    }

    public function testDirectionFailureIsNotAnOverridableCompletenessFailure(): void
    {
        $this->put('stage/htdocs/language/arabic/global.php', "<?php define('_TEXT_DIRECTION', 'ltr');");
        $result = (new LanguagePackValidator())->validateQuality($this->root . '/stage', $this->root . '/live', $this->pack());
        self::assertTrue($result->failed());
        self::assertSame([], $result->getMissingConstants());
        self::assertStringContainsString('_TEXT_DIRECTION', $result->getMessage());
    }

    public function testHeuristicDirectionDisagreementIsReportedWithoutRejectingExplicitMetadata(): void
    {
        $this->put('stage/htdocs/language/arabic/global.php', "<?php define('_TEXT_DIRECTION', 'ltr');");
        $pack = new LanguagePackInfo('arabic', 'ar', 'Arabic', 'العربية', false, 'active', 100, 1, 1, '', '', '', '2.8.0');
        $result = (new LanguagePackValidator())->validateQuality($this->root . '/stage', $this->root . '/live', $pack);
        self::assertTrue($result->passed());
        self::assertStringContainsString('direction metadata', implode(' ', $result->getWarnings()));
    }

    public function testExplicitLatinScriptPackIsNotRejectedByLanguageDirectionHeuristic(): void
    {
        $this->put('stage/htdocs/language/kurdish/global.php', "<?php define('_TEXT_DIRECTION', 'ltr');");
        $pack = new LanguagePackInfo('kurdish', 'ku_Latn', 'Kurdish', 'Kurdî', false, 'active', 100, 1, 1, '', '', '', '2.8.0');
        $result = (new LanguagePackValidator())->validateQuality($this->root . '/stage', $this->root . '/live', $pack);
        self::assertTrue($result->passed(), $result->getMessage());
    }

    public function testModernCatalogsAreCheckedWithoutExecutingPhp(): void
    {
        $this->put('stage/htdocs/locale/ar/global.php', "<?php return ['_TEXT_DIRECTION' => 'rtl', '_CHARSET' => 'ISO-8859-1'];");
        $result = (new LanguagePackValidator())->validateQuality($this->root . '/stage', $this->root . '/live', $this->pack());
        self::assertTrue($result->failed());
        self::assertStringContainsString('_CHARSET', $result->getMessage());
    }

    public function testMailPlaceholdersAndFileHealthAreWarningsWithFallback(): void
    {
        $this->put('live/language/english/mail_template/welcome.tpl', 'Welcome {X_UNAME}');
        $this->put('live/language/english/mail_template/missing.tpl', 'Hello');
        $this->put('stage/htdocs/locale/ar/mail_template/welcome.tpl', "\xEF\xBB\xBFHello {UNAME}");
        $this->put('stage/htdocs/locale/ar/empty.tpl', '');
        $result = (new LanguagePackValidator())->validateQuality($this->root . '/stage', $this->root . '/live', $this->pack());
        self::assertTrue($result->passed());
        self::assertStringContainsString('placeholder', implode(' ', $result->getWarnings()));
        self::assertStringContainsString('BOM', implode(' ', $result->getWarnings()));
        self::assertStringContainsString('empty', implode(' ', $result->getWarnings()));
        self::assertStringContainsString('missing.tpl', implode(' ', $result->getWarnings()));
        self::assertStringNotContainsString('welcome.tpl is missing', implode(' ', $result->getWarnings()));
    }

    public function testModuleMailChecksStayWithinTheirOwnComponent(): void
    {
        $this->put('live/language/english/mail_template/unrelated.tpl', 'Core only');
        $this->put('live/modules/example/language/english/mail_template/notice.tpl', '{X_UNAME}');
        $this->put('stage/htdocs/modules/example/language/arabic/mail_template/notice.tpl', '{X_UNAME}');
        $result = (new LanguagePackValidator())->validateQuality($this->root . '/stage', $this->root . '/live', $this->pack('module'));
        self::assertTrue($result->passed());
        self::assertSame([], $result->getWarnings());
    }

    public function testModuleFollowupUsesInstalledVersionAndRejectsUninstalledTargets(): void
    {
        require_once XOOPS_ROOT_PATH . '/modules/system/admin/languages/LanguageAdminService.php';
        $this->put('live/language/arabic/global.php', '<?php');
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $result = $this->createStub(mysqli_result::class);
        $rows = [];
        $database->method('query')->willReturnCallback(static function () use ($result, &$rows) {
            $rows = [['dirname' => 'marquee', 'version' => '2.48']];
            return $result;
        });
        $database->method('isResultSet')->willReturn(true);
        $database->method('fetchArray')->willReturnCallback(static function () use (&$rows) { return array_shift($rows) ?? false; });
        $database->expects(self::never())->method('exec');
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn([['language' => 'arabic', 'repo' => 'XoopsLanguages/arabic', 'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/arabic/master/manifest.json']]);
        $fetcher->method('fetchManifest')->willReturn(['language' => 'arabic', 'code' => 'ar', 'modules' => ['marquee' => [
            '2.48' => ['download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-marquee-2.48.zip'],
            '2.49' => ['download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-marquee-2.49.zip'],
        ]]]);
        $validator = new LanguagePackValidator();
        $manager = new LanguageManager($fetcher, $validator, new LanguagePackInstaller($validator, liveRoot: $this->root . '/live', varRoot: $this->root . '/var'));
        $service = new SystemLanguageAdminService($database, new Xmf\I18n\Xoops\Registry\LocaleRegistry($database),
            new Xmf\I18n\Xoops\Catalog\OverrideRepository($database), $manager, $this->root . '/live', $this->root . '/var');
        $row = $service->moduleLanguagePack('arabic', 'marquee');
        self::assertTrue($row['selectable']);
        self::assertSame('2.48', $row['version']);
        self::assertSame('2.48', $row['target_version']);
        self::assertFalse($row['requires_override']);
        $this->expectException(InvalidArgumentException::class);
        $service->moduleLanguagePack('arabic', '../uninstalled');
    }

    public function testBundledModulesDoNotOfferStandaloneTranslationLink(): void
    {
        $source = file_get_contents(XOOPS_ROOT_PATH . '/modules/system/admin/modulesadmin/modulesadmin.php');
        self::assertMatchesRegularExpression(
            '/if \(!in_array\(\$dirname, \[\x27system\x27, \x27profile\x27, \x27pm\x27, \x27protector\x27\], true\)\) \{[^}]+translation_module=/s',
            $source
        );
    }
}
