<?php

declare(strict_types=1);

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

use Xmf\Module\Admin;
use Xmf\Module\Helper;
use Xmf\Request;
use Xoops\Helpers\Utility\HtmlBuilder;
use Xoops\ModuleTools\Admin\ModuleWorkspace;
use Xoops\ModuleTools\Admin\Workspace;

/**
 * The administration of a module, in the look that all modules share. Use it through $xoops:
 *
 *     require dirname(__DIR__, 3) . '/include/cp_header.php'; // refuses everybody who may not come in
 *
 *     $xoops->header();
 *     $xoops->admin()->home(numbers: ['Tools' => 12]);
 *     $xoops->footer();
 *
 * The module also needs the file admin/workspace-tools.php, for the styles, scripts and search of these pages:
 *
 *     require dirname(__DIR__, 3) . '/include/cp_header.php';
 *
 *     $xoops->admin()->endpoint();
 *
 * The tabs come from admin/menu.php of the module, and Help is added when the module has a help page.
 *
 * @category  Kernel
 * @package   Kernel
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsAdmin
{
    /** Pages that most modules have: script => kind of the page, icon of Font Awesome */
    private const array KNOWN = [
        'about'       => ['tools', 'circle-info'],
        'blocks'      => ['tools', 'table-cells-large'],
        'blocksadmin' => ['tools', 'table-cells-large'],
        'categories'  => ['list', 'folder'],
        'category'    => ['list', 'folder'],
        'comments'    => ['list', 'comments'],
        'groupperms'  => ['settings', 'key'],
        'items'       => ['list', 'file-lines'],
        'permissions' => ['settings', 'key'],
    ];

    private readonly ModuleWorkspace $workspace;

    /** @var array<string, array{label: string, url: string, kind: 'home'|'list'|'form'|'settings'|'tools', icon: string}> */
    private readonly array $pages;

    private function __construct(private readonly XoopsModule $module, XoopsUser $user)
    {
        $helper          = Helper::getHelper((string) $module->getVar('dirname', 'n'));
        $this->pages     = self::pages($module);
        $this->workspace = new ModuleWorkspace($helper, $user, $this->pages);
    }

    /**
     * @return self for the module of this page
     *
     * @throws LogicException outside of the administration
     */
    public static function current(): self
    {
        $module = $GLOBALS['xoopsModule'] ?? null;
        $user   = $GLOBALS['xoopsUser'] ?? null;
        if (!$module instanceof XoopsModule || !$user instanceof XoopsUser || !Workspace::canAdminister($module, $user)) {
            throw new LogicException('Load include/cp_header.php first.');
        }

        return new self($module, $user);
    }

    /**
     * @param list<array{label: string, url: string, icon?: string, primary?: bool}> $actions buttons at the top
     * @param bool                                                                  $form    the page is one form
     */
    public function header(array $actions = [], bool $form = false): void
    {
        $script = basename((string) $_SERVER['SCRIPT_NAME']);
        $this->workspace->header($actions, $form, self::tabOf($this->pages, $script, Request::get('GET', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM)));
        $this->workspace->navigation(Admin::getInstance(), $script);
    }

    public function footer(): void
    {
        $this->workspace->footer();
    }

    /**
     * The start page.
     *
     * @param array<string, int>                                       $numbers   three to six numbers, by name
     * @param list<array{label: string, url: string, count?: int}>     $attention what waits for the administrator;
     *                                                                             {count} in the label is the number
     * @param list<array<string, mixed>>|null                          $activity  see ModuleWorkspace::home()
     * @param list<string>|ModuleHealth                                $health    lines about folders and services, as plain text,
     *                                                                             or a ModuleHealth with icons for good and bad news
     */
    public function home(array $numbers = [], array $attention = [], ?array $activity = null, array|ModuleHealth $health = []): void
    {
        if ($this->workspace->modern()) {
            $html = $health instanceof ModuleHealth
                ? $health->render()
                : implode('', array_map(static fn(string $line): string => '<p>' . HtmlBuilder::escape($line) . '</p>', $health));
            $this->workspace->home($attention, $numbers, $activity, $html);

            return;
        }

        // The type 'information' prints a line as it is. The default takes a percent sign for a placeholder.
        $admin = Admin::getInstance();
        $admin->addInfoBox((string) $this->module->getVar('name'));
        foreach ($attention as $entry) {
            $label = str_replace('{count}', (string) ($entry['count'] ?? ''), $entry['label']);
            $admin->addInfoBoxLine('<a href="' . HtmlBuilder::escape($entry['url']) . '">' . HtmlBuilder::escape($label) . '</a>', 'information');
        }
        foreach ($numbers as $label => $number) {
            $admin->addInfoBoxLine(HtmlBuilder::escape($label) . ': ' . $number, 'information');
        }
        foreach ($activity ?? [] as $entry) {
            $about = implode(', ', array_filter([$entry['status'] ?? '', $entry['author'] ?? '', $entry['date'] ?? '']));
            $admin->addInfoBoxLine('<a href="' . HtmlBuilder::escape($entry['url']) . '">' . HtmlBuilder::escape($entry['label']) . '</a> ' . HtmlBuilder::escape($about), 'information');
        }
        foreach ($health instanceof ModuleHealth ? [$health->render()] : array_map(HtmlBuilder::escape(...), $health) as $line) {
            $admin->addInfoBoxLine($line, 'information');
        }
        $admin->displayIndex();
    }

    /** Version, authors, license and changes, from xoops_version.php and the changelog of the module. */
    public function about(): void
    {
        echo Workspace::moduleAbout($this->module);
    }

    /** Styles, scripts and search. The file admin/workspace-tools.php of the module calls it. */
    public function endpoint(): void
    {
        $this->workspace->endpoint();
    }

    /**
     * The tabs of a module: from its admin/workspace.php when it has one, otherwise from its admin/menu.php.
     * An entry of the menu can choose its icon with 'symbol', the name of a solid icon of Font Awesome.
     *
     * @return array<string, array{label: string, url: string, kind: 'home'|'list'|'form'|'settings'|'tools', icon: string}>
     */
    public static function pages(XoopsModule $module): array
    {
        $dirname = (string) $module->getVar('dirname', 'n');
        xoops_loadLanguage('modinfo', $dirname);
        xoops_loadLanguage('admin', 'system');

        $own   = XOOPS_ROOT_PATH . '/modules/' . $dirname . '/admin/workspace.php';
        $pages = is_file($own) ? (require $own)['pages'] : self::pagesOfMenu($module);
        if (!isset($pages['help']) && (string) $module->getInfo('help') !== '') {
            $pages['help'] = ['label' => _AM_SYSTEM_HELP, 'url' => Workspace::helpUrl($module), 'kind' => 'tools', 'icon' => 'circle-question'];
        }

        return $pages;
    }

    /**
     * Which tab belongs to this address? Two tabs can lead to one script, for example article.php and
     * article.php?op=new. Then the tab wins that names more of the address.
     *
     * @param array<string, array{url: string}> $pages  the tabs, see pages()
     * @param string                            $script name of the file, such as article.php
     * @param array<array-key, mixed>           $query  the parameters in the address
     *
     * @return string|null key of the tab, or null when no tab leads to this script
     */
    public static function tabOf(array $pages, string $script, array $query): ?string
    {
        $found = null;
        $most  = -1;
        foreach ($pages as $key => $page) {
            // The administration only: ../list.php is a page of the site.
            if ((string) parse_url($page['url'], PHP_URL_PATH) !== $script) {
                continue;
            }
            parse_str((string) parse_url($page['url'], PHP_URL_QUERY), $named);
            if (count($named) > $most && array_all($named, static fn(mixed $value, int|string $name): bool => ($query[$name] ?? null) === $value)) {
                $found = $key;
                $most  = count($named);
            }
        }

        return $found;
    }

    /** @return array<string, array{label: string, url: string, kind: 'home'|'list'|'form'|'settings'|'tools', icon: string}> */
    private static function pagesOfMenu(XoopsModule $module): array
    {
        $pages = ['home' => ['label' => (string) $module->getVar('name', 'n'), 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house']];
        foreach ($module->getAdminMenu() as $item) {
            $link  = (string) ($item['link'] ?? '');
            $label = html_entity_decode(strip_tags((string) ($item['title'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($link === '') {
                continue;
            }
            $url = str_starts_with($link, 'admin/') ? substr($link, 6) : '../' . $link;
            if ($url === 'index.php') {
                $pages['home']['label'] = $label;
                continue;
            }
            // The key is the name of the script, so that its tab is marked.
            $script        = basename((string) parse_url($url, PHP_URL_PATH), '.php');
            [$kind, $icon] = self::KNOWN[$script] ?? ['list', 'file-lines'];

            $pages[isset($pages[$script]) ? $url : $script] = [
                'label' => $label,
                'url'   => $url,
                'kind'  => $kind,
                'icon'  => (string) ($item['symbol'] ?? $icon),
            ];
        }

        return $pages;
    }
}
