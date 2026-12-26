<?php

declare(strict_types=1);

namespace packages;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * packages/pdf-fonts/install.php in the repository and as the copy that a release brings.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
final class PdfFontsInstallTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/xoops-fonts-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->root);
    }

    /** @return array<string, array{0: string, 1: string}> folder of the script, vendor folder */
    public static function layouts(): array
    {
        return [
            'repository'                => ['packages/pdf-fonts', 'htdocs/xoops_lib/vendor'],
            'site'                      => ['xoops_lib/pdf-fonts', 'xoops_lib/vendor'],
            'site with an unusual name' => ['packages/pdf-fonts', 'packages/vendor'],
        ];
    }

    #[Test]
    #[DataProvider('layouts')]
    public function theFontsAreCopied(string $script, string $vendor): void
    {
        $this->layout($script);
        mkdir("$this->root/$vendor/tecnickcom/tc-lib-pdf-font", 0777, true);

        [$status, $output] = $this->runScript($script);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('Copied 1 PDF font files.', $output);
        self::assertStringEqualsFile("$this->root/$vendor/tecnickcom/tc-lib-pdf-font/target/fonts/core/test.json", '{}');
    }

    #[Test]
    public function aSiteMayDoWithoutThePackageButARepositoryMayNot(): void
    {
        $this->layout('xoops_lib/pdf-fonts');
        self::assertSame(0, $this->runScript('xoops_lib/pdf-fonts')[0]);

        mkdir("$this->root/htdocs/xoops_lib", 0777, true);
        $this->layout('packages/pdf-fonts');
        self::assertSame(1, $this->runScript('packages/pdf-fonts')[0]);
    }

    private function layout(string $script): void
    {
        mkdir("$this->root/$script/fonts/core", 0777, true);
        copy(dirname(__DIR__, 3) . '/packages/pdf-fonts/install.php', "$this->root/$script/install.php");
        file_put_contents("$this->root/$script/fonts/core/test.json", '{}');
    }

    /** @return array{0: int, 1: string} exit status and output */
    private function runScript(string $script): array
    {
        exec(escapeshellarg(PHP_BINARY) . ' -n ' . escapeshellarg("$this->root/$script/install.php") . ' 2>&1', $lines, $status);

        return [$status, implode("\n", $lines)];
    }
}
