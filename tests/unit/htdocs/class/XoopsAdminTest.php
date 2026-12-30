<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopskernel.php';
require_once XOOPS_ROOT_PATH . '/class/xoops.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsadmin.php';
require_once XOOPS_ROOT_PATH . '/kernel/module.php';

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(XoopsAdmin::class)]
final class XoopsAdminTest extends TestCase
{
    /** @param list<array<string, string>> $menu */
    private function module(array $menu, string $help = '', string $dirname = 'no_such_module'): XoopsModule
    {
        $module = $this->createStub(XoopsModule::class);
        $values = ['dirname' => $dirname, 'name' => 'Tool Shed', 'mid' => 13];
        $module->method('getVar')->willReturnCallback(static fn(string $key): mixed => $values[$key] ?? null);
        $module->method('getAdminMenu')->willReturn($menu);
        $module->method('getInfo')->willReturnMap([['help', $help]]);

        return $module;
    }

    #[Test]
    public function theTabsComeFromTheMenuOfTheModule(): void
    {
        $pages = XoopsAdmin::pages($this->module([
            ['title' => 'Overview', 'link' => 'admin/index.php'],
            ['title' => 'Categories', 'link' => 'admin/categories.php'],
            ['title' => 'Tools', 'link' => 'admin/tools.php', 'symbol' => 'hammer'],
            ['title' => 'Permissions', 'link' => 'admin/permissions.php'],
            ['title' => 'About', 'link' => 'admin/about.php'],
        ], 'page=help'));

        $this->assertSame(['home', 'categories', 'tools', 'permissions', 'about', 'help'], array_keys($pages));
        $this->assertSame(['label' => 'Overview', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'], $pages['home']);
        $this->assertSame(['label' => 'Tools', 'url' => 'tools.php', 'kind' => 'list', 'icon' => 'hammer'], $pages['tools']);
        $this->assertSame('settings', $pages['permissions']['kind']);
        $this->assertSame('circle-info', $pages['about']['icon']);
        $this->assertStringContainsString('/modules/system/help.php?mid=13', $pages['help']['url']);
    }

    #[Test]
    public function aModuleWithoutMenuAndHelpStillHasItsStartPage(): void
    {
        $this->assertSame(
            ['home' => ['label' => 'Tool Shed', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house']],
            XoopsAdmin::pages($this->module([])),
        );
    }

    #[Test]
    public function linksOutsideOfTheAdministrationAndASecondLinkToAScriptAreKept(): void
    {
        $pages = XoopsAdmin::pages($this->module([
            ['title' => 'Articles', 'link' => 'admin/article.php'],
            ['title' => 'New &amp; <b>open</b>', 'link' => 'admin/article.php?op=new'],
            ['title' => 'Site', 'link' => 'list.php'],
            ['title' => 'Without a link'],
        ]));

        $this->assertSame(['home', 'article', 'article.php?op=new', 'list'], array_keys($pages));
        $this->assertSame('New & open', $pages['article.php?op=new']['label']);
        $this->assertSame('../list.php', $pages['list']['url']);
    }

    #[Test]
    public function aModuleWithItsOwnTabsGetsHelpWhenItIsMissing(): void
    {
        $dirname = 'own_tabs_' . bin2hex(random_bytes(4));
        $folder  = XOOPS_ROOT_PATH . '/modules/' . $dirname;
        mkdir($folder . '/admin', 0777, true);
        try {
            $own = ['home' => ['label' => 'Start', 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house']];
            file_put_contents($folder . '/admin/workspace.php', '<?php return ' . var_export(['pages' => $own], true) . ';');

            $this->assertSame($own, XoopsAdmin::pages($this->module([], '', $dirname)));
            $this->assertSame(['home', 'help'], array_keys(XoopsAdmin::pages($this->module([], 'page=help', $dirname))));

            $own['help'] = ['label' => 'Manual', 'url' => 'manual.php', 'kind' => 'tools', 'icon' => 'book'];
            file_put_contents($folder . '/admin/workspace.php', '<?php return ' . var_export(['pages' => $own], true) . ';');
            $this->assertSame($own, XoopsAdmin::pages($this->module([], 'page=help', $dirname)));
        } finally {
            unlink($folder . '/admin/workspace.php');
            rmdir($folder . '/admin');
            rmdir($folder);
        }
    }

    #[Test]
    public function theTabThatNamesMoreOfTheAddressIsMarked(): void
    {
        $pages = [
            'home'                => ['url' => 'index.php'],
            'article'             => ['url' => 'article.php'],
            'article.php?op=new'  => ['url' => 'article.php?op=new'],
            'own key'             => ['url' => 'report.php?kind=late'],
            'report.php?code=01'  => ['url' => 'report.php?code=01'],
            'report.php?code=1'   => ['url' => 'report.php?code=1'],
            'site'                => ['url' => '../list.php'],
        ];

        $this->assertSame('home', XoopsAdmin::tabOf($pages, 'index.php', []));
        $this->assertSame('article', XoopsAdmin::tabOf($pages, 'article.php', ['op' => 'edit', 'id' => '42']));
        $this->assertSame('article.php?op=new', XoopsAdmin::tabOf($pages, 'article.php', ['id' => '42', 'op' => 'new']));
        $this->assertSame('own key', XoopsAdmin::tabOf($pages, 'report.php', ['kind' => 'late', 'start' => '20']));
        $this->assertSame('report.php?code=1', XoopsAdmin::tabOf($pages, 'report.php', ['code' => '1']));
        $this->assertNull(XoopsAdmin::tabOf($pages, 'report.php', ['kind' => ['late']]));
        $this->assertNull(XoopsAdmin::tabOf($pages, 'list.php', []));
    }

    #[Test]
    public function nobodyGetsInWithoutTheRightToAdminister(): void
    {
        $before = [$GLOBALS['xoopsModule'] ?? null, $GLOBALS['xoopsUser'] ?? null];
        $GLOBALS['xoopsModule'] = $this->module([]);
        $GLOBALS['xoopsUser']   = $this->createStub(XoopsUser::class);
        try {
            $this->expectException(LogicException::class);
            new Xoops()->admin();
        } finally {
            [$GLOBALS['xoopsModule'], $GLOBALS['xoopsUser']] = $before;
        }
    }
}
