<?php

declare(strict_types=1);

namespace xoopscache;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use XoopsCacheFile;

/**
 * What goes into the file cache comes out unchanged, on every system.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(XoopsCacheFile::class)]
final class XoopsCacheFileRoundTripTest extends TestCase
{
    private string $dir;

    private XoopsCacheFile $engine;

    protected function setUp(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/cache/xoopscache.php';
        require_once XOOPS_ROOT_PATH . '/class/cache/file.php';
        $this->dir = str_replace('\\', '/', sys_get_temp_dir()) . '/xoops-cachert-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $this->engine = new XoopsCacheFile();
        $this->assertTrue($this->engine->init(['path' => $this->dir]));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /** @return iterable<string, array{mixed}> */
    public static function values(): iterable
    {
        yield 'text' => ['one \\ two \\\\ and \\\\\\\\ four'];
        yield 'class name' => [['class' => 'Xoops\\Kernel\\User', 'pattern' => '/^\\d+\\\\$/']];
        yield 'nested' => [['a' => ['b' => ['c' => '\\n is not a new line', 'd' => "a\nnew\r\nline"]]]];
        yield 'text that looks like the format' => [['x' => 'a";s:1:"b\\";', 'y' => 5]];
        yield 'picture' => [['type' => 'image/png', 'data' => implode('', array_map(chr(...), [...range(0, 255), ...range(255, 0)]))]];
        yield 'numbers stay numbers' => [['count' => 3, 'price' => 1.5]];
        yield 'false in a list' => [['no' => false, 'zero' => 0, 'empty' => '']];
        yield 'false' => [false];
    }

    #[Test]
    #[DataProvider('values')]
    public function aValueComesBackUnchanged(mixed $value): void
    {
        $this->assertTrue($this->engine->write('entry', $value, 60));
        $this->assertSame($value, $this->engine->read('entry'));
    }

    /** @return iterable<string, array{mixed}> */
    public static function oldValues(): iterable
    {
        yield 'list' => [['class' => 'Xoops\\Kernel\\User', 'count' => 3, 'Xoops\\Key' => ['a\\b', false]]];
        yield 'text' => ['Xoops\\Kernel\\User'];
    }

    #[Test]
    #[DataProvider('oldValues')]
    public function anEntryWrittenOnWindowsByAnOlderVersionIsStillRead(mixed $value): void
    {
        $this->engine->write('entry', 'x', 60);
        $files = glob($this->dir . '/*entry*');
        $this->assertCount(1, $files);
        file_put_contents($files[0], (time() + 60) . "\r\n" . str_replace('\\', '\\\\\\\\', serialize($value)) . "\r\n");

        $this->assertSame($value, $this->engine->read('entry'));
    }
}
