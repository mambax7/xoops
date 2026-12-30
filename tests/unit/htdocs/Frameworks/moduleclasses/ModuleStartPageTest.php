<?php

declare(strict_types=1);

namespace frameworksmoduleclasses;

use InvalidArgumentException;
use ModuleHealth;
use ModuleStartPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The start page that XOOPS makes from the reports of a module.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(ModuleStartPage::class)]
#[CoversClass(ModuleHealth::class)]
final class ModuleStartPageTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once XOOPS_ROOT_PATH . '/Frameworks/moduleclasses/moduleadmin/language/english/main.php';
        require_once XOOPS_ROOT_PATH . '/Frameworks/moduleclasses/moduleadmin/ModuleHealth.php';
        require_once XOOPS_ROOT_PATH . '/Frameworks/moduleclasses/moduleadmin/ModuleStartPage.php';
        require_once XOOPS_ROOT_PATH . '/kernel/module.php';
    }

    #[Test]
    public function linesWithOneNumberBecomeKeyNumbers(): void
    {
        $this->assertSame(
            [
                ['label' => 'Categories', 'number' => 6],
                ['label' => 'Files', 'number' => 12],
                ['label' => 'Broken files', 'number' => 0],
            ],
            ModuleStartPage::numbers([
                'There are <b>6</b> Categories in the database',
                'There are <b>12</b> Files in the database',
                'There are <span style="color: red">0</span> Broken files in the database',
            ]),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function otherLines(): iterable
    {
        yield 'no number' => ['Welcome to the administration'];
        yield 'two numbers' => ['12 of 30 files are online'];
        yield 'version' => ['This is version 1.2.3'];
        yield 'date' => ['Last import: 2026-12-30'];
        yield 'size' => ['The files need 35 MB'];
        yield 'form' => ['Delete older than 30 days <input type="submit">'];
    }

    #[Test]
    #[DataProvider('otherLines')]
    public function otherLinesStayAsTheModuleWroteThem(string $line): void
    {
        $this->assertSame([], ModuleStartPage::numbers([$line]));
    }

    #[Test]
    public function whatWaitsNeedsAttentionAndNothingIsLost(): void
    {
        $page = $this->page()->build(
            [['title' => 'Statistics']],
            [
                ['label' => 'Statistics', 'line' => 'Articles: 40'],
                ['label' => 'Statistics', 'line' => '<a href="article.php?op=new">Articles waiting for approval: 3</a>'],
                ['label' => 'Statistics', 'line' => 'Please read the manual'],
            ],
            ["<span style='color : green;'><img src='x/1.png' >PHP 8.4</span>", "<img src='x/0.png' class='health-critical' >XOOPS is too old"],
        );

        $this->assertSame([['label' => 'Articles waiting for approval: 3', 'url' => 'article.php?op=new']], $page['attention']);
        $this->assertSame(['Articles' => 40, 'Articles waiting for approval' => 3], $page['numbers']);
        $this->assertNull($page['activity']);
        $this->assertStringContainsString('Please read the manual', $page['rest']);
        $this->assertMatchesRegularExpression('/Critical:.*XOOPS is too old.*PHP 8\.4/s', $page['health']);
        $this->assertStringNotContainsString('.png', $page['health']);
    }

    #[Test]
    public function whatWaitsIsFoundInEveryLine(): void
    {
        $lines = array_map(static fn(int $i): array => ['label' => 'Box', 'line' => chr(64 + $i) . "lpha list: $i"], range(1, 9));
        $lines[] = ['label' => 'Box', 'line' => 'Reviews waiting: 3'];
        $lines[] = ['label' => 'Box', 'line' => 'There are 2 Files to be validated'];
        $page = $this->page()->build([['title' => 'Box']], $lines, []);

        $this->assertCount(9, $page['numbers']);
        $this->assertSame(['Reviews waiting: 3', 'Files: 2'], array_column($page['attention'] ?? [], 'label'));
        $this->assertStringContainsString('Reviews waiting: 3', $page['rest']);
    }

    #[Test]
    public function theMostSeriousLineComesFirstAndTextIsEscaped(): void
    {
        $html = new ModuleHealth()->ok('Folder <b>ready</b>')->off('Payment')->critical('Nobody can pay')->warning('E-mail is off')->render();

        $this->assertStringContainsString('Folder &lt;b&gt;ready', $html);
        $this->assertMatchesRegularExpression('/Critical:.*Nobody can pay.*Warning:.*E-mail is off.*Folder.*Payment/s', $html);
        $this->assertSame('', new ModuleHealth()->render());

        $this->assertSame(ModuleHealth::icon(ModuleHealth::OFF), ModuleHealth::icon('" onload="alert(1)'));

        $this->expectException(InvalidArgumentException::class);
        new ModuleHealth()->add('great', 'x');
    }

    #[Test]
    public function aDayWrittenAsANumberIsUnderstood(): void
    {
        $this->assertSame('2026-12-30', date('Y-m-d', ModuleStartPage::moment(20261230)));
        $this->assertSame(1798636000, ModuleStartPage::moment(1798636000));
        $this->assertSame(20261399, ModuleStartPage::moment(20261399));
    }

    private function page(): ModuleStartPage
    {
        $module = $this->createStub(\XoopsModule::class);
        $module->method('getInfo')->willReturn(false);

        return new ModuleStartPage($this->createStub(\XoopsDatabase::class), $module, []);
    }
}
