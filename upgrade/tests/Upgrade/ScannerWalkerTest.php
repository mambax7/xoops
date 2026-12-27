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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use SplFileInfo;
use Xoops\Upgrade\ScannerProcess;
use Xoops\Upgrade\ScannerWalker;
use Xoops\Upgrade\Smarty5ScannerOutput;

/**
 * Which files the check of the templates looks at.
 *
 * @category  Xoops\Upgrade\Tests
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(ScannerWalker::class)]
final class ScannerWalkerTest extends TestCase
{
    private string $root = '';

    /** @var list<string> */
    private array $made = [];

    protected function setUp(): void
    {
        $this->root = str_replace('\\', '/', dirname(__DIR__)) . '/tmp/work/' . uniqid('walk_', true);
        foreach (
            [
                'news/xoops_version.php', 'news/templates/news.tpl', 'news/templates/blocks/top.html', 'news/images/logo.png',
                'news/templates/empty.tpl', 'news/templates/UPPER.TPL', 'news/vendor/lib/demo.tpl', 'news/caches/smarty_compile/c.tpl', 'news/caches/keep.tpl',
                'backup/news/xoops_version.php', 'backup/news/templates/news.tpl', 'loose.tpl',
            ] as $file
        ) {
            $folder = '';
            foreach (explode('/', dirname($file)) as $part) {
                $folder .= '/' . $part;
                if (!is_dir($this->root . $folder)) {
                    mkdir($this->root . $folder, 0777, true);
                    $this->made[] = $this->root . $folder;
                }
            }
            file_put_contents($this->root . '/' . $file, str_contains($file, 'empty') ? '' : 'x');
            $this->made[] = $this->root . '/' . $file;
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse(array_unique($this->made)) as $path) {
            is_dir($path) ? @rmdir($path) : unlink($path);
        }
        @rmdir($this->root . '/.');
        @rmdir($this->root);
    }

    /** @return array{list<string>, list<string>, int} files that were inspected, folders left out, number of checked files */
    private function scan(bool $modules): array
    {
        $process = new class extends ScannerProcess {
            /** @var list<string> */
            public array $seen = [];

            public function inspectFile(SplFileInfo $fileInfo)
            {
                $this->seen[] = str_replace('\\', '/', $fileInfo->getPathname());
            }
        };
        $output  = new Smarty5ScannerOutput();
        $walker  = new ScannerWalker($process, $output);
        $leftOut = [];
        $modules ? $leftOut = $walker->addModules($this->root) : $walker->addDirectory($this->root);
        $walker->addExtension('tpl');
        $walker->addExtension('html');
        $walker->runScan();
        $seen = array_map(fn (string $path): string => substr($path, strlen($this->root) + 1), $process->seen);
        sort($seen);

        return [$seen, $leftOut, $output->getCount('checked')];
    }

    #[Test]
    public function aDirectoryIsScannedWithoutSkippedFoldersAndOtherFiles(): void
    {
        [$seen, , $checked] = $this->scan(false);

        self::assertSame(['backup/news/templates/news.tpl', 'loose.tpl', 'news/caches/keep.tpl', 'news/templates/blocks/top.html', 'news/templates/news.tpl'], $seen);
        self::assertSame(6, $checked, 'an empty template counts as checked');
    }

    #[Test]
    public function onlyModulesAreScannedInTheFolderOfTheModules(): void
    {
        [$seen, $leftOut] = $this->scan(true);

        self::assertSame(['news/caches/keep.tpl', 'news/templates/blocks/top.html', 'news/templates/news.tpl'], $seen);
        self::assertSame(['backup'], $leftOut);
    }

    #[Test]
    public function aLinkInTheFolderOfTheModulesIsNotFollowed(): void
    {
        if ('\\' === DIRECTORY_SEPARATOR) {
            self::markTestSkipped('creating a symlink needs a privilege on Windows');
        }
        symlink($this->root . '/backup/news', $this->root . '/linked');
        try {
            [$seen, $leftOut] = $this->scan(true);
        } finally {
            unlink($this->root . '/linked');
        }

        self::assertSame(['backup', 'linked'], $leftOut);
        self::assertSame([], preg_grep('/^linked/', $seen));
    }

    #[Test]
    public function aSecondCheckOfTheSamePageSeesTheSameFiles(): void
    {
        self::assertSame($this->scan(true), $this->scan(true));
    }
}
