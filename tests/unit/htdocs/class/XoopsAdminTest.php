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
    private function module(array $menu, string $help = ''): XoopsModule
    {
        $module = $this->createStub(XoopsModule::class);
        $values = ['dirname' => 'no_such_module', 'name' => 'Tool Shed', 'mid' => 13];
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
    public function nobodyGetsInWithoutCpHeader(): void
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
