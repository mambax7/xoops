<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Upgrade;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Upgrade_275;
use Xoops\Upgrade\UpgradeControl;
use XoopsMySQLDatabase;

require_once dirname(__DIR__) . '/fixtures/XoopsMySQLDatabaseStub.php';
require_once dirname(__DIR__, 2) . '/upd_2.7.4-to-2.7.5/index.php';
require_once dirname(__DIR__, 2) . '/language/english/upd_2.7.4-to-2.7.5.php';

/**
 * datahtaccess rewrites only the stock Apache 2.2 xoops_data/.htaccess, leaves every
 * other file alone, and never holds the upgrade when the file cannot be written.
 *
 * @category  Xoops\Upgrade\Tests
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class Upgrade275Test extends TestCase
{
    private const LEGACY = "order deny,allow\ndeny from all\n";

    private string $file;

    protected function setUp(): void
    {
        if (!is_dir(XOOPS_VAR_PATH)) {
            mkdir(XOOPS_VAR_PATH, 0777, true);
        }
        $this->file = XOOPS_VAR_PATH . '/.htaccess';
        $this->removeFile();
        unset($_SESSION['xoops_upgrade_275_datahtaccess_skipped']);
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            chmod($this->file, 0600);
        }
        $this->removeFile();
        unset($_SESSION['xoops_upgrade_275_datahtaccess_skipped']);
    }

    #[Test]
    public function theShippedFileIsTheOneTheUpgradeWrites(): void
    {
        $shipped = (string) file_get_contents(dirname(__DIR__, 3) . '/htdocs/xoops_data/.htaccess');

        self::assertSame(Upgrade_275::DATA_HTACCESS, str_replace("\r\n", "\n", $shipped));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function legacyProvider(): array
    {
        return [
            'as shipped'                  => [self::LEGACY],
            'Windows line endings'        => ["order deny,allow\r\ndeny from all\r\n"],
            'capitalised and spaced'      => ["  Order Deny,Allow\n\n  Deny  from  all  "],
            'byte-order mark'             => ["\xEF\xBB\xBF" . self::LEGACY],
        ];
    }

    #[Test]
    #[DataProvider('legacyProvider')]
    public function theLegacyFileIsRewritten(string $legacy): void
    {
        file_put_contents($this->file, $legacy);
        $patch = $this->patch();

        self::assertFalse($patch->check_datahtaccess());
        self::assertTrue($patch->apply_datahtaccess());
        self::assertSame(Upgrade_275::DATA_HTACCESS, file_get_contents($this->file));
        self::assertTrue($patch->check_datahtaccess());
        self::assertStringContainsString('text-success', $patch->message());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function siteFileProvider(): array
    {
        return [
            'already the new form' => [Upgrade_275::DATA_HTACCESS],
            'a comment added'      => ["# mine\n" . self::LEGACY],
            'an extra rule'        => [self::LEGACY . "Allow from 10.0.0.0/8\n"],
            'only one line'        => ["deny from all\n"],
            'empty'                => [''],
        ];
    }

    #[Test]
    #[DataProvider('siteFileProvider')]
    public function anyOtherFileIsLeftAlone(string $content): void
    {
        file_put_contents($this->file, $content);
        $patch = $this->patch();

        self::assertTrue($patch->check_datahtaccess());
        self::assertTrue($patch->apply_datahtaccess());
        self::assertSame($content, file_get_contents($this->file));
        self::assertSame('', $patch->message());
    }

    #[Test]
    public function aSecondRunLeavesTheRewrittenFileAlone(): void
    {
        file_put_contents($this->file, self::LEGACY);
        self::assertTrue($this->patch()->apply(), 'first run rewrites the legacy file');
        touch($this->file, 1000000000);
        clearstatcache(true, $this->file);

        $second = $this->patch();

        self::assertTrue($second->check_datahtaccess(), 'the second run finds nothing to do');
        self::assertTrue($second->apply());
        self::assertSame('', $second->message());
        clearstatcache(true, $this->file);
        self::assertSame(Upgrade_275::DATA_HTACCESS, file_get_contents($this->file));
        self::assertSame(1000000000, filemtime($this->file), 'the file was not written again');
    }

    #[Test]
    public function aMissingFileIsNotCreated(): void
    {
        $patch = $this->patch();

        self::assertTrue($patch->check_datahtaccess());
        self::assertTrue($patch->apply_datahtaccess());
        self::assertFileDoesNotExist($this->file);
    }

    #[Test]
    public function anUnwritableFileIsReportedWithoutHoldingTheUpgrade(): void
    {
        if (PHP_OS_FAMILY === 'Windows' || (function_exists('posix_geteuid') && posix_geteuid() === 0)) {
            self::markTestSkipped('needs POSIX file permissions and a non-root user');
        }
        // The file is replaced by renaming a new one over it, so what stops the task is
        // a folder it cannot create files in, not the file's own mode.
        file_put_contents($this->file, self::LEGACY);
        chmod(XOOPS_VAR_PATH, 0500);
        try {
            $patch = $this->patch();

            self::assertFalse($patch->check_datahtaccess());
            self::assertTrue($patch->apply_datahtaccess());
            self::assertSame(self::LEGACY, file_get_contents($this->file));
            self::assertStringContainsString('text-danger', $patch->message());
            self::assertTrue($patch->check_datahtaccess(), 'told once, the task must let the upgrade finish');
        } finally {
            chmod(XOOPS_VAR_PATH, 0755);
        }

        // Fixed by hand later in the session: the flag is dropped and the check reads the file again.
        file_put_contents($this->file, Upgrade_275::DATA_HTACCESS);
        self::assertTrue($patch->check_datahtaccess());
        self::assertArrayNotHasKey('xoops_upgrade_275_datahtaccess_skipped', $_SESSION ?? []);
    }

    #[Test]
    public function aReadOnlyFileInAWritableFolderIsReplacedAndKeepsItsMode(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('needs POSIX file modes');
        }
        file_put_contents($this->file, self::LEGACY);
        chmod($this->file, 0440);

        self::assertTrue($this->patch()->apply_datahtaccess());
        self::assertSame(Upgrade_275::DATA_HTACCESS, file_get_contents($this->file));
        clearstatcache();
        self::assertSame(0440, fileperms($this->file) & 0777);
    }

    /**
     * @return array<string, array{int|false}>
     */
    public static function failingWriteProvider(): array
    {
        return [
            'disk full after 80 bytes' => [80],
            'nothing written'          => [0],
            'write refused'            => [false],
        ];
    }

    /**
     * A write cut off by a full disk must not reach the live file: a truncated .htaccess
     * protects nothing and no longer looks like the legacy file, so it would never be
     * retried.
     */
    #[Test]
    #[DataProvider('failingWriteProvider')]
    public function aFailedWriteLeavesTheOriginalUntouched(int|false $bytes): void
    {
        file_put_contents($this->file, self::LEGACY);
        $patch = new class (
            $this->schemaDb(),
            $this->createMock(UpgradeControl::class),
            $bytes,
        ) extends Upgrade_275 {
            public function __construct(XoopsMySQLDatabase $db, UpgradeControl $control, private int|false $bytes)
            {
                parent::__construct($db, $control);
            }

            protected function writeFile(string $path, string $content): int|false
            {
                if (false === $this->bytes) {
                    return false;
                }
                file_put_contents($path, substr($content, 0, $this->bytes));

                return $this->bytes;
            }
        };

        self::assertTrue($patch->apply_datahtaccess());
        self::assertSame(self::LEGACY, file_get_contents($this->file));
        self::assertSame([], glob($this->file . '.tmp-*'));
        self::assertStringContainsString('text-danger', $patch->message());
    }

    #[Test]
    public function copyOverRemovesOnlyRetiredVendorFilesWithTheirOriginalContents(): void
    {
        $manifest = require dirname(__DIR__, 2) . '/upd_2.7.4-to-2.7.5/retired-vendor.php';
        self::assertCount(216, $manifest);
        foreach (array_keys($manifest) as $relative) {
            self::assertMatchesRegularExpression('~^vendor/(?!.*\.\.)[^:\\\\]+$~D', $relative);
        }

        $dir = XOOPS_TRUST_PATH . '/vendor/dflydev/apache-mime-types/tests/Dflydev/ApacheMimeTypes/Fixtures';
        $missing = [];
        for ($parent = $dir; !is_dir($parent); $parent = dirname($parent)) {
            $missing[] = $parent;
        }
        $stock = $dir . '/mime.types';
        $edited = $stock . '.json';
        $local = $dir . '/local.txt';
        foreach ([$stock, $edited, $local] as $file) {
            self::assertFileDoesNotExist($file);
        }
        try {
            foreach (array_reverse($missing) as $parent) {
                mkdir($parent);
            }
            file_put_contents($stock, "dflydev/apache-mime-types\tdflydevamt ddevamt\ndflydev/yet-another-mime-type\tdflydevyamt\n");
            file_put_contents($edited, 'customized');
            file_put_contents($local, 'local');
            $patch = $this->patch();
            self::assertContains('retiredvendor', $patch->isApplied()->tasks);
            self::assertTrue($patch->apply_retiredvendor());
            self::assertFileDoesNotExist($stock);
            self::assertTrue($patch->check_retiredvendor());
            self::assertTrue($patch->apply_retiredvendor());
            self::assertSame('customized', file_get_contents($edited));
            self::assertSame('local', file_get_contents($local));
        } finally {
            foreach ([$stock, $edited, $local] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            foreach ($missing as $parent) {
                rmdir($parent);
            }
        }
    }

    private function patch(): Upgrade_275
    {
        return new Upgrade_275(
            $this->schemaDb(),
            $this->createMock(UpgradeControl::class),
        );
    }

    #[Test]
    public function theWizardRetiresObsoleteAssetsAndPreservesCustomizedThemesOnRerun(): void
    {
        self::assertSame(realpath(dirname(__DIR__)), realpath(XOOPS_ROOT_PATH), 'Use the upgrade test sandbox.');
        $obsolete = [];
        foreach (['install', 'upgrade'] as $wizard) {
            foreach (['css/bootstrap.css', 'css/bootstrap.min.css', 'js/bootstrap.js', 'js/bootstrap.min.js'] as $file) {
                $obsolete[] = "$wizard/assets/$file";
            }
            foreach (['eot', 'svg', 'ttf', 'woff', 'woff2'] as $extension) {
                $obsolete[] = "$wizard/assets/fonts/glyphicons-halflings-regular.$extension";
            }
        }
        $obsolete[] = 'upgrade/assets/js/jquery.js';
        $obsolete[] = 'upgrade/assets/js/xo-installer.js';
        foreach (['tinymce5', 'tinymce7'] as $editor) {
            $manager = "class/xoopseditor/$editor/js/tinymce/plugins/xoopsimagemanager";
            $obsolete[] = "$manager/css/bootstrap.min.css";
            $obsolete[] = "$manager/js/bootstrap.bundle.min.js";
        }
        $obsolete[] = 'class/xoopseditor/tinymce5/js/tinymce/plugins/xoopsemoticons/css/bootstrap.min.css';
        $themeCss = 'themes/xbootstrap5/css/bootstrap-reboot.min.css';
        $obsolete[] = $themeCss;
        $css = file_get_contents(dirname(__DIR__) . '/fixtures/bootstrap-reboot-5.3.8.min.css');
        self::assertIsString($css);
        $contents = [
            $themeCss => str_replace("\n", "\r\n", str_replace("\r\n", "\n", $css)),
            'themes/xswatch5/css/bootstrap.min.css' => $css . '/* site customization */',
            'themes/xbootstrap5/css/bootstrap.min.css' => $css, // Stock CSS, wrong path.
            'themes/xswatch5/css-cerulean/bootstrap.min.css' => $css,
        ];
        $keep = array_merge(
            ['install/assets/js/jquery.min.js', 'install/assets/js/xo-installer.js', 'upgrade/assets/css/site.css', 'media/bootstrap5/css/bootstrap.min.css'],
            array_diff(array_keys($contents), $obsolete)
        );

        $files = $dirs = [];
        $existingArchives = glob(XOOPS_VAR_PATH . '/theme-assets-275-*');
        try {
            foreach (array_merge($obsolete, $keep) as $relative) {
                $path = XOOPS_ROOT_PATH . '/' . $relative;
                $missing = [];
                for ($dir = dirname($path); !is_dir($dir); $dir = dirname($dir)) {
                    $missing[] = $dir;
                }
                foreach (array_reverse($missing) as $dir) {
                    self::assertTrue(mkdir($dir));
                    $dirs[] = $dir;
                }
                self::assertFileDoesNotExist($path);
                $content = $contents[$relative] ?? 'asset';
                self::assertSame(strlen($content), file_put_contents($path, $content));
                $files[] = $path;
            }

            $patch = $this->patch();
            $mandatoryLink = XOOPS_ROOT_PATH . '/upgrade/assets/js/jquery.js';
            $linkedTarget = XOOPS_ROOT_PATH . '/upgrade/assets/css/site.css';
            unlink($mandatoryLink);
            self::assertTrue(link($linkedTarget, $mandatoryLink));
            self::assertContains('bootstrapassets', $patch->isApplied()->tasks);
            $blocked = $this->getMockBuilder(Upgrade_275::class)
                ->setConstructorArgs([$this->schemaDb(), $this->createMock(UpgradeControl::class)])
                ->onlyMethods(['removeLeftover'])
                ->getMock();
            $blocked->method('removeLeftover')->willReturn(false);
            self::assertFalse($blocked->apply());
            self::assertStringContainsString('install/assets/css/bootstrap.css', $blocked->message());
            self::assertContains('bootstrapassets', $blocked->isApplied()->tasks);

            self::assertTrue($patch->apply());
            self::assertFileExists($linkedTarget);
            self::assertSame($contents[$themeCss], file_get_contents(XOOPS_ROOT_PATH . '/' . $themeCss));
            self::assertTrue($patch->isApplied()->applied, 'Theme assets alone must never queue the patch.');
            self::assertTrue($patch->hasThemeAssets());
            $disappearing = $this->getMockBuilder(Upgrade_275::class)
                ->setConstructorArgs([$this->schemaDb(), $this->createMock(UpgradeControl::class)])
                ->onlyMethods(['isStockThemeFile'])
                ->getMock();
            $disappearing->method('isStockThemeFile')->willReturnCallback(static function (string $file) use ($themeCss): bool {
                return str_ends_with(str_replace('\\', '/', $file), '/' . $themeCss) && unlink($file);
            });
            self::assertFalse($disappearing->archiveThemeAssets());
            self::assertSame($existingArchives, glob(XOOPS_VAR_PATH . '/theme-assets-275-*'), 'A failed first capture must leave no empty archive.');
            self::assertStringNotContainsString('theme-assets-275-', $disappearing->message());
            file_put_contents(XOOPS_ROOT_PATH . '/' . $themeCss, $contents[$themeCss]);
            if (PHP_OS_FAMILY !== 'Windows' && function_exists('posix_geteuid') && posix_geteuid() !== 0) {
                $themeDir = dirname(XOOPS_ROOT_PATH . '/' . $themeCss);
                $mode = fileperms($themeDir) & 0777;
                self::assertTrue(chmod($themeDir, 0555));
                try {
                    self::assertFalse($patch->archiveThemeAssets());
                } finally {
                    chmod($themeDir, $mode);
                }
                self::assertTrue($patch->hasThemeAssets(), 'Correcting directory permissions must allow another attempt.');
                self::assertSame($existingArchives, glob(XOOPS_VAR_PATH . '/theme-assets-275-*'));
            }
            $beforeSuccess = glob(XOOPS_VAR_PATH . '/theme-assets-275-*');
            self::assertTrue($patch->archiveThemeAssets());
            self::assertFalse($patch->hasThemeAssets());
            $archives = array_values(array_diff(glob(XOOPS_VAR_PATH . '/theme-assets-275-*'), $beforeSuccess));
            self::assertCount(1, $archives);
            self::assertSame($contents[$themeCss], file_get_contents($archives[0] . '/' . $themeCss));
            foreach ($obsolete as $relative) {
                self::assertFileDoesNotExist(XOOPS_ROOT_PATH . '/' . $relative);
                $packagePath = str_starts_with($relative, 'upgrade/') ? $relative : 'htdocs/' . $relative;
                self::assertFileDoesNotExist(dirname(__DIR__, 3) . '/' . $packagePath);
            }
            foreach ($keep as $relative) {
                self::assertSame($contents[$relative] ?? 'asset', file_get_contents(XOOPS_ROOT_PATH . '/' . $relative));
            }
            $custom = $css . '/* customized reboot */';
            self::assertSame(strlen($custom), file_put_contents(XOOPS_ROOT_PATH . '/' . $themeCss, $custom));
            self::assertTrue($patch->isApplied()->applied);
            self::assertTrue($patch->apply());
            self::assertTrue($patch->archiveThemeAssets());
            self::assertSame($custom, file_get_contents(XOOPS_ROOT_PATH . '/' . $themeCss));

            $unreadable = $this->getMockBuilder(Upgrade_275::class)
                ->setConstructorArgs([$this->schemaDb(), $this->createMock(UpgradeControl::class)])
                ->onlyMethods(['isStockThemeFile'])
                ->getMock();
            $unreadable->method('isStockThemeFile')->willReturn(null);
            self::assertTrue($unreadable->isApplied()->applied);
            self::assertTrue($unreadable->hasThemeAssets());
            self::assertFalse($unreadable->archiveThemeAssets());
            self::assertStringContainsString(sprintf(_XOOPS_UPGRADE_275_ASSET_UNREADABLE, $themeCss), $unreadable->message());
        } finally {
            $this->removeTestArchives($existingArchives);
            foreach ($files as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            foreach (array_reverse($dirs) as $dir) {
                rmdir($dir);
            }
        }
    }

    #[Test]
    public function anEditDuringCleanupAndANewLiveFileBothSurvive(): void
    {
        $relative = 'themes/xbootstrap5/css/bootstrap-reboot.min.css';
        $path = XOOPS_ROOT_PATH . '/' . $relative;
        $dirs = [];
        for ($dir = dirname($path); !is_dir($dir); $dir = dirname($dir)) {
            $dirs[] = $dir;
        }
        foreach (array_reverse($dirs) as $dir) {
            mkdir($dir);
        }
        $existingArchives = glob(XOOPS_VAR_PATH . '/theme-assets-275-*');
        self::assertFileDoesNotExist($path);
        try {
            copy(dirname(__DIR__) . '/fixtures/bootstrap-reboot-5.3.8.min.css', $path);
            $patch = new class ($this->schemaDb(), $this->createMock(UpgradeControl::class)) extends Upgrade_275 {
                public string $live = '';

                protected function isStockThemeFile(string $file, array $hashes): ?bool
                {
                    $result = parent::isStockThemeFile($file, $hashes);
                    if ('' !== $this->live) {
                        file_put_contents($this->live, 'new deployment');
                    } elseif ($result) {
                        $this->live = $file;
                        file_put_contents($file, 'edited after stock check');
                    }
                    return $result;
                }
            };
            self::assertFalse($patch->archiveThemeAssets());
            self::assertSame('new deployment', file_get_contents($path));
            $archives = array_values(array_diff(glob(XOOPS_VAR_PATH . '/theme-assets-275-*'), $existingArchives));
            self::assertCount(1, $archives);
            self::assertSame('edited after stock check', file_get_contents($archives[0] . '/' . $relative));
            self::assertStringContainsString(basename($archives[0]) . '/' . $relative, $patch->message());
        } finally {
            $this->removeTestArchives($existingArchives);
            if (is_file($path)) {
                unlink($path);
            }
            foreach ($dirs as $dir) {
                rmdir($dir);
            }
        }
    }

    #[Test]
    public function anEditedFileIsRestoredWithoutASecondNameInTheRecoveryFolder(): void
    {
        $relative = 'themes/xbootstrap5/css/bootstrap-reboot.min.css';
        $existingArchives = glob(XOOPS_VAR_PATH . '/theme-assets-275-*');
        [$path, $dirs] = $this->stageStockThemeFile($relative);
        try {
            $patch = new class ($this->schemaDb(), $this->createMock(UpgradeControl::class)) extends Upgrade_275 {
                private bool $edited = false;

                protected function isStockThemeFile(string $file, array $hashes): ?bool
                {
                    $result = parent::isStockThemeFile($file, $hashes);
                    if ($result && !$this->edited) {
                        $this->edited = true;
                        file_put_contents($file, 'edited after stock check');
                    }
                    return $result;
                }
            };

            self::assertTrue($patch->archiveThemeAssets());
            self::assertSame('edited after stock check', file_get_contents($path));
            clearstatcache(true);
            self::assertSame(1, lstat($path)['nlink'], 'A later edit of the live file must not reach a recovery copy.');
            self::assertSame($existingArchives, glob(XOOPS_VAR_PATH . '/theme-assets-275-*'), 'Nothing was archived, so no recovery folder stays.');
            self::assertSame('', $patch->message());
        } finally {
            $this->unstageThemeFile($path, $dirs, $existingArchives);
        }
    }

    #[Test]
    public function aRedeployedStockFileIsPutBackAndArchivedOnTheNextAttempt(): void
    {
        $relative = 'themes/xbootstrap5/css/bootstrap-reboot.min.css';
        $existingArchives = glob(XOOPS_VAR_PATH . '/theme-assets-275-*');
        [$path, $dirs] = $this->stageStockThemeFile($relative);
        $stock = (string) file_get_contents($path);
        try {
            $patch = new class ($this->schemaDb(), $this->createMock(UpgradeControl::class)) extends Upgrade_275 {
                private bool $redeployed = false;

                protected function isStockThemeFile(string $file, array $hashes): ?bool
                {
                    $result = parent::isStockThemeFile($file, $hashes);
                    if ($result && !$this->redeployed) {
                        $this->redeployed = true;
                        // Written beside the old file first, so the copy cannot reuse its inode.
                        copy($file, $file . '.new');
                        rename($file . '.new', $file);
                    }
                    return $result;
                }
            };

            self::assertFalse($patch->archiveThemeAssets(), 'A file that changed identity is not archived in the same attempt.');
            self::assertSame($stock, file_get_contents($path));
            clearstatcache(true);
            self::assertSame(1, lstat($path)['nlink'], 'The recovery folder must not keep a second name for the live file.');
            self::assertSame($existingArchives, glob(XOOPS_VAR_PATH . '/theme-assets-275-*'));
            self::assertStringContainsString(sprintf(_XOOPS_UPGRADE_275_ARCHIVE_UNAVAILABLE, $relative), $patch->message());

            self::assertTrue($patch->archiveThemeAssets());
            self::assertFileDoesNotExist($path);
            $archives = array_values(array_diff(glob(XOOPS_VAR_PATH . '/theme-assets-275-*'), $existingArchives));
            self::assertCount(1, $archives);
            self::assertSame($stock, file_get_contents($archives[0] . '/' . $relative));
        } finally {
            if (is_file($path . '.new')) {
                unlink($path . '.new');
            }
            $this->unstageThemeFile($path, $dirs, $existingArchives);
        }
    }

    #[Test]
    public function aProbeThatCannotBeRemovedIsNamedInTheReport(): void
    {
        $relative = 'themes/xbootstrap5/css/bootstrap-reboot.min.css';
        $existingArchives = glob(XOOPS_VAR_PATH . '/theme-assets-275-*');
        [$path, $dirs] = $this->stageStockThemeFile($relative);
        $stock = (string) file_get_contents($path);
        $existingProbes = glob(dirname($path) . '/.xoops-archive-*');
        try {
            $patch = $this->getMockBuilder(Upgrade_275::class)
                ->setConstructorArgs([$this->schemaDb(), $this->createMock(UpgradeControl::class)])
                ->onlyMethods(['removeLeftover'])
                ->getMock();
            $patch->method('removeLeftover')->willReturn(false);

            self::assertFalse($patch->archiveThemeAssets());
            $probes = array_values(array_diff(glob(dirname($path) . '/.xoops-archive-*'), $existingProbes));
            self::assertCount(1, $probes);
            self::assertStringContainsString(dirname($relative) . '/' . basename($probes[0]), $patch->message());
            self::assertSame($stock, file_get_contents($path), 'The asset stays in place when the probe cannot be cleared.');
            self::assertSame($existingArchives, glob(XOOPS_VAR_PATH . '/theme-assets-275-*'));
        } finally {
            foreach (array_diff(glob(dirname($path) . '/.xoops-archive-*'), $existingProbes) as $probe) {
                unlink($probe);
            }
            $this->unstageThemeFile($path, $dirs, $existingArchives);
        }
    }

    #[Test]
    public function aFileInPlaceOfARetiredFolderDoesNotHoldTheUpgrade(): void
    {
        $marker = XOOPS_ROOT_PATH . '/install';
        self::assertFileDoesNotExist($marker);
        self::assertSame(7, file_put_contents($marker, 'removed'));
        try {
            $patch = $this->patch();

            self::assertTrue($patch->check_bootstrapassets(), 'Nothing can exist beneath a regular file.');
            self::assertTrue($patch->apply_bootstrapassets());
            self::assertSame('', $patch->message());
            self::assertSame('removed', file_get_contents($marker));
        } finally {
            unlink($marker);
        }
    }

    /**
     * @return array{0: string, 1: string[]} the staged file and the folders created for it, deepest first
     */
    private function stageStockThemeFile(string $relative): array
    {
        $path = XOOPS_ROOT_PATH . '/' . $relative;
        $dirs = [];
        for ($dir = dirname($path); !is_dir($dir); $dir = dirname($dir)) {
            $dirs[] = $dir;
        }
        foreach (array_reverse($dirs) as $dir) {
            mkdir($dir);
        }
        self::assertFileDoesNotExist($path);
        self::assertTrue(copy(dirname(__DIR__) . '/fixtures/bootstrap-reboot-5.3.8.min.css', $path));

        return [$path, $dirs];
    }

    /**
     * @param string[] $dirs             folders stageStockThemeFile() created
     * @param string[] $existingArchives recovery folders that were there before the test
     */
    private function unstageThemeFile(string $path, array $dirs, array $existingArchives): void
    {
        $this->removeTestArchives($existingArchives);
        if (is_file($path)) {
            unlink($path);
        }
        foreach ($dirs as $dir) {
            rmdir($dir);
        }
    }

    private function removeTestArchives(array $existing): void
    {
        foreach (array_diff(glob(XOOPS_VAR_PATH . '/theme-assets-275-*'), $existing) as $archive) {
            $files = new \RecursiveDirectoryIterator($archive, \FilesystemIterator::SKIP_DOTS);
            foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($archive);
        }
    }

    private function removeFile(): void
    {
        if (is_file($this->file) || is_link($this->file)) {
            unlink($this->file);
        }
    }

    // =========================================================================
    // tokensscopeindex
    // =========================================================================

    /**
     * A connection whose information_schema answers from $indexes and whose ALTERs change it.
     *
     * Without arguments, a tokens table that already carries the index, so the other
     * tasks' tests see the patch as they did before this task existed.
     *
     * @param array<string, array{columns: string[], unique: bool, prefix?: array<string, string>}>|null $indexes    index name => shape
     * @param list<string>                                                $statements every exec() lands here
     * @param int                                                         $reads      how many information_schema reads are answered; 0: it refuses every one
     * @param bool|string                                                 $ddl        false: every ALTER is refused; a string: those containing it are
     * @param bool                                                        $throws     a refused statement throws, as in mysqli strict mode
     */
    private function schemaDb(?array &$indexes = null, ?array &$statements = null, int $reads = PHP_INT_MAX, bool|string $ddl = true, bool $throws = false): XoopsMySQLDatabase
    {
        $indexes ??= ['idx_scope_issued' => ['columns' => ['scope', 'issued_at'], 'unique' => false]];
        $statements ??= [];
        $result = new \stdClass();
        $rows = [];
        $db = $this->createMock(XoopsMySQLDatabase::class);
        $db->method('prefix')->willReturnCallback(static fn ($table = ''): string => 'xoops_' . $table);
        $db->method('escape')->willReturnCallback(static fn ($value): string => addslashes((string) $value));
        $db->method('isResultSet')->willReturnCallback(static fn ($candidate): bool => $candidate === $result);
        $db->method('query')->willReturnCallback(static function (string $sql) use (&$indexes, &$rows, &$reads, $result, $throws) {
            $readable = $reads-- > 0;
            if (!$readable && $throws) {
                throw new \mysqli_sql_exception('SELECT command denied');
            }
            if (!$readable || !str_contains($sql, "TABLE_NAME = 'xoops_tokens'")
                || 1 !== preg_match("/INDEX_NAME = '([^']+)'/", $sql, $name)
            ) {
                return false;
            }
            $shape = $indexes[$name[1]] ?? null;
            // COLUMN_NAME, NON_UNIQUE, INDEX_TYPE, SUB_PART of each part, in index order
            $rows = null === $shape ? [] : array_map(
                static fn (string $column): array => [$column, $shape['unique'] ? '0' : '1', 'BTREE', $shape['prefix'][$column] ?? null],
                $shape['columns']
            );
            return $result;
        });
        $db->method('fetchRow')->willReturnCallback(static function () use (&$rows) {
            return array_shift($rows) ?? false;
        });
        $db->method('exec')->willReturnCallback(static function (string $sql) use (&$indexes, &$statements, $ddl, $throws): bool {
            $statements[] = $sql;
            if (false === $ddl || (is_string($ddl) && str_contains($sql, $ddl))) {
                if ($throws) {
                    throw new \mysqli_sql_exception('ALTER command denied');
                }
                return false;
            }
            if (1 === preg_match('/^ALTER TABLE `xoops_tokens` DROP INDEX `([^`]+)`$/', $sql, $drop) && isset($indexes[$drop[1]])) {
                unset($indexes[$drop[1]]);
                return true;
            }
            if (1 === preg_match('/^ALTER TABLE `xoops_tokens` ADD INDEX `([^`]+)` \((.+)\)$/', $sql, $add) && !isset($indexes[$add[1]])) {
                $indexes[$add[1]] = ['columns' => array_map(static fn (string $c): string => trim($c, ' `'), explode(',', $add[2])), 'unique' => false];
                return true;
            }
            return false;
        });

        return $db;
    }

    private function patchOn(XoopsMySQLDatabase $db): Upgrade_275
    {
        return new Upgrade_275($db, $this->createMock(UpgradeControl::class));
    }

    #[Test]
    public function aTokensTableWithoutTheScopeIndexGetsItAndKeepsTheIssuedAtIndex(): void
    {
        $indexes = ['idx_issued_at' => ['columns' => ['issued_at'], 'unique' => false]];
        $statements = [];
        $patch = $this->patchOn($this->schemaDb($indexes, $statements));

        self::assertFalse($patch->check_tokensscopeindex());
        self::assertTrue($patch->apply_tokensscopeindex());

        self::assertSame(['ALTER TABLE `xoops_tokens` ADD INDEX `idx_scope_issued` (`scope`, `issued_at`)'], $statements);
        self::assertTrue($patch->check_tokensscopeindex());
        // purgeExpired() reads every scope by age, so the single-column index stays
        self::assertArrayHasKey('idx_issued_at', $indexes);

        self::assertTrue($patch->apply_tokensscopeindex(), 'a second run');
        self::assertCount(1, $statements, 'a second run changes nothing');
    }

    /**
     * @return array<string, array{array{columns: string[], unique: bool, prefix?: array<string, string>}}>
     */
    public static function wrongShapes(): array
    {
        return [
            'columns reversed' => [['columns' => ['issued_at', 'scope'], 'unique' => false]],
            'scope alone'      => [['columns' => ['scope'], 'unique' => false]],
            // would refuse two tokens of one scope issued in the same second
            'unique'           => [['columns' => ['scope', 'issued_at'], 'unique' => true]],
            // the right columns follow a prefixed one, which the cleanup cannot match
            'led by a prefix'  => [['columns' => ['hash', 'scope', 'issued_at'], 'unique' => false, 'prefix' => ['hash' => '8']]],
        ];
    }

    /**
     * @param array{columns: string[], unique: bool, prefix?: array<string, string>} $shape
     */
    #[Test]
    #[DataProvider('wrongShapes')]
    public function anIndexOfThatNameInAnotherShapeIsRebuilt(array $shape): void
    {
        $indexes = ['idx_scope_issued' => $shape];
        $statements = [];
        $patch = $this->patchOn($this->schemaDb($indexes, $statements));

        self::assertFalse($patch->check_tokensscopeindex());
        self::assertTrue($patch->apply_tokensscopeindex());
        self::assertSame([
            'ALTER TABLE `xoops_tokens` DROP INDEX `idx_scope_issued`',
            'ALTER TABLE `xoops_tokens` ADD INDEX `idx_scope_issued` (`scope`, `issued_at`)',
        ], $statements);
        self::assertTrue($patch->check_tokensscopeindex());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function refusals(): array
    {
        return ['answered with false' => [false], 'thrown, as in mysqli strict mode' => [true]];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function aSchemaThatCannotBeReadIsReportedWithoutBlindDdl(bool $throws): void
    {
        $indexes = [];
        $statements = [];
        $patch = $this->patchOn($this->schemaDb($indexes, $statements, 0, true, $throws));

        self::assertFalse($patch->check_tokensscopeindex());
        self::assertFalse($patch->apply_tokensscopeindex());
        self::assertSame([], $statements);
        // the message names the index; only a readable schema lets the task finish
        self::assertStringContainsString('ADD INDEX `idx_scope_issued` (`scope`, `issued_at`)', $patch->message());
    }

    #[Test]
    #[DataProvider('refusals')]
    public function aFailedRebuildNamesBothStatementsAndAFailedAddOnlyTheAdd(bool $throws): void
    {
        // false: a connection without ALTER, every DDL statement fails; 'ADD INDEX': only the ADD does
        $drop  = 'ALTER TABLE `xoops_tokens` DROP INDEX `idx_scope_issued`';
        $add   = 'ALTER TABLE `xoops_tokens` ADD INDEX `idx_scope_issued` (`scope`, `issued_at`)';
        $wrong = ['idx_scope_issued' => ['columns' => ['issued_at', 'scope'], 'unique' => false]];
        foreach ([
            'wrong shape'               => [$wrong, false, [$drop, $add], true],
            'wrong shape, DROP ran'     => [$wrong, 'ADD INDEX', [$drop, $add], false],
            'missing'                   => [[], false, [$add], false],
        ] as $case => [$indexes, $ddl, $tried, $dropLeft]) {
            $statements = [];
            $patch = $this->patchOn($this->schemaDb($indexes, $statements, PHP_INT_MAX, $ddl, $throws));

            self::assertFalse($patch->apply_tokensscopeindex(), $case);
            self::assertSame($tried, $statements, $case);
            // what is left to do, read from the table after the DDL
            self::assertSame($dropLeft, str_contains($patch->message(), 'DROP INDEX'), $case);
            self::assertStringContainsString('ADD INDEX `idx_scope_issued` (`scope`, `issued_at`);', $patch->message(), $case);
        }
    }

    #[Test]
    #[DataProvider('refusals')]
    public function aSchemaUnreadableAfterAFailedRebuildIsReportedAsUnreadable(bool $throws): void
    {
        // the first read finds the wrong shape; the read after the failed DDL is refused
        $indexes = ['idx_scope_issued' => ['columns' => ['issued_at', 'scope'], 'unique' => false]];
        $statements = [];
        $patch = $this->patchOn($this->schemaDb($indexes, $statements, 1, false, $throws));

        self::assertFalse($patch->apply_tokensscopeindex());
        self::assertSame([
            'ALTER TABLE `xoops_tokens` DROP INDEX `idx_scope_issued`',
            'ALTER TABLE `xoops_tokens` ADD INDEX `idx_scope_issued` (`scope`, `issued_at`)',
        ], $statements);
        // reported as unreadable; whether either statement ran is unknown, so no DROP is
        // suggested, which could remove a correct index
        self::assertStringContainsString('Could not read the indexes', $patch->message());
        self::assertStringContainsString('ADD INDEX `idx_scope_issued` (`scope`, `issued_at`);', $patch->message());
        self::assertStringNotContainsString('DROP INDEX', $patch->message());
    }

    #[Test]
    public function aFreshInstallCreatesTheSameIndex(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 3) . '/htdocs/install/sql/mysql.structure.sql');
        self::assertSame(1, preg_match('/CREATE TABLE tokens \((.*?)\) ENGINE=InnoDB;/s', $sql, $table));

        self::assertMatchesRegularExpression('/^\s*KEY idx_scope_issued \(scope, issued_at\),?$/m', $table[1]);
        self::assertMatchesRegularExpression('/^\s*KEY idx_issued_at \(issued_at\),?$/m', $table[1]);
    }
}
