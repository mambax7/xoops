<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class InstallerLanguagePacksTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/language/language_manager.php';
        $file = XOOPS_ROOT_PATH . '/install/class/InstallerLanguagePacks.php';
        self::assertFileExists($file, 'The installer needs a database-independent pack adapter.');
        require_once $file;
        $this->root = sys_get_temp_dir() . '/xoops-installer-pack-test-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/live', 0700, true);
        mkdir($this->root . '/private', 0700, true);
    }

    protected function tearDown(): void
    {
        if (!isset($this->root)) {
            return;
        }
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->root);
    }

    public function testLocalLanguagesNeedInstallerFilesButNoNetworkOrDatabase(): void
    {
        foreach (['english', 'arabic', 'empty', 'bad.name'] as $folder) {
            mkdir($this->root . '/live/install/language/' . $folder, 0700, true);
            if ($folder !== 'empty') {
                file_put_contents($this->root . '/live/install/language/' . $folder . '/install.php', '<?php throw new Exception("Do not execute catalogs during discovery");');
            }
        }
        self::assertSame(['arabic', 'english'], InstallerLanguagePacks::localLanguages($this->root . '/live'));
    }

    public function testOnlyExactOrExplicitTestingVersionIsOffered(): void
    {
        $service = $this->service('2.8.0-Alpha1', ['2.7.1', '2.7.3']);
        self::assertSame('2.7.1', $service->preview('arabic')['version']);
        self::assertTrue($service->preview('arabic')['older']);
        self::assertNull($this->service('2.8.0-Alpha1', ['2.7.3'])->preview('arabic'));
        self::assertSame('2.8.0-Alpha1', $this->service('2.8.0-Alpha1', ['2.7.1', '2.8.0-Alpha1'])->preview('arabic')['version']);
        self::assertFalse($this->service('2.8.0-Alpha1', ['2.8.0-Alpha1'])->preview('arabic')['older']);
        foreach (['2.8.0', '2.8.1', '2.9.0-Alpha1'] as $version) {
            self::assertNull($this->service($version, ['2.7.1'])->preview('arabic'));
        }
        self::assertNull($this->service('2.8.0-Alpha1', ['2.7.1'], '')->preview('arabic'));
        self::assertSame('2.8.1', $this->service('2.8.1', ['2.8.0', '2.8.1'])->preview('arabic')['version']);
    }

    public function testATestReleaseIsOfferedThePackOfItsFinalVersion(): void
    {
        $preview = $this->service('2.8.0-Alpha1', ['2.7.1', '2.8.0'])->preview('arabic');
        self::assertSame('2.8.0', $preview['version']);
        self::assertFalse($preview['older']);
    }

    public function testPublisherCompatibilityDeclarationDoesNotBypassExactInstallerPolicy(): void
    {
        self::assertNull($this->service('2.8.1', ['2.8.0'], compatible: ['2.8.1'])->preview('arabic'));
    }

    public function testInstalledFoldersAreExcludedFromOnlineSelection(): void
    {
        mkdir($this->root . '/live/install/language/arabic', 0700, true);
        file_put_contents($this->root . '/live/install/language/arabic/install.php', '<?php');
        $service = $this->service('2.8.0-Alpha1', ['2.7.1']);
        self::assertSame([], $service->directory());
        self::assertNull($service->preview('arabic'));
    }

    public function testOlderPackRequiresAcceptanceBeforeDownload(): void
    {
        $result = $this->service('2.8.0-Alpha1', ['2.7.1'])->install('arabic', false);
        self::assertTrue($result->failed());
        self::assertStringContainsString('accept', strtolower($result->getMessage()));
        self::assertDirectoryDoesNotExist($this->root . '/private/language_manager/downloads');
    }

    public function testTokenCreationValidationAndMalformedInputs(): void
    {
        $session = [];
        self::assertFalse(InstallerLanguagePacks::validToken($session, ''));
        $token = InstallerLanguagePacks::token($session);
        self::assertSame($token, InstallerLanguagePacks::token($session));
        self::assertTrue(InstallerLanguagePacks::validToken($session, $token));
        foreach (['wrong', '', [], null] as $input) {
            self::assertFalse(InstallerLanguagePacks::validToken($session, $input));
        }
    }

    public function testPrivateReceiptsAndBackupsTransferWithoutOverwritingExistingFiles(): void
    {
        $source = $this->root . '/private';
        mkdir($source . '/language_manager/files', 0700, true);
        mkdir($source . '/language_manager/transactions/abc/backup', 0700, true);
        file_put_contents($source . '/language_manager/files/arabic.json', '{"locale":"ar"}');
        file_put_contents($source . '/language_manager/transactions/abc/backup/catalog.php', '<?php // original');
        mkdir($this->root . '/data');
        InstallerLanguagePacks::adopt($source, $this->root . '/data', $this->root . '/live');
        mkdir($this->root . '/other-data');
        InstallerLanguagePacks::adopt($source, $this->root . '/other-data', $this->root . '/live');
        self::assertFileExists($this->root . '/other-data/language_manager/files/arabic.json');
        self::assertSame('{"locale":"ar"}', file_get_contents($this->root . '/data/language_manager/files/arabic.json'));
        self::assertSame('<?php // original', file_get_contents($this->root . '/data/language_manager/transactions/abc/backup/catalog.php'));
        self::assertFileExists($source . '/language_manager/files/arabic.json');
        // Retry is idempotent, but differing existing state is never overwritten.
        InstallerLanguagePacks::adopt($source, $this->root . '/data', $this->root . '/live');
        file_put_contents($this->root . '/data/language_manager/files/arabic.json', 'changed');
        $this->expectException(RuntimeException::class);
        InstallerLanguagePacks::adopt($source, $this->root . '/data', $this->root . '/live');
    }

    public function testPrivateStateCannotBeCopiedIntoPublicRoot(): void
    {
        mkdir($this->root . '/private/language_manager/files', 0700, true);
        file_put_contents($this->root . '/private/language_manager/files/arabic.json', '{}');
        $this->expectException(RuntimeException::class);
        InstallerLanguagePacks::adopt($this->root . '/private', $this->root . '/live', $this->root . '/live');
    }

    public function testBrowsingWithoutInstallingDoesNotConstrainTheDataDirectory(): void
    {
        InstallerLanguagePacks::adopt($this->root . '/private', $this->root . '/live', $this->root . '/live');
        self::assertDirectoryDoesNotExist($this->root . '/live/language_manager');
    }

    public function testInstallerSessionsShareOneSiteMutationWorkspace(): void
    {
        $first = $second = [];
        $a = InstallerLanguagePacks::privateRoot($first, $this->root . '/live');
        $b = InstallerLanguagePacks::privateRoot($second, $this->root . '/live');
        try {
            self::assertSame($a, $b, 'The shared installer mutation lock must not be per-session.');
            self::assertSame($a, InstallerLanguagePacks::privateRoot($first, $this->root . '/live'));
        } finally {
            rmdir($a);
            if ($b !== $a) {
                rmdir($b);
            }
        }
    }

    public function testSharedUnixWorkspaceRejectsGroupOrWorldAccess(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Unix permission bits do not model Windows user-profile temporary-directory ACLs.');
        }
        $session = [];
        $path = InstallerLanguagePacks::privateRoot($session, $this->root . '/live');
        chmod($path, 0777);
        clearstatcache();
        try {
            $this->expectException(RuntimeException::class);
            InstallerLanguagePacks::privateRoot($session, $this->root . '/live');
        } finally {
            rmdir($path);
        }
    }

    public function testActualFirstPageRendersOfflineAndRejectsUnconfirmedRequestsBeforeStaging(): void
    {
        // Exercise the real page/common/template with no mainfile, database or Composer loader.
        $paths = ['install/page_langselect.php', 'install/class/InstallerLanguagePacks.php', 'install/class/installwizard.php',
            'install/include/common.inc.php', 'install/include/functions.php', 'install/include/config.php',
            'install/include/page.php', 'install/include/install_tpl.php', 'install/include/language-packs-panel.php',
            'install/language/english/install.php', 'install/language/english/languagepacks.php',
            'class/language/LanguageCatalogs.php', 'language/english/global.php', 'include/version.php', 'include/phpversion.php', 'include/xoopssetcookie.php'];
        foreach ($paths as $path) {
            $target = $this->root . '/live/' . $path;
            if (!is_dir(dirname($target))) {
                mkdir(dirname($target), 0700, true);
            }
            copy(XOOPS_ROOT_PATH . '/' . $path, $target);
        }
        mkdir($this->root . '/sessions');
        mkdir($this->root . '/live/install/language/arabic');
        copy(XOOPS_ROOT_PATH . '/install/language/english/install.php', $this->root . '/live/install/language/arabic/install.php');
        [$html] = $this->request([]);
        self::assertStringContainsString('id="installer-language-packs"', $html);
        self::assertStringContainsString('value="arabic"', $html);
        self::assertStringContainsString('value="english"', $html);
        self::assertStringNotContainsString('Fatal', $html);
        [$body, $state] = $this->request(['pack_action' => 'install', 'language' => 'arabic', 'confirm' => '1']);
        self::assertFalse(json_decode($body, true, flags: JSON_THROW_ON_ERROR)['ok']);
        self::assertSame(403, $state['status']);
        self::assertSame('preserved', $state['session']['settings']['sentinel']);
        self::assertArrayNotHasKey('language_pack_workspace', $state['session']);
        [$body, $state] = $this->request(['pack_action' => 'install', 'pack_token' => str_repeat('a', 64), 'language' => 'arabic']);
        self::assertStringContainsString('confirm', strtolower(json_decode($body, true, flags: JSON_THROW_ON_ERROR)['message']));
        self::assertArrayNotHasKey('language_pack_workspace', $state['session']);
        [$body, $state] = $this->request(['pack_action' => 'index', 'pack_token' => str_repeat('a', 64)]);
        self::assertStringContainsString('XMF', json_decode($body, true, flags: JSON_THROW_ON_ERROR)['message']);
        self::assertSame('preserved', $state['session']['settings']['sentinel']);
    }

    private function request(array $post): array
    {
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/fixtures/installer-language-request.php',
            $this->root . '/live', json_encode($post, JSON_THROW_ON_ERROR)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $body = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('', $errors);
        [$body, $state] = explode("\n__STATE__", $body, 2);
        return [$body, json_decode($state, true, flags: JSON_THROW_ON_ERROR)];
    }

    private function service(string $version, array $versions, string $fallback = '2.7.1', array $compatible = []): InstallerLanguagePacks
    {
        $fetcher = $this->createMock(LanguageManifestFetcher::class);
        $fetcher->method('fetchIndex')->willReturn([['language' => 'arabic', 'repo' => 'XoopsLanguages/arabic',
            'manifest' => 'https://raw.githubusercontent.com/XoopsLanguages/arabic/master/manifest.json']]);
        $core = [];
        foreach ($versions as $target) {
            $core[$target] = ['download' => "https://github.com/XoopsLanguages/arabic/releases/download/latest/arabic-core-$target.zip",
                'compatible_versions' => $compatible];
        }
        $fetcher->method('fetchManifest')->willReturn(['language' => 'arabic', 'code' => 'ar', 'name' => 'Arabic', 'nativeName' => 'العربية', 'core' => $core]);
        return new InstallerLanguagePacks($this->root . '/live', $this->root . '/private', $version, $fetcher, $fallback);
    }
}
