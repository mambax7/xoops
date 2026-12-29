<?php
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

xoops_load('gui', 'system');
require_once __DIR__ . '/class/ModernActivity.php';
require_once __DIR__ . '/class/ModernDashboard.php';
require_once __DIR__ . '/class/ModernIcons.php';

/**
 * XOOPS Modern admin theme
 *
 * The start page shows first what needs attention. System and Modules can be opened and
 * closed in the menu, and one search finds pages, settings and content.
 *
 * @copyright   (c) 2000-2026 XOOPS Project (www.xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package     system
 * @subpackage  GUI
 */
class XoopsGuiModern extends XoopsSystemGui
{
    private ?ModernDashboard $dashboard = null;

    /** @var array<string, array|null> by dirname, null for a module that shows nothing */
    private array $widgets = [];

    /**
     * @return bool
     */
    public static function validate()
    {
        return true;
    }

    public function header()
    {
        parent::header();
        $this->loadTexts();
        $this->useSwitches();

        global $xoopsConfig, $xoopsUser, $xoopsModule, $xoTheme;
        $tpl = $this->template;
        $url = XOOPS_ADMINTHEME_URL . '/modern';

        $xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
        $xoTheme->addScript($url . '/js/modern.js?v=' . $this->version('js/modern.js'), ['defer' => 'defer']);
        if (str_ends_with((string) parse_url(\Xmf\Request::getString('REQUEST_URI', '', 'SERVER'), PHP_URL_PATH), '/modules/system/help.php')) {
            $xoTheme->addScript($url . '/js/help.js?v=' . $this->version('js/help.js'), ['defer' => 'defer']);
        }
        // base: layout and colors, colors: one color for each kind of content, xoops and fixes: elements of the core, skin: the look of these elements, sizes: the same size everywhere, buttons: one look for all buttons, icons: one set of icons, help: the help pages
        foreach (['base', 'colors', 'xoops', 'fixes', 'skin', 'sizes', 'buttons', 'icons', 'help'] as $file) {
            $xoTheme->addStylesheet($url . "/css/$file.css?v=" . $this->version("css/$file.css"));
        }
        if (is_file(__DIR__ . '/css/site.css')) {
            $xoTheme->addStylesheet($url . '/css/site.css?v=' . $this->version('css/site.css'));
        }

        $path   = (string) parse_url(\Xmf\Request::getString('REQUEST_URI', '', 'SERVER'), PHP_URL_PATH);
        $base   = rtrim((string) parse_url(XOOPS_URL, PHP_URL_PATH), '/');
        $isHome = $path === $base . '/admin.php';

        $tpl->assign([
            'xoops_sitename' => $xoopsConfig['sitename'],
            'xoops_dirname'  => $xoopsModule ? $xoopsModule->getVar('dirname', 'n') : 'system',
            'dark_mode'      => '1' === \Xmf\Request::getString('xoops_dark_mode', '0', 'COOKIE'),
            'm2_home'        => $isHome,
            'm2_uid'         => (int) $xoopsUser->getVar('uid'),
            'm2_user'        => (string) ($xoopsUser->getVar('name', 'n') ?: $xoopsUser->getVar('uname', 'n')),
            'm2_sprite'      => ModernIcons::sprite(),
        ]);

        $tpl->registerPlugin('modifier', 'm2_under_links', [self::class, 'underLinks']);
        $tpl->registerPlugin('modifier', 'm2_has_menu', [self::class, 'hasMenu']);

        $modules = $this->administeredModules();
        $this->buildMenu($tpl, $modules, $path, $base, $isHome);
        if ($isHome) {
            $this->buildStartPage($tpl, $modules);
        }
    }

    /**
     * Puts the name of the module between its line of links (Preferences | Update | ...) and its tabs.
     *
     * The links come from the menu of the core or, with ModuleTools, at the start of the contents.
     *
     * @return array{menu: string, contents: string}
     */
    public static function underLinks(string $head, string $menu, string $contents): array
    {
        $head  = trim($head);
        $parts = ['menu' => $menu, 'contents' => $contents];
        if ('' === $head) {
            return $parts;
        }
        foreach (['menu' => ["<div id='buttontop_mod'>", '</div>'], 'contents' => ['<header class="mt-topbar">', '</header>']] as $part => [$open, $close]) {
            $start = strpos($parts[$part], $open);
            $end   = false === $start ? false : strpos($parts[$part], $close, $start);
            if (false !== $end) {
                $parts[$part] = substr_replace($parts[$part], $head, $end + strlen($close), 0);

                return $parts;
            }
        }
        // a page without the line of links starts with the name
        $parts['' === $menu ? 'contents' : 'menu'] = $head . $parts['' === $menu ? 'contents' : 'menu'];

        return $parts;
    }

    /** Does the page of a module bring its own menu? ModuleAdmin and ModuleTools do. */
    public static function hasMenu(string $contents): bool
    {
        return (bool) preg_match('/id=["\']buttonbar_mod["\']|class=["\'][^"\']*\bmt-(?:tabs|topbar)\b/', $contents);
    }

    /**
     * The menu of the module, for pages that show none.
     *
     * @return list<array{title: string, link: string, active: bool}>
     */
    private function moduleLinks(XoopsModule $module, string $path): array
    {
        $links = [];
        $base  = XOOPS_URL . '/modules/' . $module->getVar('dirname', 'n') . '/';
        foreach ((array) $module->getAdminMenu() as $entry) {
            if (empty($entry['link']) || !isset($entry['title'])) {
                continue;
            }
            $link    = empty($entry['absolute']) ? $base . $entry['link'] : (string) $entry['link'];
            $links[] = [
                'title'  => html_entity_decode((string) $entry['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'link'   => html_entity_decode($link, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'active' => $path === parse_url($link, PHP_URL_PATH),
            ];
        }

        return $links;
    }

    /**
     * Yes/no questions as switches
     */
    private function useSwitches(): void
    {
        $folder = XOOPS_ROOT_PATH . '/class/xoopsform/renderer/';
        // XOOPS before 2.8 has no switches
        if (!is_file($folder . 'XoopsFormRendererLegacySwitch.php')) {
            return;
        }
        require_once $folder . 'XoopsFormRendererInterface.php';
        require_once $folder . 'XoopsFormRenderer.php';
        require_once $folder . 'XoopsFormRendererLegacySwitch.php';
        $forms = XoopsFormRenderer::getInstance();
        // A renderer that a module has chosen stays
        if ('XoopsFormRendererLegacy' === get_class($forms->get())) {
            $forms->set(new XoopsFormRendererLegacySwitch());
        }
    }

    /** A translation may be older than the theme: English fills in what it does not have. */
    private function loadTexts(): void
    {
        $this->xoTheme->addLanguage('main');
        $this->xoTheme->addLanguage('main', 'english');
    }

    /** Changes with the file, so that browsers load a new version at once. */
    private function version(string $file): string
    {
        $path = __DIR__ . '/' . $file;

        return is_file($path) ? dechex((int) filemtime($path)) : '0';
    }

    /**
     * @return list<XoopsModule> active modules with an administration that this user may open, without System
     */
    private function administeredModules(): array
    {
        $criteria = new CriteriaCompo(new Criteria('hasadmin', 1));
        $criteria->add(new Criteria('isactive', 1));
        /** @var XoopsGroupPermHandler $permissions */
        $permissions = xoops_getHandler('groupperm');
        $groups      = $GLOBALS['xoopsUser']->getGroups();

        $modules     = array_filter(
            xoops_getHandler('module')->getObjects($criteria),
            static fn(XoopsModule $module): bool => 'system' !== $module->getVar('dirname', 'n')
                && $permissions->checkRight('module_admin', $module->getVar('mid'), $groups)
        );
        // the handler sorts by weight only
        usort($modules, static fn(XoopsModule $a, XoopsModule $b): int => strnatcasecmp($a->getVar('name', 'n'), $b->getVar('name', 'n')));

        return $modules;
    }

    /**
     * @param list<XoopsModule> $modules
     */
    private function buildMenu(XoopsTpl $tpl, array $modules, string $path, string $base, bool $isHome): void
    {
        global $xoopsModule;

        $onSystem    = $path === $base . '/modules/system/admin.php';
        $fct         = \Xmf\Request::getCmd('fct', '');
        $op          = \Xmf\Request::getCmd('op', '');
        $settingsFor = $onSystem && 'preferences' === $fct && 'showmod' === $op ? \Xmf\Request::getInt('mod', 0) : 0;
        $title       = $isHome ? _MODERN_START : '';

        // System: always the same few services
        xoops_loadLanguage('menu', 'system');
        $adminmenu = [];
        include __DIR__ . '/menu.php';
        $services = [];
        foreach ($adminmenu as $service) {
            $name       = (string) preg_replace('/^.*fct=/', '', $service['link']);
            $active     = $onSystem && !$settingsFor && $name === $fct;
            $title      = $active ? $service['title'] : $title;
            $services[] = [
                'title'  => $service['title'],
                'link'   => XOOPS_URL . '/modules/system/' . $service['link'],
                'icon'   => ModernIcons::forService($name),
                'active' => $active,
            ];
        }

        // Modules: any number, by name
        $waiting  = $this->dashboard($modules)->waiting(is_object($xoopsModule) ? (string) $xoopsModule->getVar('dirname', 'n') : '', $isHome, $this->widgets(...));
        $menu     = [];
        $endpoint = '';
        foreach ($modules as $module) {
            $dirname = $module->getVar('dirname', 'n');
            $name    = $module->getVar('name', 'n');
            $index   = (string) $module->getInfo('adminindex');
            $active  = $settingsFor ? $settingsFor === (int) $module->getVar('mid') : str_contains($path, "/modules/$dirname/");
            $title   = $active ? $name : $title;
            $menu[]  = [
                'dirname' => $dirname,
                'name'    => $name,
                'link'    => '' !== $index
                    ? XOOPS_URL . "/modules/$dirname/$index"
                    : XOOPS_URL . '/modules/system/admin.php?fct=preferences&op=showmod&mod=' . $module->getVar('mid'),
                'icon'    => ModernIcons::forModule($dirname),
                'letter'  => mb_strtoupper(mb_substr($name, 0, 1)),
                'active'  => $active,
                'waiting' => $waiting[$dirname] ?? 0,
            ];
            // every connected module answers for all of them
            if ('' === $endpoint && is_file(XOOPS_ROOT_PATH . "/modules/$dirname/admin/workspace-tools.php")) {
                $endpoint = XOOPS_URL . "/modules/$dirname/admin/workspace-tools.php?search=1";
            }
        }

        $tpl->assign([
            'm2_services'    => $services,
            'm2_modules'     => $menu,
            'm2_open_system' => $isHome || ($onSystem && !$settingsFor),
            'm2_search'      => $endpoint,
            'm2_title'       => $title,
            'm2_sections'    => $onSystem && 'preferences' === $fct ? $this->preferenceSections() : [],
        ]);

        // the page head of a module
        if (is_object($xoopsModule) && 'system' !== $xoopsModule->getVar('dirname', 'n')) {
            require_once XOOPS_ROOT_PATH . '/modules/system/class/ModuleReleases.php';
            $release = SystemModuleReleases::forModule($xoopsModule);
            $tpl->assign('m2_module', [
                'name'    => $xoopsModule->getVar('name', 'n'),
                'version' => (string) $xoopsModule->getInfo('version'),
                'release' => !empty($release['newer']) ? $release : null,
                'links'   => $xoopsModule->getInfo('system_menu') ? [] : $this->moduleLinks($xoopsModule, $path),
            ]);
        }
    }

    /**
     * @return list<array{title: string, link: string, active: bool}>
     */
    private function preferenceSections(): array
    {
        if ('show' !== \Xmf\Request::getCmd('op', '')) {
            return [];
        }
        xoops_loadLanguage('admin/preferences', 'system');
        $current  = \Xmf\Request::getInt('confcat_id', 0);
        $sections = [];
        foreach (xoops_getHandler('configcategory')->getObjects() as $category) {
            $name       = $category->getVar('confcat_name', 'n');
            $id         = (int) $category->getVar('confcat_id');
            $sections[] = [
                'title'  => defined($name) ? constant($name) : $name,
                'link'   => XOOPS_URL . '/modules/system/admin.php?fct=preferences&op=show&confcat_id=' . $id,
                'active' => $id === $current,
            ];
        }

        return $sections;
    }

    /**
     * @param list<XoopsModule> $modules
     */
    private function buildStartPage(XoopsTpl $tpl, array $modules): void
    {
        global $xoopsDB;
        include_once dirname(__DIR__) . '/ComposerInfo.php';

        $dashboard = $this->dashboard($modules);
        $widgets   = $this->widgets(array_map(static fn(XoopsModule $module): string => (string) $module->getVar('dirname', 'n'), $modules));
        $activity  = new ModernActivity($xoopsDB, $dashboard, $modules, $widgets);
        $tpl->assign([
            'm2_attention' => ModernDashboard::peopleFirst([...$dashboard->attention(), ...$dashboard->attentionOfWidgets($widgets)]),
            'm2_popular'   => $dashboard->popular($widgets),
            'm2_cards'     => $dashboard->cards(),
            'm2_activity'  => $activity->recent(),
            'm2_events'    => $activity->events(),
            'm2_counts'    => $dashboard->counts(),
            'm2_create'    => $dashboard->createLinks(),
            'm2_widgets'   => $widgets,
            'm2_system'    => ModernDashboard::systemInformation($xoopsDB->conn ? mysqli_get_server_info($xoopsDB->conn) : '', $tpl::SMARTY_VERSION),
            'm2_snapshot'  => $this->mayOpenSnapshot($dashboard),
            'm2_framed'    => is_dir(XOOPS_ROOT_PATH . '/class/diagnostics'), // admin.php of 2.8 frames the security notes
        ]);
        ComposerInfo::getComposerInfo($tpl);
    }

    private function mayOpenSnapshot(ModernDashboard $dashboard): bool
    {
        require_once XOOPS_ROOT_PATH . '/modules/system/constants.php';
        if (!defined('XOOPS_SYSTEM_SNAPSHOT')) {
            return false; // XOOPS 2.7 has no Support Snapshot
        }
        $active = xoops_getModuleOption('active_snapshot', 'system');

        return (false === $active || (bool) $active) && $dashboard->isAllowed(XOOPS_SYSTEM_SNAPSHOT);
    }

    /**
     * @param list<XoopsModule> $modules
     */
    private function dashboard(array $modules): ModernDashboard
    {
        return $this->dashboard ??= new ModernDashboard($GLOBALS['xoopsDB'], $modules);
    }

    /**
     * @param list<string> $dirnames modules of this administrator: the others stay out
     *
     * @return array<string, array> what the modules show with their class ModernThemeWidget
     */
    private function widgets(array $dirnames): array
    {
        require_once __DIR__ . '/class/WidgetLoader.php';

        // The menu and the start page need them on the same page: each widget is asked once.
        $missing = array_values(array_diff($dirnames, array_keys($this->widgets)));
        if ([] !== $missing) {
            $this->widgets = array_replace($this->widgets, array_fill_keys($missing, null), (new ModernThemeWidgetLoader())->loadWidgets($missing));
        }
        $widgets = array_filter(array_intersect_key($this->widgets, array_flip($dirnames)));
        uasort($widgets, static fn(array $a, array $b): int => $a['priority'] <=> $b['priority']);

        return $widgets;
    }
}
