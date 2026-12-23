<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class ComponentLanguagePackTest extends TestCase
{
    protected function setUp(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
    }

    public function testManifestMatchesComponentsWithoutGuessingFilenamesOrVersions(): void
    {
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn([['language' => 'arabic', 'repo' => 'XoopsLanguages/arabic',
            'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/arabic/master/manifest.json']]);
        $fetcher->method('fetchManifest')->willReturn(['language' => 'arabic', 'code' => 'ar', 'name' => 'Arabic',
            'core' => ['2.7.1' => ['download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-core-2.7.1.zip']],
            'modules' => ['marquee' => ['2.48' => ['revision' => 2,
                'download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-module-marquee-marquee.2.48.zip']]]]);
        $validator = new LanguagePackValidator();
        $manager = new LanguageManager($fetcher, $validator, new LanguagePackInstaller($validator));
        $rows = $manager->getComponentPacks('arabic', [
            ['type' => 'core', 'component' => 'xoops', 'version' => '2.7.1'],
            ['type' => 'module', 'component' => 'marquee', 'version' => '2.48'],
            ['type' => 'module', 'component' => 'marquee', 'version' => '2.49'],
        ]);
        self::assertSame('2.7.1', $rows[0]['pack']->getCoreVersion());
        self::assertSame('marquee', $rows[1]['pack']->getComponent());
        self::assertSame(2, $rows[1]['pack']->getRevision());
        self::assertStringEndsWith('marquee-marquee.2.48.zip', $rows[1]['pack']->getDownloadUrl());
        self::assertNull($rows[2]['pack']);
    }

    public function testManifestFetchRejectsAnotherOrganizationsRepositoryBeforeNetwork(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LanguageManifestFetcher())->fetchManifest('arabic', 'https://raw.githubusercontent.com/SomeoneElse/arabic/master/manifest.json');
    }

    public function testReferenceRepositoryDoesNotEmptyTheLanguageSelector(): void
    {
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn([
            ['language' => 'arabic', 'repo' => 'XoopsLanguages/arabic', 'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/arabic/master/manifest.json'],
            ['language' => 'english-Reference', 'repo' => 'XoopsLanguages/english-Reference', 'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/english-Reference/master/manifest.json'],
            ['language' => 'bad', 'repo' => 'SomeoneElse/bad', 'manifest' => 'https://raw.githubusercontent.com/SomeoneElse/bad/master/manifest.json'],
        ]);
        $validator = new LanguagePackValidator();
        $manager = new LanguageManager($fetcher, $validator, new LanguagePackInstaller($validator));
        self::assertSame(['arabic'], array_column($manager->availableLanguages(), 'language'));
    }

    public function testObsoleteRepositoriesAreExcludedWithoutLosingTheTwoChinesePacks(): void
    {
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn(array_map(static fn ($language) => [
            'language' => $language, 'repo' => 'XoopsLanguages/' . $language,
            'manifest' => "https://raw.githubusercontent.com/XoopsLanguages/$language/master/manifest.json",
        ], ['chinese', 'aussie', 'elven', 'nederlands', 'schinese', 'tchinese']));
        $fetcher->expects(self::never())->method('fetchManifest');
        $validator = new LanguagePackValidator();
        $manager = new LanguageManager($fetcher, $validator, new LanguagePackInstaller($validator));
        self::assertSame(['schinese', 'tchinese'], array_column($manager->availableLanguages(), 'language'));
    }

    public function testCoreTableSeparatesLatestPublishedVersionFromCompatiblePackage(): void
    {
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn([
            ['language' => 'arabic', 'repo' => 'XoopsLanguages/arabic', 'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/arabic/master/manifest.json'],
        ]);
        $fetcher->method('fetchManifest')->willReturn(['language' => 'arabic', 'code' => 'ar', 'core' => [
            '2.7.1' => ['revision' => 3, 'download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-core-2.7.1.zip'],
            '2.7.10' => ['download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-core-2.7.10.zip'],
        ]]);
        $validator = new LanguagePackValidator();
        $manager = new LanguageManager($fetcher, $validator, new LanguagePackInstaller($validator));
        $row = $manager->getCoreLanguagePack('arabic', '2.7.1');
        self::assertSame('2.7.10', $row['latest_version']);
        self::assertSame('2.7.1', $row['target_version']);
        self::assertSame(3, $row['revision']);
        self::assertSame('available', $row['status']);
        self::assertTrue($row['selectable']);
        self::assertFalse($row['download_only']);
        $row = $manager->getCoreLanguagePack('arabic', '2.8.0-Alpha1');
        self::assertSame('2.7.10', $row['latest_version']);
        self::assertSame('2.7.10', $row['target_version']);
        self::assertSame('older', $row['status']);
        self::assertTrue($row['requires_override']);
        self::assertTrue($row['selectable']);
        self::assertFalse($row['download_only']);
        self::assertNull($manager->getComponentPacks('arabic', [['type' => 'core', 'component' => 'xoops', 'version' => '2.8.0-Alpha1']])[0]['pack']);
        self::assertFalse($manager->getCoreLanguagePack('arabic', '2.6.0')['selectable'], 'Do not silently choose a newer package.');
        $this->expectException(InvalidArgumentException::class);
        $manager->downloadCoreLanguagePack('arabic', '2.8.0-Alpha1', false);
    }

    public function testATestReleaseUsesThePackOfItsFinalVersion(): void
    {
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn([
            ['language' => 'arabic', 'repo' => 'XoopsLanguages/arabic', 'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/arabic/master/manifest.json'],
        ]);
        $core = [];
        foreach (['2.7.5', '2.8.0', '2.8.1'] as $version) {
            $core[$version] = ['download' => "https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-core-$version.zip"];
        }
        $fetcher->method('fetchManifest')->willReturn(['language' => 'arabic', 'code' => 'ar', 'core' => $core,
            'modules' => ['news' => ['1.8.0' => ['download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-module-news-1.8.0.zip']]]]);
        $validator = new LanguagePackValidator();
        $manager = new LanguageManager($fetcher, $validator, new LanguagePackInstaller($validator));
        foreach (['2.8.0-Alpha1', '2.8.0-Beta2', '2.8.0-RC1', '2.8.0'] as $site) {
            $row = $manager->getCoreLanguagePack('arabic', $site);
            self::assertSame('2.8.0', $row['target_version'], $site);
            self::assertSame('available', $row['status'], $site);
            self::assertFalse($row['requires_override'], $site);
        }
        $row = $manager->getCoreLanguagePack('arabic', '2.9.0-Alpha1');
        self::assertSame('2.8.1', $row['target_version'], 'Without a pack of its own, the newest older one is offered.');
        self::assertTrue($row['requires_override']);
        $rows = $manager->getComponentPacks('arabic', [['type' => 'module', 'component' => 'news', 'version' => '1.8.0-RC1']]);
        self::assertNull($rows[0]['pack'], 'Module packs still need an exact version.');
    }

    public function testModuleSignatureBindsComponentRevisionAndCompatibility(): void
    {
        $entry = ['sha256' => str_repeat('a', 64), 'revision' => 2, 'compatible_versions' => ['2.49']];
        $pack = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        self::assertSame('module', $pack->getType());
        self::assertTrue($pack->supportsVersion('2.49'));
        self::assertFalse($pack->supportsVersion('2.50'));
        self::assertNotSame($pack->signaturePayload(), LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'news')->signaturePayload());
        self::assertNotSame($pack->signaturePayload(), LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], ['revision' => 3] + $entry, '2.48', 'module', 'marquee')->signaturePayload());
    }

    public function testMalformedIntegrityMetadataIsNotTreatedAsUnsigned(): void
    {
        $this->expectException(InvalidArgumentException::class);
        LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], ['signature' => null], '2.7.1');
    }

    public function testInstalledPrereleaseUsesItsExplicitShippedReferenceContract(): void
    {
        $current = LanguageManager::coreVersion();
        self::assertStringStartsWith('2.8.', $current);
        foreach (['2.8.0-Alpha1', $current] as $version) {
            $result = (new LanguagePackValidator())->validate(XOOPS_ROOT_PATH . '/class/language/contracts', $version);
            self::assertTrue($result->failed(), $version);
            self::assertContains('_AM_SYSTEM_LANGUAGES_BROWSER', $result->getMissingConstants(), 'The contract of 2.8.0 must be used.');
        }
    }
}
