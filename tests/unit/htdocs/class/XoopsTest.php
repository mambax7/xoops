<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopskernel.php';
require_once XOOPS_ROOT_PATH . '/class/xoops.php';

#[CoversClass(Xoops::class)]
final class XoopsTest extends TestCase
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = $GLOBALS['xoops'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['xoops'] = $this->before;
    }

    #[Test]
    public function itIsTheObjectOfThePage(): void
    {
        $GLOBALS['xoops'] = new Xoops();

        $this->assertSame($GLOBALS['xoops'], Xoops::getInstance());
    }

    #[Test]
    public function aScriptWithoutCommonPhpGetsOneToo(): void
    {
        $GLOBALS['xoops'] = null;

        $this->assertSame(Xoops::getInstance(), $GLOBALS['xoops']);
    }

    #[Test]
    public function modulesFindTheirPathsAndUrlsAsBefore(): void
    {
        $old = new xos_kernel_Xoops2();
        $new = new Xoops();

        $this->assertInstanceOf(xos_kernel_Xoops2::class, $new);
        foreach (['modules/news/index.php', 'Frameworks/art', 'www/favicon.ico', 'index.php'] as $path) {
            $this->assertSame($old->path($path), $new->path($path));
            $this->assertSame($old->url($path), $new->url($path));
        }
        $this->assertSame($old->buildUrl('a.php?b=1', ['c' => 2]), $new->buildUrl('a.php?b=1', ['c' => 2]));
    }

    #[Test]
    public function thereIsNoFooterWithoutAHeader(): void
    {
        $this->expectException(LogicException::class);

        (new Xoops())->footer();
    }
}
