<?php
/**
 * Contents of the source archive generated from the release tree.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   Tests
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SourceArchiveTest extends TestCase
{
    public function testHeadShipsTheCompleteSourcePackage(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'xoops-dist-');
        self::assertNotFalse($file);
        try {
            $this->git('archive', '--format=zip', '-0', '--output=' . $file, 'HEAD');
            $zip = new ZipArchive();
            self::assertTrue($zip->open($file, ZipArchive::RDONLY));
            try {
                $paths = [];
                for ($i = 0; $i < $zip->numFiles; ++$i) {
                    $paths[] = $zip->getNameIndex($i);
                }
            } finally {
                $zip->close();
            }
        } finally {
            unlink($file);
        }

        $top = [];
        $directories = [];
        $parents = [];
        $forbidden = [];
        foreach ($paths as $path) {
            $name = rtrim($path, '/');
            if (!str_contains($name, '/')) {
                $top[] = $path;
            }
            if (str_ends_with($path, '/')) {
                $directories[] = $name;
            }
            $parents[dirname($name)] = true;
            if (preg_match('~(?:^|/)(?:tests|tools|\.github|\.githooks)(?:/|$)~', $name)) {
                $forbidden[] = $path;
            }
        }

        $docs = explode("\0", rtrim($this->git('ls-tree', '-rz', '--name-only', 'HEAD', '--', 'docs'), "\0"));
        self::assertEqualsCanonicalizing(['CHANGELOG.md', 'LICENSE', 'README.md', 'composer.dist.json', 'composer.dist.lock', 'docs/', 'extras/', 'htdocs/', 'packages/', 'upgrade/'], $top);
        self::assertSame([], array_values(array_diff($directories, array_keys($parents))), 'Empty directories');
        self::assertSame([], array_values(array_diff($docs, $paths)), 'Missing documentation');
        self::assertSame([], $forbidden, 'Development paths');
    }

    private function git(string ...$args): string
    {
        $process = proc_open(['git', ...$args], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertSame(0, proc_close($process), $output);

        return $output;
    }
}
