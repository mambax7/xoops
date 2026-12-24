<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LanguagePackSecurityTest extends TestCase
{
    private string $temporaryRoot;
    private string $signingKey;

    protected function setUp(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
        require_once XOOPS_ROOT_PATH . '/modules/system/admin/languages/LanguageAdminService.php';
        $this->signingKey = sodium_crypto_sign_keypair();

        $this->temporaryRoot = sys_get_temp_dir() . '/xoops_language_security_' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($this->temporaryRoot, 0750, true));
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->temporaryRoot);
    }

    #[Test]
    public function validatorFailsClosedWhenContractIsMissing(): void
    {
        $validator = new LanguagePackValidator($this->temporaryRoot . '/contracts');
        $result = $validator->validate($this->temporaryRoot, '2.8.0');

        self::assertTrue($result->failed());
        self::assertStringContainsString('No required-constants contract', $result->getMessage());
    }

    #[Test]
    public function publishedLegacyLayoutsNormalizeOnlyTheirOwnLanguagePaths(): void
    {
        $inspector = new LanguagePackArchiveInspector(new LanguagePackSecurityPolicy());
        foreach ([
            ['brazilian', 'pt_BR', 'class/xoopseditor/tinymce5/brazilian.php', 'class/xoopseditor/tinymce5/language/brazilian.php'],
            ['croatian', 'hr', 'install/language/hrvatski/support.png', 'install/language/croatian/support.png'],
        ] as [$language, $locale, $old, $new]) {
            $zip = $this->archive($language . '.zip', ['htdocs/' . $old => 'translation']);
            $stage = $this->temporaryRoot . '/' . $language;
            $result = $inspector->extract($zip, $stage, $language, $locale);
            self::assertTrue($result->passed(), $result->getMessage());
            self::assertSame('translation', file_get_contents($stage . '/htdocs/' . $new));
            $collision = $this->archive($language . '-duplicate.zip', ['htdocs/' . $old => 'first', 'htdocs/' . $new => 'second']);
            self::assertTrue($inspector->extract($collision, $stage . '-duplicate', $language, $locale)->passed());
            self::assertSame('second', file_get_contents($stage . '-duplicate/htdocs/' . $new), 'The canonical file wins over the legacy copy.');
            self::assertTrue($inspector->extract($zip, $stage . '-foreign', 'german', 'de')->failed());
        }
    }

    #[Test]
    public function acceptedOfficialItalianPackRepairsStaleCharsetAndPreservesBundledThemeEdits(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', '{"constants":{"_CHARSET":"global.php"}}');
        $theme = 'themes/xbootstrap5/language/italian/main.php';
        mkdir($this->temporaryRoot . '/live/' . dirname($theme), 0750, true);
        file_put_contents($this->temporaryRoot . '/live/' . $theme, "<?php define('_THEME', 'Keep my edits');");
        $zip = $this->archive('italian.zip', [
            'htdocs/language/italian/global.php' => "<?php define('_CHARSET', 'ISO-8859-1'); define('_TEXT', 'Città');",
            'htdocs/' . $theme => "<?php define('_THEME', 'Published text');",
        ]);
        $pack = LanguagePackInfo::fromManifest('italian', ['code' => 'it'], [
            'download' => 'https://github.com/XoopsLanguages/italian/releases/download/latest/italian-core-2.7.1.zip',
        ], '2.7.1');
        $installer = new LanguagePackInstaller(new LanguagePackValidator(dirname($contract)),
            liveRoot: $this->temporaryRoot . '/live', varRoot: $this->temporaryRoot . '/var');
        $apply = new ReflectionMethod($installer, 'applyArchive');
        $result = $apply->invoke($installer, $pack, '2.8.0', $zip, null, true, hash_file('sha256', $zip));
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertStringContainsString("define('_CHARSET', 'UTF-8')", file_get_contents($this->temporaryRoot . '/live/language/italian/global.php'));
        self::assertStringContainsString('Keep my edits', file_get_contents($this->temporaryRoot . '/live/' . $theme));
        self::assertStringContainsString('_CHARSET', implode(' ', $result->getWarnings()));
        self::assertStringContainsString($theme, implode(' ', $result->getWarnings()));
        $receipt = json_decode(file_get_contents($this->temporaryRoot . '/var/language_manager/files/italian.json'), true);
        self::assertArrayNotHasKey($theme, $receipt['files'], 'Preserved files must not become managed or removable.');
    }

    #[Test]
    public function coreInventorySeparatesDiskLanguagesFromAvailableRepositories(): void
    {
        foreach (['schinese', 'portuguesebr'] as $folder) {
            mkdir($this->temporaryRoot . '/live/language/' . $folder, 0750, true);
            file_put_contents($this->temporaryRoot . '/live/language/' . $folder . '/global.php', '<?php');
        }
        $db = $this->createMock(XoopsMySQLDatabase::class);
        $db->method('prefix')->willReturnCallback(static fn ($table) => 'test_' . $table);
        $db->method('query')->willReturn(false);
        $db->expects(self::never())->method('exec');
        $manager = $this->getMockBuilder(LanguageManager::class)->disableOriginalConstructor()->getMock();
        $service = new SystemLanguageAdminService($db, new Xmf\I18n\Xoops\Registry\LocaleRegistry($db, $this->temporaryRoot . '/registry'),
            new Xmf\I18n\Xoops\Catalog\OverrideRepository($db), $manager,
            $this->temporaryRoot . '/live', $this->temporaryRoot . '/var');
        $installed = $service->installedLocales('english');
        self::assertSame(['portuguesebr', 'schinese'], array_column($installed, 'folder'));
        self::assertFalse($installed[0]['is_enabled']);
        $directory = [
            ['language' => 'schinese', 'code' => 'zh-CN'], ['language' => 'tchinese', 'code' => 'zh-TW'],
            ['language' => 'brazilian', 'code' => 'pt-BR'], ['language' => 'portuguesebr', 'code' => 'pt-BR'],
            ['language' => 'french', 'code' => 'fr'],
        ];
        self::assertSame(['tchinese', 'french'], array_column($service->availableCoreLanguages($directory), 'language'));
        $emptyService = new SystemLanguageAdminService($db, new Xmf\I18n\Xoops\Registry\LocaleRegistry($db, $this->temporaryRoot . '/empty-registry'),
            new Xmf\I18n\Xoops\Catalog\OverrideRepository($db), $manager,
            $this->temporaryRoot . '/empty', $this->temporaryRoot . '/empty-var');
        self::assertSame(['schinese', 'tchinese', 'brazilian', 'french'], array_column($emptyService->availableCoreLanguages($directory), 'language'));
        mkdir($this->temporaryRoot . '/live/language/schinese_utf8', 0750, true);
        file_put_contents($this->temporaryRoot . '/live/language/schinese_utf8/global.php', '<?php');
        self::assertTrue($service->installedLocales('english')[1]['has_conflict']);
        $manager->expects(self::never())->method('archiveCoreLanguage');
        foreach (['schinese', 'schinese_utf8'] as $folder) {
            try {
                $service->deleteInstalledLanguage($folder, 'english');
                self::fail('Shared locale aliases must not be deleted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('shares this locale', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function installedLanguageActionsRespectRegistryOwnershipAndActiveLanguages(): void
    {
        mkdir($this->temporaryRoot . '/live/language/schinese', 0750, true);
        file_put_contents($this->temporaryRoot . '/live/language/schinese/global.php', '<?php');
        $db = $this->createMock(XoopsMySQLDatabase::class);
        $db->expects(self::never())->method('exec');
        $registry = new Xmf\I18n\Xoops\Registry\LocaleRegistry($db);
        (new ReflectionProperty($registry, 'rows'))->setValue($registry, [
            Xmf\I18n\Xoops\Registry\LocaleRow::fromArray(['tag' => 'zh_CN', 'legacy_folder' => 'schinese', 'is_enabled' => true]),
        ]);
        $manager = $this->getMockBuilder(LanguageManager::class)->disableOriginalConstructor()->getMock();
        $manager->expects(self::never())->method('archiveCoreLanguage');
        $service = new SystemLanguageAdminService($db, $registry, new Xmf\I18n\Xoops\Catalog\OverrideRepository($db),
            $manager, $this->temporaryRoot . '/live', $this->temporaryRoot . '/var');
        foreach (['english', 'schinese'] as $folder) {
            try {
                $service->deleteInstalledLanguage($folder, 'english');
                self::fail('Protected/enabled languages must not be deleted.');
            } catch (InvalidArgumentException) {
                self::assertFileExists($this->temporaryRoot . '/live/language/schinese/global.php');
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $service->setEnabled('zh_CN', true, 'schinese_utf8');
    }

    #[Test]
    public function explicitDeletionArchivesCopiedAndModifiedCoreFilesButLeavesModulesAlone(): void
    {
        foreach (['language/german', 'modules/system/language/german', 'modules/marquee/language/german'] as $path) {
            mkdir($this->temporaryRoot . '/live/' . $path, 0750, true);
            file_put_contents($this->temporaryRoot . '/live/' . $path . '/custom.php', 'local edits');
        }
        $installer = $this->installer(XOOPS_ROOT_PATH . '/class/language/contracts');
        $backup = $installer->archiveCoreLanguage('german', 'de', $this->temporaryRoot . '/recovery');
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/language/german/custom.php');
        self::assertSame('local edits', file_get_contents($backup . '/language/german/custom.php'));
        self::assertFileExists($backup . '/modules/system/language/german/custom.php');
        self::assertFileExists($this->temporaryRoot . '/live/modules/marquee/language/german/custom.php');
        $this->expectException(InvalidArgumentException::class);
        $installer->archiveCoreLanguage('english', 'en_US', $this->temporaryRoot . '/recovery');
    }

    #[Test]
    public function validatorFailsClosedWhenContractIsEmpty(): void
    {
        $contractDirectory = $this->temporaryRoot . '/contracts/2.8.0';
        self::assertTrue(mkdir($contractDirectory, 0750, true));
        self::assertNotFalse(file_put_contents(
            $contractDirectory . '/required-constants.json',
            json_encode(['constants' => []], JSON_THROW_ON_ERROR)
        ));

        $validator = new LanguagePackValidator($this->temporaryRoot . '/contracts');
        $result = $validator->validate($this->temporaryRoot, '2.8.0');

        self::assertTrue($result->failed());
        self::assertStringContainsString('empty', strtolower($result->getMessage()));
    }

    #[Test]
    public function remoteUrlPolicyRequiresHttpsAllowedHostAndPublicDns(): void
    {
        $publicResolver = static fn (string $host): array => ['8.8.8.8'];
        $privateResolver = static fn (string $host): array => ['127.0.0.1'];

        $policy = new LanguagePackSecurityPolicy(['github.com'], $publicResolver);
        self::assertTrue($policy->isAllowedRemoteUrl('https://github.com/XoopsLanguages/test/archive.zip'));
        self::assertFalse($policy->isAllowedRemoteUrl('http://github.com/archive.zip'));
        self::assertFalse($policy->isAllowedRemoteUrl('https://user:pass@github.com/archive.zip'));
        self::assertFalse($policy->isAllowedRemoteUrl('https://github.com:444/archive.zip'));
        self::assertFalse($policy->isAllowedRemoteUrl('https://github.com.evil.example/archive.zip'));

        $privatePolicy = new LanguagePackSecurityPolicy(['github.com'], $privateResolver);
        self::assertFalse($privatePolicy->isAllowedRemoteUrl('https://github.com/archive.zip'));

        self::assertSame(
            'https://github.com/redirected.zip',
            $policy->resolveRedirectUrl('https://github.com/releases/archive.zip', '/redirected.zip')
        );
        self::assertNull($policy->resolveRedirectUrl(
            'https://github.com/releases/archive.zip',
            'https://evil.example/archive.zip'
        ));
    }

    #[Test]
    public function pathPolicyRejectsNormalizationAndUnapprovedDestinations(): void
    {
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);

        foreach (['../german', '..\\german', 'german/name', 'CON', '.', ''] as $component) {
            self::assertFalse($policy->isSafeComponent($component), $component);
        }
        self::assertTrue($policy->isSafeComponent('german'));
        self::assertTrue($policy->isSafeComponent('de-DE'));

        self::assertTrue($policy->isAllowedLivePath('language/german/global.php', 'german', 'de-DE'));
        self::assertTrue($policy->isAllowedLivePath('modules/news/language/german/main.php', 'german', 'de-DE'));
        self::assertTrue($policy->isAllowedLivePath('modules/system/locale/de-DE/admin.php', 'german', 'de-DE'));
        self::assertTrue($policy->isAllowedLivePath('class/xoopseditor/textarea/language/german.php', 'german', 'de-DE'));
        self::assertTrue($policy->isAllowedLivePath('locale/de-DE/global.php', 'german', 'de-DE'));
        self::assertTrue($policy->isAllowedLivePath('modules/system/locale/de-DE/admin/users.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('modules/system/locale/de-DE/../../include/update.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('include/common.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('modules/system/locale/fr/admin.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('class/xoopseditor/textarea/language/french.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('modules/system/include/update.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('language/other/global.php', 'german', 'de-DE'));
        self::assertFalse($policy->isAllowedLivePath('../language/german/global.php', 'german', 'de-DE'));
    }

    #[Test]
    public function archiveInspectorRejectsTraversalBeforeWritingFiles(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is unavailable.');
        }

        $zipPath = $this->temporaryRoot . '/traversal.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString('../escape.php', '<?php'));
        self::assertTrue($zip->addFromString('htdocs/language/german/global.php', "<?php\ndefine('_OK', 'ok');\n"));
        self::assertTrue($zip->close());

        $stage = $this->temporaryRoot . '/stage';
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        $result = (new LanguagePackArchiveInspector($policy))->extract($zipPath, $stage, 'german', 'de-DE');

        self::assertTrue($result->failed());
        self::assertFileDoesNotExist($this->temporaryRoot . '/escape.php');
    }

    #[Test]
    public function archiveInspectorExtractsOnlyApprovedLanguageFiles(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is unavailable.');
        }

        $zipPath = $this->temporaryRoot . '/valid.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString(
            'pack-main/htdocs/language/german/global.php',
            "<?php\ndefine('_OK', 'ok');\n"
        ));
        self::assertTrue($zip->addFromString(
            'pack-main/htdocs/modules/system/language/german/admin.php',
            "<?php\ndefine('_AM_OK', 'ok');\n"
        ));
        self::assertTrue($zip->close());

        $stage = $this->temporaryRoot . '/stage';
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        $result = (new LanguagePackArchiveInspector($policy))->extract($zipPath, $stage, 'german', 'de-DE');

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($stage . '/htdocs/language/german/global.php');
        self::assertFileExists($stage . '/htdocs/modules/system/language/german/admin.php');
    }

    #[Test]
    public function archiveInspectorLeavesOutFilesThatBelongToTheCore(): void
    {
        $zip = $this->archive('bundled.zip', [
            'htdocs/language/spanish/global.php' => "<?php define('_OK', 'Bien');",
            'htdocs/class/xoopseditor/sceditor/language/index.php' => '<?php // from the pack',
            'htdocs/class/xoopseditor/easymde/language/english.php' => '<?php // from the pack',
            'htdocs/class/xoopseditor/tinymce7/js/tinymce/langs/es_MX.js' => '// Mexico',
        ]);
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        $stage = $this->temporaryRoot . '/stage';
        $result = (new LanguagePackArchiveInspector($policy))->extract($zip, $stage, 'spanish', 'es');

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($stage . '/htdocs/language/spanish/global.php');
        self::assertFileExists($stage . '/htdocs/class/xoopseditor/tinymce7/js/tinymce/langs/es_MX.js');
        self::assertDirectoryDoesNotExist($stage . '/htdocs/class/xoopseditor/sceditor');
        self::assertDirectoryDoesNotExist($stage . '/htdocs/class/xoopseditor/easymde');

        $langs = 'class/xoopseditor/tinymce7/js/tinymce/langs/';
        self::assertTrue($policy->isAllowedLivePath($langs . 'zh_CN.js', 'schinese', 'zh_Hans'));
        self::assertFalse($policy->isAllowedLivePath($langs . 'zh_TW.js', 'schinese', 'zh_Hans'));
        self::assertFalse($policy->isAllowedLivePath($langs . 'pt_BR.js', 'portuguese', 'pt'));

        foreach (['class/xoopseditor/sceditor/index.php', 'class/xoopseditor/sceditor/language/french.php',
            'class/xoopseditor/index.php', 'language/english/global.php',
            'class/xoopseditor/tinymce7/js/tinymce/langs/fr_FR.js'] as $number => $path) {
            $bad = $this->archive("bad-$number.zip", ['htdocs/' . $path => '<?php']);
            $result = (new LanguagePackArchiveInspector($policy))->extract($bad, $this->temporaryRoot . "/bad-$number", 'spanish', 'es');
            self::assertTrue($result->failed(), $path);
        }
    }

    #[Test]
    public function aPackReplacesAnUneditedTranslationOfAnEarlierCore(): void
    {
        $path = 'class/xoopseditor/tinymce7/language/french.php';
        $core = "<?php define('_XOOPS_EDITOR_TINYMCE7_LANGUAGE', 'fr_FR');\n";
        mkdir($this->temporaryRoot . '/contracts/2.8.0', 0750, true);
        file_put_contents($this->temporaryRoot . '/contracts/2.8.0/required-constants.json', '{"constants":{"_OK":"global.php"}}');
        $pack = LanguagePackInfo::fromManifest('french', ['code' => 'fr'], [
            'download' => 'https://github.com/XoopsLanguages/french/releases/download/latest/french-core-2.8.0.zip',
        ], '2.8.0');
        $zip = $this->archive('french.zip', [
            'htdocs/language/french/global.php' => "<?php define('_OK', 'Oui');",
            'htdocs/' . $path => "<?php define('_XOOPS_EDITOR_TINYMCE7_LANGUAGE', 'fr');\n",
        ]);
        $target = $this->temporaryRoot . '/live/' . $path;
        mkdir(dirname($target), 0750, true);
        $known = (new ReflectionClass(LanguagePackInstaller::class))->getConstant('FORMER_CORE_FILES')[$path];
        self::assertNotContains(hash('sha256', $core), $known);

        // An edited file is still protected.
        file_put_contents($target, $core);
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        $install = fn () => (new ReflectionMethod($installer, 'applyArchive'))->invoke($installer, $pack, '2.8.0', $zip, null, false, hash_file('sha256', $zip));
        $result = $install();
        self::assertTrue($result->failed());
        self::assertStringContainsString('unmanaged existing file: ' . $path, $result->getMessage());

        // The released one is replaced, whatever its line ends.
        $released = (string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/language/tinymce7-french-2.8.0-alpha1.txt');
        file_put_contents($target, str_replace("\n", "\r\n", str_replace("\r\n", "\n", $released)));
        $result = $install();
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertStringContainsString("'fr')", (string) file_get_contents($target));
    }

    #[Test]
    public function installerRejectsUnsafeUninstallComponents(): void
    {
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        $installer = new LanguagePackInstaller(
            new LanguagePackValidator($this->temporaryRoot . '/contracts'),
            $policy,
            new LanguagePackArchiveInspector($policy)
        );

        self::assertFalse($installer->uninstall('../definitely-not-a-language', '../outside'));
    }

    #[Test]
    public function officialCoreLayoutIncludesBundledTranslationsAndLegacyUpgradeRoot(): void
    {
        $files = [
            'htdocs/language/czech/global.php' => "<?php define('_OK', 'Ano');",
            'htdocs/modules/debugbar/language/czech/main.php' => '<?php',
            'htdocs/modules/system/themes/default/language/czech/admin.php' => '<?php',
            'htdocs/modules/system/themes/transition/xotpl/info/czech.tpl' => 'Information',
            'htdocs/install/language/czech/mysql.lang.data.sql' => '-- translated installer data',
            'htdocs/class/xoopseditor/tinymce7/js/tinymce/langs/cs.js' => '// Czech editor strings',
            'htdocs/themes/xbootstrap5/modules/contact/language/czech/main.php' => '<?php',
            'htdocs/themes/xswatch5/language/czech/main.php' => '<?php',
            'upgrade/language/czech/upgrade.php' => '<?php',
        ];
        mkdir($this->temporaryRoot . '/contracts/2.8.0', 0750, true);
        file_put_contents($this->temporaryRoot . '/contracts/2.8.0/required-constants.json', '{"constants":{"_OK":"global.php"}}');
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        foreach (['install', 'upgrade'] as $folder) {
            mkdir($this->temporaryRoot . '/live/' . $folder, 0750, true);
            file_put_contents($this->temporaryRoot . '/live/' . $folder . '/index.php', '<?php');
        }
        $pack = LanguagePackInfo::fromManifest('czech', ['code' => 'cs'], [
            'download' => 'https://github.com/XoopsLanguages/czech/releases/download/latest/czech-core-2.7.1.zip',
        ], '2.7.1');
        $zip = $this->archive('official-layout.zip', $files);
        $result = (new ReflectionMethod($installer, 'applyArchive'))->invoke($installer, $pack, '2.8.0', $zip, null, true, hash_file('sha256', $zip));
        self::assertTrue($result->passed(), $result->getMessage());
        foreach ($files as $path => $content) {
            $relative = str_starts_with($path, 'htdocs/') ? substr($path, 7) : $path;
            self::assertSame($content, file_get_contents($this->temporaryRoot . '/live/' . $relative));
        }
        $unmanaged = $this->temporaryRoot . '/live/themes/xswatch5/language/czech/custom.php';
        file_put_contents($unmanaged, 'keep this independent translation');
        $backup = $installer->archiveCoreLanguage('czech', 'cs', $this->temporaryRoot . '/recovery');
        foreach ($files as $path => $content) {
            $relative = str_starts_with($path, 'htdocs/') ? substr($path, 7) : $path;
            self::assertFileDoesNotExist($this->temporaryRoot . '/live/' . $relative);
            self::assertSame($content, file_get_contents($backup . '/' . $relative));
        }
        self::assertFileExists($unmanaged);
        foreach (['htdocs/modules/news/language/czech/main.php', 'htdocs/include/common.php',
            'htdocs/install/language/czech/arbitrary.sql', 'htdocs/class/xoopseditor/tinymce7/js/tinymce/langs/fr.js',
            'upgrade/language/french/upgrade.php'] as $badPath) {
            $badZip = $this->archive('bad-layout.zip', [$badPath => '<?php']);
            $result = (new ReflectionMethod($installer, 'applyArchive'))->invoke($installer, $pack, '2.8.0', $badZip, null, true, hash_file('sha256', $badZip));
            self::assertTrue($result->failed(), $badPath);
        }
    }

    #[Test]
    public function aPackDoesNotBringBackTheRemovedInstallerFolders(): void
    {
        $zip = $this->archive('removed-installer.zip', [
            'htdocs/language/czech/global.php' => "<?php define('_OK', 'Ano');",
            'htdocs/install/language/czech/install.php' => '<?php',
            'upgrade/language/czech/upgrade.php' => '<?php',
        ]);
        mkdir($this->temporaryRoot . '/contracts/2.8.0', 0750, true);
        file_put_contents($this->temporaryRoot . '/contracts/2.8.0/required-constants.json', '{"constants":{"_OK":"global.php"}}');
        $live = $this->temporaryRoot . '/live';
        // Only a leftover of an earlier pack, not the installer itself.
        mkdir($live . '/upgrade/language/french', 0750, true);
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        $pack = LanguagePackInfo::fromManifest('czech', ['code' => 'cs'], [
            'download' => 'https://github.com/XoopsLanguages/czech/releases/download/latest/czech-core-2.8.0.zip',
        ], '2.8.0');
        $result = (new ReflectionMethod($installer, 'applyArchive'))->invoke($installer, $pack, '2.8.0', $zip, null, true, hash_file('sha256', $zip));

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($live . '/language/czech/global.php');
        self::assertDirectoryDoesNotExist($live . '/install');
        self::assertDirectoryDoesNotExist($live . '/upgrade/language/czech');
        self::assertTrue($installer->uninstall('czech', 'cs'), 'The receipt lists only the files that were written.');
    }

    /** @return array<string, array{bool}> */
    public static function removedInstallerProvider(): array
    {
        return ['only index.php is gone, then the pack is updated' => [false], 'the whole folder is gone' => [true]];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('removedInstallerProvider')]
    public function aPackCanBeUninstalledAfterTheInstallerWasRemoved(bool $wholeFolder): void
    {
        $zip = $this->archive('with-installer.zip', [
            'htdocs/language/czech/global.php' => "<?php define('_OK', 'Ano');",
            'htdocs/install/language/czech/install.php' => '<?php',
        ]);
        mkdir($this->temporaryRoot . '/contracts/2.8.0', 0750, true);
        file_put_contents($this->temporaryRoot . '/contracts/2.8.0/required-constants.json', '{"constants":{"_OK":"global.php"}}');
        $install = $this->temporaryRoot . '/live/install';
        mkdir($install, 0750, true);
        file_put_contents($install . '/index.php', '<?php');
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        $pack = LanguagePackInfo::fromManifest('czech', ['code' => 'cs'], [
            'download' => 'https://github.com/XoopsLanguages/czech/releases/download/latest/czech-core-2.8.0.zip',
        ], '2.8.0');
        $apply = new ReflectionMethod($installer, 'applyArchive');
        self::assertTrue($apply->invoke($installer, $pack, '2.8.0', $zip, null, true, hash_file('sha256', $zip))->passed());
        self::assertFileExists($install . '/language/czech/install.php');

        unlink($install . '/index.php');
        if ($wholeFolder) {
            unlink($install . '/language/czech/install.php');
            rmdir($install . '/language/czech');
            rmdir($install . '/language');
            rmdir($install);
        } else {
            self::assertTrue($apply->invoke($installer, $pack, '2.8.0', $zip, null, true, hash_file('sha256', $zip))->passed());
        }

        self::assertTrue($installer->uninstall('czech', 'cs'));
        self::assertFileDoesNotExist($install . '/language/czech/install.php');
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/language/czech/global.php');
    }

    #[Test]
    public function hyphenatedManifestLocaleInstallsCanonicallyWithoutChangingSignedIdentity(): void
    {
        $zip = $this->archive('chinese.zip', ['htdocs/language/schinese/global.php' => "<?php define('_OK', '好');"]);
        mkdir($this->temporaryRoot . '/contracts/2.8.0', 0750, true);
        file_put_contents($this->temporaryRoot . '/contracts/2.8.0/required-constants.json', '{"constants":{"_OK":"global.php"}}');
        $digest = hash_file('sha256', $zip);
        $payload = implode("\n", ['xoops-language-pack-v1', 'schinese', 'zh-CN', '2.8.0', $digest]);
        $pack = LanguagePackInfo::fromManifest('schinese', ['code' => 'zh-CN'], ['sha256' => $digest,
            'signature' => base64_encode(sodium_crypto_sign_detached($payload, sodium_crypto_sign_secretkey($this->signingKey))),
        ], '2.8.0');
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        $result = $installer->installFromArchive($pack, '2.8.0', $zip);
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertSame($payload, $pack->signaturePayload());
        self::assertSame('zh_CN', $installer->installedPackage($pack)['locale']);
    }

    #[Test]
    public function installerVerifiesChecksumAndActivatesApprovedFilesAtomically(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is unavailable.');
        }

        $contractDirectory = $this->temporaryRoot . '/contracts/2.8.0';
        self::assertTrue(mkdir($contractDirectory, 0750, true));
        self::assertNotFalse(file_put_contents(
            $contractDirectory . '/required-constants.json',
            json_encode(['constants' => ['_OK' => 'ok']], JSON_THROW_ON_ERROR)
        ));

        $zipPath = $this->temporaryRoot . '/installable.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString(
            'htdocs/language/german/global.php',
            "<?php\ndefine('_OK', 'ok');\n"
        ));
        self::assertTrue($zip->close());

        $pack = $this->packInfo(hash_file('sha256', $zipPath));
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        $installer = new LanguagePackInstaller(
            new LanguagePackValidator($this->temporaryRoot . '/contracts'),
            $policy,
            new LanguagePackArchiveInspector($policy),
            null,
            $this->temporaryRoot . '/live',
            $this->temporaryRoot . '/var',
            base64_encode(sodium_crypto_sign_publickey($this->signingKey))
        );

        $result = $installer->installFromArchive($pack, '2.8.0', $zipPath);

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($this->temporaryRoot . '/live/language/german/global.php');
        self::assertFileExists($this->temporaryRoot . '/var/language_manager/files/german.json');
        self::assertTrue($installer->uninstall('german', 'de_DE'));
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/language/german/global.php');
    }

    #[Test]
    public function signedModernPackSatisfiesTheShippedContractAndActivatesRequiredLayouts(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is unavailable.');
        }

        $contract = json_decode(
            (string) file_get_contents(XOOPS_ROOT_PATH . '/class/language/contracts/2.8.0/required-constants.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertGreaterThan(2_000, count($contract['constants']));
        $catalog = array_fill_keys(array_keys($contract['constants']), 'translated');
        $catalog['_CHARSET'] = 'UTF-8';
        $catalog['_TEXT_DIRECTION'] = 'ltr';
        $zipPath = $this->archive('complete-modern.zip', [
            'htdocs/locale/de_DE/global.php' => "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($catalog, true) . ";\n",
            'htdocs/modules/system/locale/de_DE/admin.php' => "<?php return ['_AM_SYSTEM_LANGUAGES' => 'Sprachen'];",
            'htdocs/class/xoopseditor/textarea/language/german.php' => "<?php define('_XOOPS_EDITOR_TEXTAREA', 'Einfacher Text');",
        ]);
        $installer = $this->installerWithShippedContract();

        $result = $installer->installFromArchive($this->packInfo(hash_file('sha256', $zipPath)), '2.8.0', $zipPath);

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($this->temporaryRoot . '/live/locale/de_DE/global.php');
        self::assertFileExists($this->temporaryRoot . '/live/modules/system/locale/de_DE/admin.php');
        self::assertFileExists($this->temporaryRoot . '/live/class/xoopseditor/textarea/language/german.php');

        $rows = [];
        $readRows = [];
        $reflection = new ReflectionClass(mysqli_result::class);
        $existsResult = $reflection->newInstanceWithoutConstructor();
        $rowsResult = $reflection->newInstanceWithoutConstructor();
        $database = $this->createMock(XoopsMySQLDatabase::class);
        $database->method('prefix')->willReturnCallback(static fn (string $table): string => 'test_' . $table);
        $database->method('quote')->willReturnCallback(
            static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'"
        );
        $database->method('query')->willReturnCallback(
            static function (string $sql) use ($existsResult, $rowsResult, &$readRows, &$rows): mysqli_result|false {
                if (str_contains($sql, 'information_schema.TABLES')) {
                    return $existsResult;
                }
                if (str_contains($sql, 'FROM `test_i18n_locales`')) {
                    $readRows = $rows;
                    return $rowsResult;
                }
                return false;
            }
        );
        $database->method('isResultSet')->willReturnCallback(static fn ($result): bool => $result instanceof mysqli_result);
        $database->method('fetchRow')->willReturnCallback(
            static fn ($result): array|false => $result === $existsResult ? [1] : false
        );
        $database->method('fetchArray')->willReturnCallback(
            static function ($result) use ($rowsResult, &$readRows): array|false {
                return $result === $rowsResult ? (array_shift($readRows) ?? false) : false;
            }
        );
        $database->method('exec')->willReturnCallback(static function (string $sql) use (&$rows): bool {
            if (str_starts_with($sql, 'INSERT INTO `test_i18n_locales`')) {
                self::assertStringContainsString("'de_DE', 'german', 'Deutsch', 'German'", $sql);
                $rows = [[
                    'locale_id' => 1, 'tag' => 'de_DE', 'legacy_folder' => 'german',
                    'native_name' => 'Deutsch', 'english_name' => 'German', 'direction' => 'ltr',
                    'charset' => 'UTF-8', 'fallback_tag' => 'en_US', 'is_enabled' => 1,
                    'is_default' => 1, 'weight' => 10, 'flag_image' => '',
                    'pack_version' => '2.8.0', 'coverage' => 100,
                ]];
            }
            return true;
        });
        $registry = new \Xmf\I18n\Xoops\Registry\LocaleRegistry(
            $database,
            $this->temporaryRoot . '/registry-cache',
        );
        $manager = $this->getMockBuilder(LanguageManager::class)->disableOriginalConstructor()->getMock();
        $service = new SystemLanguageAdminService(
            $database,
            $registry,
            new \Xmf\I18n\Xoops\Catalog\OverrideRepository($database, $this->temporaryRoot . '/override-cache'),
            $manager,
            $this->temporaryRoot . '/live',
            $this->temporaryRoot . '/var',
        );

        self::assertSame(1, $service->syncInstalled('german'));
        $candidate = (new \Xmf\I18n\Xoops\Negotiation\EnabledLocales(null, $registry))->fromFolder('german');
        self::assertNotNull($candidate);
        self::assertSame('de_DE', $candidate->tag);
    }

    #[Test]
    public function activationListsAllUnmanagedConflictsWithoutChangingFiles(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', '{"constants":{"_ONE":"global.php"}}');
        $paths = ['locale/de_DE/global.php', 'modules/system/locale/de_DE/admin.php'];
        $files = ['htdocs/locale/de_DE/user.php' => "<?php return ['_NEW' => 'new'];"];
        foreach ($paths as $path) {
            mkdir($this->temporaryRoot . '/live/' . dirname($path), 0750, true);
            file_put_contents($this->temporaryRoot . '/live/' . $path, "<?php return ['_ONE' => 'local'];");
            $files['htdocs/' . $path] = "<?php return ['_ONE' => 'downloaded'];";
        }
        $zip = $this->archive('conflicts.zip', $files);
        $result = $this->installer(dirname($contract))->installFromArchive(
            $this->packInfo(hash_file('sha256', $zip)), '2.8.0', $zip,
        );

        self::assertTrue($result->failed());
        self::assertStringContainsString('unmanaged existing file', $result->getMessage());
        foreach ($paths as $path) {
            self::assertStringContainsString("\n- unmanaged existing file: " . $path, $result->getMessage());
            self::assertSame("<?php return ['_ONE' => 'local'];", file_get_contents($this->temporaryRoot . '/live/' . $path));
        }
        self::assertStringNotContainsString($this->temporaryRoot, $result->getMessage());
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/locale/de_DE/user.php');
        self::assertFileDoesNotExist($this->temporaryRoot . '/var/language_manager/files/german.json');
    }

    /** @return array{LanguagePackInstaller, LanguagePackInfo, string, string} */
    private function germanWithAdminTheme(): array
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', '{"constants":{"_ONE":"global.php"}}');
        $theme = 'modules/system/themes/transition/language/german/admin.php';
        $zip = $this->archive('admin-theme.zip', [
            'htdocs/language/german/global.php' => "<?php define('_ONE', 'neu');",
            'htdocs/' . $theme => "<?php define('_TWO', 'neu');",
        ]);
        mkdir($this->temporaryRoot . '/live/' . dirname($theme), 0750, true);
        file_put_contents($this->temporaryRoot . '/live/' . $theme, "<?php define('_TWO', 'alt');");

        return [$this->installer(dirname($contract)), $this->packInfo(hash_file('sha256', $zip)), $zip, $theme];
    }

    #[Test]
    public function leftoversOfARemovedLanguageAreReplacedAndBackedUp(): void
    {
        [$installer, $pack, $zip, $theme] = $this->germanWithAdminTheme();

        $result = $installer->installFromArchive($pack, '2.8.0', $zip);

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertStringContainsString('neu', (string) file_get_contents($this->temporaryRoot . '/live/' . $theme));
        self::assertStringContainsString($theme, implode("\n", $result->getWarnings()));
        $backups = glob($this->temporaryRoot . '/var/language_manager/transactions/*/backup/' . $theme) ?: [];
        self::assertCount(1, $backups);
        self::assertStringContainsString('alt', (string) file_get_contents($backups[0]));
    }

    #[Test]
    public function filesOfALanguageThatIsStillThereAreNotReplaced(): void
    {
        [$installer, $pack, $zip, $theme] = $this->germanWithAdminTheme();
        mkdir($this->temporaryRoot . '/live/language/german', 0750, true);
        file_put_contents($this->temporaryRoot . '/live/language/german/global.php', "<?php define('_ONE', 'neu');");

        $result = $installer->installFromArchive($pack, '2.8.0', $zip);

        self::assertTrue($result->failed());
        self::assertStringContainsString('unmanaged existing file: ' . $theme, $result->getMessage());
        self::assertStringContainsString('alt', (string) file_get_contents($this->temporaryRoot . '/live/' . $theme));
    }

    #[Test]
    public function deletingALanguageTakesItsAdminThemeTextsAlong(): void
    {
        [$installer, , , $theme] = $this->germanWithAdminTheme();
        $live = $this->temporaryRoot . '/live/';
        mkdir($live . 'language/german', 0750, true);
        file_put_contents($live . 'language/german/global.php', '<?php');
        mkdir($live . 'modules/system/themes/transition/language/english', 0750, true);
        file_put_contents($live . 'modules/system/themes/transition/language/english/admin.php', '<?php');

        $backup = $installer->archiveCoreLanguage('german', 'de_DE', $this->temporaryRoot . '/recovery');

        self::assertFileDoesNotExist($live . $theme);
        self::assertFileExists($backup . '/' . $theme);
        self::assertFileExists($live . 'modules/system/themes/transition/language/english/admin.php');
    }

    #[Test]
    public function signedUpdateRefusesLocallyEditedManagedFileBeforeReplacingAnything(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is unavailable.');
        }

        $contractDirectory = $this->temporaryRoot . '/contracts/2.8.0';
        self::assertTrue(mkdir($contractDirectory, 0750, true));
        self::assertNotFalse(file_put_contents(
            $contractDirectory . '/required-constants.json',
            json_encode(['constants' => ['_ONE' => 'global.php', '_TWO' => 'admin.php']], JSON_THROW_ON_ERROR)
        ));
        $first = $this->archive('first.zip', [
            'htdocs/locale/de_DE/global.php' => "<?php return ['_ONE' => 'one'];",
            'htdocs/modules/system/locale/de_DE/admin.php' => "<?php return ['_TWO' => 'two'];",
        ]);
        $second = $this->archive('second.zip', [
            'htdocs/locale/de_DE/global.php' => "<?php return ['_ONE' => 'eins'];",
            'htdocs/modules/system/locale/de_DE/admin.php' => "<?php return ['_TWO' => 'zwei'];",
        ]);
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        self::assertTrue($installer->installFromArchive(
            $this->packInfo(hash_file('sha256', $first)),
            '2.8.0',
            $first,
        )->passed());
        $edited = $this->temporaryRoot . '/live/locale/de_DE/global.php';
        $untouched = $this->temporaryRoot . '/live/modules/system/locale/de_DE/admin.php';
        self::assertNotFalse(file_put_contents($edited, "<?php return ['_ONE' => 'local edit'];"));

        $result = $installer->installFromArchive(
            $this->packInfo(hash_file('sha256', $second)),
            '2.8.0',
            $second,
        );

        self::assertTrue($result->failed());
        self::assertStringContainsString('locally modified', strtolower($result->getMessage()));
        self::assertStringContainsString('locale/de_DE/global.php', $result->getMessage());
        self::assertStringContainsString('local edit', (string) file_get_contents($edited));
        self::assertStringContainsString("'_TWO' => 'two'", (string) file_get_contents($untouched));
    }

    #[Test]
    public function aPackWithArraysRemovesTheDefineFilesOfTheEarlierPack(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', json_encode(['constants' => ['_ONE' => 'global.php']], JSON_THROW_ON_ERROR));
        $first = $this->archive('first.zip', [
            'htdocs/language/german/global.php' => "<?php define('_ONE', 'eins');",
            'htdocs/language/german/user.php' => "<?php define('_US_ONE', 'eins');",
            'htdocs/language/german/xoopsmailerlocal.php' => '<?php // class',
            'htdocs/language/german/misc.php' => "<?php define('_MISC', 'eins');",
            'htdocs/language/german/both.php' => "<?php define('_BOTH', 'eins');",
            'htdocs/locale/de/both.php' => "<?php return ['_BOTH' => 'eins'];",
            'htdocs/modules/system/language/german/admin/users.php' => "<?php define('_AM_ONE', 'eins');",
        ]);
        $second = $this->archive('second.zip', [
            'htdocs/locale/de/global.php' => "<?php return ['_ONE' => 'eins'];",
            'htdocs/locale/de/user.php' => "<?php return ['_US_ONE' => 'eins'];",
            'htdocs/locale/de/texts.php' => "<?php return ['misc' => ['_MISC' => 'eins']];",
            'htdocs/modules/system/locale/de/admin/users.php' => "<?php return ['_AM_ONE' => 'eins'];",
        ]);
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        $live = $this->temporaryRoot . '/live/';
        $result = $installer->installFromArchive($this->packInfo(hash_file('sha256', $first), 'de'), '2.8.0', $first);
        self::assertTrue($result->passed(), $result->getMessage());
        file_put_contents($live . 'language/german/user.php', "<?php define('_US_ONE', 'edited');");

        $result = $installer->installFromArchive($this->packInfo(hash_file('sha256', $second), 'de'), '2.8.0', $second);

        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileDoesNotExist($live . 'language/german/global.php');
        self::assertFileDoesNotExist($live . 'modules/system/language/german/admin/users.php');
        self::assertStringEqualsFile($live . 'language/german/user.php', "<?php define('_US_ONE', 'edited');", 'an edited file is kept');
        self::assertFileExists($live . 'language/german/xoopsmailerlocal.php', 'the new pack has no array for it');
        self::assertFileExists($live . 'language/german/misc.php', 'the core does not read the one file');
        self::assertStringContainsString('language/german/user.php', implode("\n", $result->getWarnings()));
        $receipt = json_decode((string) file_get_contents($this->temporaryRoot . '/var/language_manager/files/german.json'), true);
        self::assertSame([
            'language/german/both.php', 'language/german/misc.php', 'language/german/xoopsmailerlocal.php', 'locale/de/both.php', 'locale/de/global.php', 'locale/de/texts.php', 'locale/de/user.php', 'modules/system/locale/de/admin/users.php',
        ], self::sorted(array_keys($receipt['files'])));
        $found = (new InstalledLanguagePackDiscovery($live, $this->temporaryRoot . '/no-receipts'))->all();
        self::assertSame([['german', 'de']], array_map(static fn (array $row): array => [$row['folder'], $row['tag']], $found), 'found by its arrays');
    }

    /** @param list<string> $values @return list<string> */
    private static function sorted(array $values): array
    {
        sort($values, SORT_STRING);

        return $values;
    }

    #[Test]
    public function installedPackDiscoveryPrefersSignedRegionalIdentityAndReadsBundledModernManifests(): void
    {
        mkdir($this->temporaryRoot . '/live/locale/de', 0750, true);
        file_put_contents($this->temporaryRoot . '/live/locale/de/global.php', "<?php return ['_OK' => 'Ja'];");
        file_put_contents($this->temporaryRoot . '/live/locale/de/manifest.json', json_encode([
            'locale' => 'de', 'legacy_folder' => 'german', 'direction' => 'ltr', 'fallback_locale' => 'en_US',
        ], JSON_THROW_ON_ERROR));
        mkdir($this->temporaryRoot . '/live/locale/en_GB', 0750, true);
        file_put_contents($this->temporaryRoot . '/live/locale/en_GB/global.php', "<?php return ['_OK' => 'Okay'];");
        file_put_contents($this->temporaryRoot . '/live/locale/en_GB/manifest.json', json_encode([
            'locale' => 'en_GB', 'legacy_folder' => 'untrusted-folder', 'direction' => 'ltr', 'fallback_locale' => 'en_US',
        ], JSON_THROW_ON_ERROR));
        mkdir($this->temporaryRoot . '/live/locale/de_DE', 0750, true);
        file_put_contents($this->temporaryRoot . '/live/locale/de_DE/global.php', "<?php return ['_OK' => 'Deutsch'];");
        mkdir($this->temporaryRoot . '/var/language_manager/files', 0750, true);
        file_put_contents($this->temporaryRoot . '/var/language_manager/files/german.json', json_encode([
            'language' => 'german',
            'locale' => 'de_DE',
            'nativeName' => 'Deutsch (Deutschland)',
            'englishName' => 'German (Germany)',
            'direction' => 'ltr',
            'coreVersion' => '2.8.0',
            'archiveSha256' => str_repeat('a', 64),
            'coverage' => 100,
            'files' => ['locale/de_DE/global.php' => hash_file('sha256', $this->temporaryRoot . '/live/locale/de_DE/global.php')],
        ], JSON_THROW_ON_ERROR));

        $packs = (new InstalledLanguagePackDiscovery(
            $this->temporaryRoot . '/live',
            $this->temporaryRoot . '/var',
        ))->all();

        self::assertCount(1, $packs);
        self::assertSame('german', $packs[0]['folder']);
        self::assertSame('de_DE', $packs[0]['tag']);
        self::assertSame('Deutsch (Deutschland)', $packs[0]['native_name']);
        self::assertSame('2.8.0', $packs[0]['pack_version']);
    }

    #[Test]
    public function installerRejectsChecksumMismatchBeforeActivation(): void
    {
        if (!class_exists(ZipArchive::class)) {
            self::markTestSkipped('ZipArchive is unavailable.');
        }

        $zipPath = $this->temporaryRoot . '/mismatch.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString('htdocs/language/german/global.php', "<?php\n"));
        self::assertTrue($zip->close());

        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        $installer = new LanguagePackInstaller(
            new LanguagePackValidator($this->temporaryRoot . '/contracts'),
            $policy,
            new LanguagePackArchiveInspector($policy),
            null,
            $this->temporaryRoot . '/live',
            $this->temporaryRoot . '/var',
            base64_encode(sodium_crypto_sign_publickey($this->signingKey))
        );

        $result = $installer->installFromArchive($this->packInfo(str_repeat('0', 64)), '2.8.0', $zipPath);

        self::assertTrue($result->failed());
        self::assertStringContainsString('checksum', strtolower($result->getMessage()));
        self::assertDirectoryDoesNotExist($this->temporaryRoot . '/live');
    }

    #[Test]
    public function installerRejectsSignedCanonicalLocaleTagThatExceedsRegistryStorage(): void
    {
        $locale = 'de_abcdefgh_abcdefgh_abcdefgh_abcdefgh';
        self::assertGreaterThan(35, strlen($locale));
        self::assertSame($locale, \Xmf\I18n\Locale\LocaleTag::normalize($locale));
        $installer = $this->installer($this->temporaryRoot . '/contracts');

        $result = $installer->installFromArchive(
            $this->packInfo(str_repeat('a', 64), $locale),
            '2.8.0',
            $this->temporaryRoot . '/absent.zip',
        );

        self::assertTrue($result->failed());
        self::assertStringContainsString('35 characters', $result->getMessage());
        self::assertDirectoryDoesNotExist($this->temporaryRoot . '/live');
    }

    #[Test]
    public function modulePackInstallsOnlyItsOwnCatalogAndRechecksVersion(): void
    {
        $english = $this->temporaryRoot . '/live/modules/marquee/language/english';
        mkdir($english, 0750, true);
        file_put_contents($english . '/main.php', "<?php\ndefine('_MD_MARQUEE_TEXT', 'Text');\n");
        $zip = $this->archive('marquee.zip', ['htdocs/modules/marquee/language/arabic/main.php' => "<?php\ndefine('_MD_MARQUEE_TEXT', 'نص');\n"]);
        $entry = ['sha256' => hash_file('sha256', $zip), 'revision' => 1,
            'download' => 'https://github.com/XoopsLanguages/arabic/releases/download/latest/marquee.zip'];
        $unsigned = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached($unsigned->signaturePayload(), sodium_crypto_sign_secretkey($this->signingKey)));
        $pack = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        $installer = $this->installerWithShippedContract();
        $tampered = $installer->installFromArchive(LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'news'), '2.48', $zip);
        self::assertTrue($tampered->failed());
        self::assertStringContainsString('signature', $tampered->getMessage());
        $stale = $installer->installFromArchive($pack, '2.48', $zip, static fn (): bool => false);
        self::assertTrue($stale->failed());
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/modules/marquee/language/arabic/main.php');
        $result = $installer->installFromArchive($pack, '2.48', $zip, static fn (): bool => true);
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($this->temporaryRoot . '/var/language_manager/files/modules/marquee/arabic.json');
        self::assertFileDoesNotExist($this->temporaryRoot . '/var/language_manager/files/arabic.json');

        $otherZip = $this->archive('other.zip', ['htdocs/modules/news/language/arabic/main.php' => "<?php\ndefine('_MD_MARQUEE_TEXT', 'نص');\n"]);
        $entry['sha256'] = hash_file('sha256', $otherZip);
        $unsigned = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached($unsigned->signaturePayload(), sodium_crypto_sign_secretkey($this->signingKey)));
        $bad = $installer->installFromArchive(LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee'), '2.48', $otherZip);
        self::assertTrue($bad->failed());
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/modules/news/language/arabic/main.php');
        $misplacedZip = $this->archive('misplaced.zip', ['htdocs/modules/marquee/language/arabic/modinfo.php' => "<?php\ndefine('_MD_MARQUEE_TEXT', 'نص');\n"]);
        $entry['sha256'] = hash_file('sha256', $misplacedZip);
        $unsigned = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached($unsigned->signaturePayload(), sodium_crypto_sign_secretkey($this->signingKey)));
        $misplaced = $installer->installFromArchive(LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee'), '2.48', $misplacedZip);
        self::assertTrue($misplaced->failed(), 'Putting main.php keys in modinfo.php must not satisfy the reference.');
    }

    #[Test]
    public function corePackageCannotOwnThirdPartyModuleOrThemeFiles(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', json_encode(['constants' => ['_OK' => 'global.php']]));
        foreach (['modules/marquee', 'themes/customtheme'] as $component) {
            $zip = $this->archive('foreign.zip', ['htdocs/' . $component . '/language/german/main.php' => "<?php define('_OK', 'Ja');"]);
            $result = $this->installer(dirname($contract))->installFromArchive($this->packInfo(hash_file('sha256', $zip)), '2.8.0', $zip);
            self::assertTrue($result->failed());
            self::assertFileDoesNotExist($this->temporaryRoot . '/live/' . $component . '/language/german/main.php');
        }
    }

    #[Test]
    public function modulePackSupportsModernPerDomainCatalogs(): void
    {
        $english = $this->temporaryRoot . '/live/modules/marquee/locale/en';
        mkdir($english, 0750, true);
        file_put_contents($english . '/main.php', "<?php return ['text' => 'Text'];");
        $zip = $this->archive('modern.zip', ['htdocs/modules/marquee/locale/ar/main.php' => "<?php return ['text' => 'نص'];"]);
        $entry = ['sha256' => hash_file('sha256', $zip)];
        $unsigned = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached($unsigned->signaturePayload(), sodium_crypto_sign_secretkey($this->signingKey)));
        $pack = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], $entry, '2.48', 'module', 'marquee');
        $result = $this->installerWithShippedContract()->installFromArchive($pack, '2.48', $zip);
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertFileExists($this->temporaryRoot . '/live/modules/marquee/locale/ar/main.php');
    }

    #[Test]
    public function thePackCanChangeBetweenSmallFilesAndOneFile(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', json_encode(['constants' => ['_ONE' => 'x', '_TWO' => 'x']], JSON_THROW_ON_ERROR));
        $folder = 'modules/profile/locale/de/';
        $small  = ['htdocs/' . $folder . 'main.php' => "<?php return ['_ONE' => 'eins'];", 'htdocs/' . $folder . 'admin.php' => "<?php return ['_TWO' => 'zwei'];",
            'htdocs/' . $folder . 'extra.php' => "<?php return ['_EXTRA' => 'x'];"];
        $one    = ['htdocs/' . $folder . 'texts.php' => "<?php return ['main' => ['_ONE' => 'eins'], 'admin' => ['_TWO' => 'zwei']];"];
        // It has no file for the group "admin", so the one file stays.
        $part   = ['htdocs/' . $folder . 'main.php' => "<?php return ['_ONE' => 'eins', '_TWO' => 'zwei'];"];
        $legacy = ['htdocs/modules/profile/language/german/main.php' => "<?php define('_ONE', 'eins'); define('_TWO', 'zwei');"];
        $installer = $this->installer($this->temporaryRoot . '/contracts');
        $live = $this->temporaryRoot . '/live/' . $folder;
        foreach ([
            [$legacy, []],
            [$small, ['admin.php', 'extra.php', 'main.php']],
            [$one, ['extra.php', 'texts.php']],
            [$small, ['admin.php', 'extra.php', 'main.php']],
            [$one, ['extra.php', 'texts.php']],
            [$part, ['extra.php', 'main.php', 'texts.php']],
            [$legacy, ['extra.php']],
        ] as $number => [$files, $expected]) {
            $zip = $this->archive("pack$number.zip", $files);
            $result = $installer->installFromArchive($this->packInfo(hash_file('sha256', $zip), 'de'), '2.8.0', $zip);
            self::assertTrue($result->passed(), $number . ': ' . $result->getMessage());
            self::assertSame($expected, self::sorted(array_map('basename', glob($live . '*.php') ?: [])), "pack $number");
        }
        self::assertFileExists($this->temporaryRoot . '/live/modules/profile/language/german/main.php');
    }

    #[Test]
    public function oneFileFitsAModuleWithSmallFiles(): void
    {
        $english = $this->temporaryRoot . '/live/modules/marquee/language/english';
        mkdir($english . '/admin', 0750, true);
        file_put_contents($english . '/main.php', "<?php define('_MD_MARQUEE_TEXT', 'Text');");
        file_put_contents($english . '/admin/edit.php', "<?php define('_AM_MARQUEE_EDIT', 'Edit');");
        file_put_contents($english . '/modinfo.php', "<?php define('_MI_MARQUEE_NAME', 'Marquee');");
        $payload = $this->temporaryRoot . '/pack/htdocs/modules/marquee/locale/ar';
        mkdir($payload, 0750, true);
        file_put_contents($payload . '/modinfo.php', "<?php return ['_MI_MARQUEE_NAME' => 'x'];");
        $pack = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], [], '2.48', 'module', 'marquee');
        foreach (["'main' => ['_MD_MARQUEE_TEXT' => 'x', '_AM_MARQUEE_EDIT' => 'x']" => 1, "'main' => ['_MD_MARQUEE_TEXT' => 'x'], 'admin/edit' => ['_AM_MARQUEE_EDIT' => 'x']" => 0] as $groups => $missing) {
            file_put_contents($payload . '/texts.php', '<?php return [' . $groups . '];');
            $result = (new LanguagePackValidator())->validateModule($this->temporaryRoot . '/pack', $this->temporaryRoot . '/live', $pack);
            self::assertSame([0 === $missing, $missing], [$result->passed(), $result->getMissingCount()], $groups);
        }
        unlink($payload . '/modinfo.php');
        file_put_contents($payload . '/texts.php', "<?php return ['main' => ['_MD_MARQUEE_TEXT' => 'x'], 'admin/edit' => ['_AM_MARQUEE_EDIT' => 'x'], 'modinfo' => ['_MI_MARQUEE_NAME' => 'x']];");
        $result = (new LanguagePackValidator())->validateModule($this->temporaryRoot . '/pack', $this->temporaryRoot . '/live', $pack);
        self::assertSame(1, $result->getMissingCount(), 'modinfo.php stays separate');
    }

    #[Test]
    public function anArrayPackFitsAModuleWithDefineFiles(): void
    {
        $english = $this->temporaryRoot . '/live/modules/marquee/language/english';
        mkdir($english . '/admin', 0750, true);
        file_put_contents($english . '/main.php', "<?php define('_MD_MARQUEE_TEXT', 'Text');");
        file_put_contents($english . '/admin/edit.php', "<?php define('_AM_MARQUEE_EDIT', 'Edit');");
        $payload = $this->temporaryRoot . '/pack/htdocs/modules/marquee/locale/ar';
        mkdir($payload . '/admin', 0750, true);
        file_put_contents($payload . '/main.php', "<?php return ['_MD_MARQUEE_TEXT' => 'نص'];");
        $pack = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'], [], '2.48', 'module', 'marquee');
        $validator = new LanguagePackValidator();

        $incomplete = $validator->validateModule($this->temporaryRoot . '/pack', $this->temporaryRoot . '/live', $pack);
        self::assertTrue($incomplete->failed());
        self::assertSame(1, $incomplete->getMissingCount());

        file_put_contents($payload . '/admin/edit.php', "<?php return ['_AM_MARQUEE_EDIT' => 'تحرير'];");
        $complete = $validator->validateModule($this->temporaryRoot . '/pack', $this->temporaryRoot . '/live', $pack);
        self::assertTrue($complete->passed(), $complete->getMessage());
    }

    private function packInfo(string $sha256, string $locale = 'de_DE'): LanguagePackInfo
    {
        return new LanguagePackInfo(
            language: 'german',
            code: $locale,
            name: 'German',
            nativeName: 'Deutsch',
            rtl: false,
            lifecycle: 'active',
            coverage: 100.0,
            provided: 1,
            required: 1,
            updated: '2026-07-31',
            downloadUrl: 'https://github.com/XoopsLanguages/test/archive.zip',
            manifestUrl: 'https://github.com/XoopsLanguages/test/manifest.json',
            coreVersion: '2.8.0',
            sha256: $sha256,
            signature: base64_encode(sodium_crypto_sign_detached(
                implode("\n", ['xoops-language-pack-v1', 'german', $locale, '2.8.0', strtolower($sha256)]),
                sodium_crypto_sign_secretkey($this->signingKey),
            )),
        );
    }

    #[Test]
    public function olderIncompleteCoreRequiresOptInAndStillEnforcesSignature(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', json_encode(['constants' => ['_OK' => 'global.php', '_NEW' => 'global.php']]));
        $zip = $this->archive('older.zip', ['htdocs/language/german/global.php' => "<?php define('_OK', 'Ja');"]);
        $entry = ['sha256' => hash_file('sha256', $zip), 'schema' => 2];
        $unsigned = LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], $entry, '2.7.1');
        $entry['signature'] = base64_encode(sodium_crypto_sign_detached($unsigned->signaturePayload(), sodium_crypto_sign_secretkey($this->signingKey)));
        $pack = LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], $entry, '2.7.1');
        $installer = $this->installer(dirname($contract));
        self::assertTrue($installer->installFromArchive($pack, '2.8.0', $zip)->failed());
        self::assertTrue($installer->installFromArchive($unsigned, '2.8.0', $zip, null, true)->failed());
        self::assertTrue($this->installer($this->temporaryRoot . '/absent-contract')->installFromArchive($pack, '2.8.0', $zip, null, true)->failed(), 'An unavailable contract is not a missing-translation warning.');
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/language/german/global.php');
        $result = $installer->installFromArchive($pack, '2.8.0', $zip, null, true);
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertSame(['_NEW'], $result->getMissingConstants());
        self::assertFileExists($this->temporaryRoot . '/live/language/german/global.php');
        file_put_contents($this->temporaryRoot . '/live/language/german/global.php', "<?php define('_OK', 'Customized');");
        $result = $installer->installFromArchive($pack, '2.8.0', $zip, null, true);
        self::assertTrue($result->failed());
        self::assertStringContainsString('locally modified', $result->getMessage());
    }

    #[Test]
    public function rawDownloadStillRejectsUnofficialUrls(): void
    {
        $pack = LanguagePackInfo::fromManifest('arabic', ['code' => 'ar'],
            ['download' => 'https://github.com/SomeoneElse/arabic/releases/download/latest/arabic.zip'], '2.7.1');
        $this->expectException(InvalidArgumentException::class);
        $this->installerWithShippedContract()->downloadArchive($pack);
    }

    #[Test]
    public function incompleteAcceptanceCannotBypassQualityChecksAndWarningsSurviveActivation(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', json_encode(['constants' => ['_MISSING' => 'global.php']]));
        $installer = $this->installer(dirname($contract));
        $bad = $this->archive('bad-charset.zip', ['htdocs/language/german/global.php' => "<?php define('_CHARSET', 'ISO-8859-1');"]);
        $result = $installer->installFromArchive($this->packInfo(hash_file('sha256', $bad)), '2.8.0', $bad, allowIncomplete: true);
        self::assertTrue($result->failed());
        self::assertStringContainsString('_CHARSET', $result->getMessage());
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/language/german/global.php');

        $good = $this->archive('mail-warning.zip', [
            'htdocs/language/german/global.php' => "<?php define('_CHARSET', 'UTF-8');",
            'htdocs/language/german/mail_template/welcome.tpl' => "\xEF\xBB\xBFHello",
        ]);
        $result = $installer->installFromArchive($this->packInfo(hash_file('sha256', $good)), '2.8.0', $good, allowIncomplete: true);
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertSame(['_MISSING'], $result->getMissingConstants());
        self::assertStringContainsString('BOM', implode(' ', $result->getWarnings()));
        self::assertFileExists($this->temporaryRoot . '/live/language/german/global.php');
    }

    #[Test]
    public function officialDownloadIdentityAllowsAbsentIntegrityMetadataButRejectsInvalidMetadata(): void
    {
        $policy = new LanguagePackSecurityPolicy(resolver: static fn (string $host): array => []);
        $installer = new LanguagePackInstaller(new LanguagePackValidator(), policy: $policy);
        $validate = new ReflectionMethod($installer, 'validatePackIdentity');
        $entry = ['download' => 'https://github.com/XoopsLanguages/german/releases/download/latest/german-core-2.8.0.zip'];
        $pack = LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], $entry, '2.8.0');
        self::assertNull($validate->invoke($installer, $pack, '2.8.0', false, true));
        self::assertStringContainsString('could not be downloaded securely', $installer->install($pack, '2.8.0')->getMessage(), 'The public downloader must accept unsigned official metadata before attempting HTTPS.');
        self::assertTrue($validate->invoke($installer, $pack, '2.8.0', false)->failed(), 'Local uploads must not inherit the official-download trust.');
        foreach ([['sha256' => 'invalid'], ['sha256' => str_repeat('a', 64), 'signature' => 'invalid'],
            ['download' => 'https://github.com/SomeoneElse/german/releases/download/latest/german.zip']] as $invalid) {
            $pack = LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], $invalid + $entry, '2.8.0');
            self::assertTrue($validate->invoke($installer, $pack, '2.8.0', false, true)->failed());
        }
    }

    #[Test]
    public function officialUnsignedArchiveInstallsWithReceiptAndPreservesLocalEdits(): void
    {
        $contract = $this->temporaryRoot . '/contracts/2.8.0';
        mkdir($contract, 0750, true);
        file_put_contents($contract . '/required-constants.json', json_encode(['constants' => ['_OK' => 'global.php', '_NEW' => 'global.php']]));
        $zip = $this->archive('official.zip', ['htdocs/language/german/global.php' => "<?php define('_OK', 'Ja');"]);
        $entry = ['download' => 'https://github.com/XoopsLanguages/german/releases/download/latest/german-core-2.7.1.zip', 'updated' => '2026-09-08'];
        $pack = LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], $entry, '2.7.1');
        $installer = new LanguagePackInstaller(new LanguagePackValidator(dirname($contract)),
            liveRoot: $this->temporaryRoot . '/live', varRoot: $this->temporaryRoot . '/var');
        // Exercise activation with the downloader's digest, without network or live-site writes.
        $apply = new ReflectionMethod($installer, 'applyArchive');
        $digest = hash_file('sha256', $zip);
        self::assertTrue($installer->installFromArchive($pack, '2.8.0', $zip, null, true)->failed());
        self::assertTrue($apply->invoke($installer, $pack, '2.8.0', $zip, null, false, $digest)->failed());
        self::assertTrue($apply->invoke($installer, $pack, '2.8.0', $zip, null, true, str_repeat('0', 64))->failed());
        $badHash = LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], ['sha256' => str_repeat('0', 64)] + $entry, '2.7.1');
        self::assertTrue($apply->invoke($installer, $badHash, '2.8.0', $zip, null, true, $digest)->failed());
        foreach ([
            ['../escape.php' => '<?php'],
            ['htdocs/language/german/global.php' => "<?php define('_OK', 'Ja'); broken syntax"],
        ] as $files) {
            $unsafe = $this->archive('unsafe.zip', $files);
            self::assertTrue($apply->invoke($installer, $pack, '2.8.0', $unsafe, null, true, hash_file('sha256', $unsafe))->failed(), 'Official-source trust must not bypass archive/content validation.');
        }
        self::assertTrue($apply->invoke($installer, $pack, '2.8.0', $zip, static fn (): bool => false, true, $digest)->failed());
        self::assertFileDoesNotExist($this->temporaryRoot . '/live/language/german/global.php');
        $result = $apply->invoke($installer, $pack, '2.8.0', $zip, null, true, $digest);
        self::assertTrue($result->passed(), $result->getMessage());
        self::assertSame(['_NEW'], $result->getMissingConstants());
        $receipt = $installer->installedPackage($pack);
        self::assertSame($digest, $receipt['archiveSha256']);
        self::assertTrue($pack->matchesInstalled($receipt));
        self::assertFalse($pack->matchesInstalled(null));
        self::assertFalse(LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], ['revision' => 2] + $entry, '2.7.1')->matchesInstalled($receipt));
        self::assertFalse(LanguagePackInfo::fromManifest('german', ['code' => 'de_DE'], ['updated' => '2026-09-09'] + $entry, '2.7.1')->matchesInstalled($receipt));
        $liveFile = $this->temporaryRoot . '/live/language/german/global.php';
        self::assertSame("<?php define('_OK', 'Ja');", file_get_contents($liveFile));
        file_put_contents($liveFile, "<?php define('_OK', 'Customized');");
        $result = $apply->invoke($installer, $pack, '2.8.0', $zip, null, true, $digest);
        self::assertTrue($result->failed());
        self::assertStringContainsString('locally modified', $result->getMessage());
    }

    /** @param array<string,string> $files */
    private function archive(string $name, array $files): string
    {
        $path = $this->temporaryRoot . '/' . $name;
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $relative => $contents) {
            self::assertTrue($zip->addFromString($relative, $contents));
        }
        self::assertTrue($zip->close());
        return $path;
    }

    private function installer(string $contractRoot): LanguagePackInstaller
    {
        $policy = new LanguagePackSecurityPolicy(['github.com'], static fn (string $host): array => ['8.8.8.8']);
        return new LanguagePackInstaller(
            new LanguagePackValidator($contractRoot),
            $policy,
            new LanguagePackArchiveInspector($policy),
            null,
            $this->temporaryRoot . '/live',
            $this->temporaryRoot . '/var',
            base64_encode(sodium_crypto_sign_publickey($this->signingKey)),
        );
    }

    private function installerWithShippedContract(): LanguagePackInstaller
    {
        return $this->installer(XOOPS_ROOT_PATH . '/class/language/contracts');
    }

    #[Test]
    public function installerRejectsUntrustedSigningKeyBeforeReadingArchive(): void
    {
        $installer = new LanguagePackInstaller(new LanguagePackValidator(), trustedPublicKey: base64_encode(str_repeat('x', 32)));
        $result = $installer->installFromArchive($this->packInfo(str_repeat('a', 64)), '2.8.0', $this->temporaryRoot . '/absent.zip');
        self::assertTrue($result->failed());
        self::assertStringContainsString('signature', $result->getMessage());
    }

    #[Test]
    public function validatorAcceptsArrayCatalogsWithoutExecutingThem(): void
    {
        mkdir($this->temporaryRoot . '/contracts/2.8.0', 0750, true);
        mkdir($this->temporaryRoot . '/pack/htdocs/locale/fr', 0750, true);
        file_put_contents($this->temporaryRoot . '/contracts/2.8.0/required-constants.json', json_encode(['constants' => ['_OK' => 'global.php']]));
        file_put_contents($this->temporaryRoot . '/pack/htdocs/locale/fr/global.php', "<?php return ['_OK' => 'Oui'];");
        $validator = new LanguagePackValidator($this->temporaryRoot . '/contracts');
        self::assertTrue($validator->validate($this->temporaryRoot . '/pack', '2.8.0')->passed());
    }

    private function removeTree(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isLink() || $item->isFile()) {
                unlink($item->getPathname());
                continue;
            }
            rmdir($item->getPathname());
        }
        rmdir($directory);
    }
}
