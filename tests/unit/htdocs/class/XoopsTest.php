<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopskernel.php';
require_once XOOPS_ROOT_PATH . '/class/xoops.php';

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(Xoops::class)]
final class XoopsTest extends TestCase
{
    private const array KEYS = ['xoops', 'xoopsUser', 'xoopsDB', 'xoopsModule'];

    /** @var array<string, mixed> */
    private array $before = [];

    private ?string $method;

    protected function setUp(): void
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $GLOBALS)) {
                $this->before[$key] = $GLOBALS[$key];
            }
        }
        $this->method = $_SERVER['REQUEST_METHOD'] ?? null;
    }

    protected function tearDown(): void
    {
        foreach (self::KEYS as $key) {
            unset($GLOBALS[$key]);
            if (array_key_exists($key, $this->before)) {
                $GLOBALS[$key] = $this->before[$key];
            }
        }
        $_SERVER['REQUEST_METHOD'] = $this->method;
        if ($this->method === null) {
            unset($_SERVER['REQUEST_METHOD']);
        }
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

    #[Test]
    public function aPageWithoutAModuleHasNoHelper(): void
    {
        $GLOBALS['xoopsModule'] = null;
        $this->assertFalse((new Xoops())->module());

        unset($GLOBALS['xoopsModule']);
        $this->assertFalse((new Xoops())->module());
    }

    #[Test]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function withoutANameItTakesTheModuleOfThePage(): void
    {
        // Only this process has the function: 'no_such_module' is not active.
        function xoops_isActiveModule(string $dirname): bool
        {
            return $dirname !== 'no_such_module';
        }
        $module = $this->createMock(XoopsModule::class);
        $module->expects($this->once())->method('getVar')->with('dirname', 'n')->willReturn('no_such_module');
        $GLOBALS['xoopsModule'] = $module;

        $this->assertFalse((new Xoops())->module());
    }

    #[Test]
    public function itKnowsTheVisitor(): void
    {
        $GLOBALS['xoopsUser'] = null;
        $this->assertFalse((new Xoops())->user()->isMember());

        $member = $this->createStub(XoopsUser::class);
        $member->method('getVar')->willReturnMap([['uid', 'n', 7], ['uname', 'n', 'Laura']]);
        $GLOBALS['xoopsUser'] = $member;
        $this->assertSame(7, (new Xoops())->user()->id());
        $this->assertSame('Laura', (new Xoops())->user()->name());
    }

    #[Test]
    public function itGivesTheConnectionOfTheSite(): void
    {
        $GLOBALS['xoopsDB'] = $this->createStub(XoopsDatabase::class);

        $this->assertSame($GLOBALS['xoopsDB'], (new Xoops())->db());
    }

    #[Test]
    public function nobodySentAForm(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->assertFalse((new Xoops())->received());
    }
}
