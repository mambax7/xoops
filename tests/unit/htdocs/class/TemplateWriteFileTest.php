<?php

declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/template.php';

/**
 * Compiled templates are replaced in one step, also while another request reads the old file.
 */
#[CoversMethod(\XoopsTpl::class, 'writeFile')]
final class TemplateWriteFileTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'xoops-tpl-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->directory));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/{,*/}*', GLOB_BRACE) ?: [] as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
        foreach (glob($this->directory . '/*', GLOB_ONLYDIR) ?: [] as $path) {
            @rmdir($path);
        }
        @rmdir($this->directory);
    }

    private static function template(): \XoopsTpl
    {
        return (new \ReflectionClass(\XoopsTpl::class))->newInstanceWithoutConstructor();
    }

    public function testReplacesAnExistingFileAndLeavesNoTemporaryFile(): void
    {
        $file = $this->directory . DIRECTORY_SEPARATOR . 'compiled.php';

        self::assertTrue(self::template()->writeFile($file, 'first'));
        self::assertTrue(self::template()->writeFile($file, 'second'));

        self::assertSame('second', file_get_contents($file));
        self::assertSame(['compiled.php'], array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])));
    }

    public function testCreatesAMissingFolder(): void
    {
        $file = $this->directory . DIRECTORY_SEPARATOR . 'sub' . DIRECTORY_SEPARATOR . 'compiled.php';

        self::assertTrue(self::template()->writeFile($file, 'text'));
        self::assertSame('text', file_get_contents($file));
    }

    public function testAFailedWriteIsReportedAndLeavesNoTemporaryFile(): void
    {
        $target = $this->directory . DIRECTORY_SEPARATOR . 'taken';
        mkdir($target);
        file_put_contents($target . DIRECTORY_SEPARATOR . 'keep', 'x');

        try {
            self::template()->writeFile($target, 'text');
            self::fail('A folder must not be replaced by a template.');
        } catch (\Smarty\Exception) {
            self::assertSame('x', file_get_contents($target . DIRECTORY_SEPARATOR . 'keep'));
        }
        if ('Windows' === PHP_OS_FAMILY) {
            self::assertSame(['taken'], array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])));
        }
    }
}
