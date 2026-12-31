<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/modules/system/class/HelpPage.php';

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(SystemHelpPage::class)]
final class HelpPageTest extends TestCase
{
    private const HEADER = '<header class="hero">Shop</header>';

    public function testEveryPartGetsACardAndAnEntryInTheContents(): void
    {
        $html = SystemHelpPage::render(
            '<div id="help-template"><h1>Help: Shop</h1><p>Größe &amp; more</p><h4>One</h4><p>a</p><ol><li>b</li></ol><h4 id="own">Two</h4><h5>Inside</h5><h4>Three</h4>c</div>',
            self::HEADER,
            'Contents',
        );

        self::assertStringStartsWith(self::HEADER, $html);
        self::assertStringNotContainsString('<h1>', $html);
        self::assertStringContainsString('<p>Größe &amp; more</p><nav class="toc" aria-label="Contents"><a href="#part-1">One</a><a href="#own">Two</a><a href="#part-3">Three</a></nav>', $html);
        self::assertStringContainsString('<section class="card"><h4 id="part-1">One</h4><p>a</p><ol class="steps"><li>b</li></ol></section>', $html);
        self::assertStringContainsString('<section class="card"><h4 id="own">Two</h4><h5>Inside</h5></section>', $html);
        self::assertStringContainsString('<section class="card"><h4 id="part-3">Three</h4>c</section></div>', $html);
    }

    /** @return array<string, array{string}> */
    public static function ownDesigns(): array
    {
        return ['header' => ['<div class="hero">x</div><h2>A</h2>'], 'cards' => ['<section class="card"><h2>A</h2></section>'], 'contents' => ['<div class="toc"></div><h2>A</h2>']];
    }

    #[DataProvider('ownDesigns')]
    public function testAPageWithItsOwnDesignStaysAsItIs(string $html): void
    {
        self::assertSame($html, SystemHelpPage::render($html, self::HEADER, 'Contents'));
    }

    public function testAPageOfTheSystemKeepsItsHeadingAndShortPagesHaveNoContents(): void
    {
        self::assertSame(
            '<h1>Help: Banners</h1><section class="card"><h4 id="part-1">Description</h4><p>a</p></section>',
            SystemHelpPage::render('<h1>Help: Banners</h1><h4>Description</h4><p>a</p>', '', 'Contents'),
        );
        self::assertSame('', SystemHelpPage::render('', '', 'Contents'));
    }

    public function testNumbersAndNamesOfTheAuthorStay(): void
    {
        $html = SystemHelpPage::render('<h2 id="part-2">A</h2><ol reversed><li>x</li></ol><h2>B</h2><ol><li value="5">x</li></ol><h2>C</h2>', '', 'Contents');

        self::assertStringNotContainsString('steps', $html);
        self::assertStringContainsString('<a href="#part-2">A</a><a href="#part-3">B</a><a href="#part-4">C</a>', $html);
    }

    public function testTheHeaderSaysWhatTheModuleIsAndWhatItNeeds(): void
    {
        require_once XOOPS_ROOT_PATH . '/kernel/module.php';
        defined('_AM_SYSTEM_HELP_VERSION') || define('_AM_SYSTEM_HELP_VERSION', 'Version %s');
        defined('_AM_SYSTEM_HELP_OPEN') || define('_AM_SYSTEM_HELP_OPEN', 'Open the module');
        $info   = ['version' => '1.2.0', 'module_status' => 'Beta', 'min_xoops' => '2.8.0', 'min_php' => '8.4', 'description' => 'Tools &amp; <b>more</b>', 'adminindex' => 'admin/index.php'];
        $module = self::createStub(XoopsModule::class);
        $module->method('getInfo')->willReturnCallback(static fn (string $key): string|false => $info[$key] ?? false);
        $module->method('getVar')->willReturnCallback(static fn (string $key): string => ['name' => 'Shop <1>', 'dirname' => 'shop'][$key]);

        $html = SystemHelpPage::moduleHeader($module);

        self::assertStringContainsString('<h1>Shop &lt;1&gt;</h1><p>Tools &amp; more</p>', $html);
        self::assertStringContainsString('<span class="badge">Version 1.2.0 Beta</span><span class="badge">XOOPS 2.8.0+</span><span class="badge">PHP 8.4+</span>', $html);
        self::assertStringContainsString('/modules/shop/admin/index.php">', $html);
    }
}
