<?php

use Xmf\Module\Helper;
use Xoops\ModuleTools\Admin\Workspace;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

// Pages of the module: the tabs, and the search in all modules, which loads this file alone and from inside a method.
return (static function (): array {
    $dirname = basename(dirname(__DIR__));
    $module  = Helper::getHelper($dirname)->getModule();
    // reading the manifest also loads the language file of the module from xoops_lib
    $module->getInfo('adminmenu');
    foreach ([
        '_MI_PROTECTOR_HELP'           => 'Help',
        '_MI_PROTECTOR_HOME_UNPATCHED' => 'Protector does not check requests early enough: see Security Advisory',
        '_MI_PROTECTOR_HOME_DAY'       => 'Log entries, last 24 hours',
        '_MI_PROTECTOR_HOME_WEEK'      => 'Log entries, last 7 days',
        '_MI_PROTECTOR_HOME_BLOCKED'   => 'Blocked IP addresses',
    ] as $constant => $text) {
        // new texts; a language pack may define them first
        defined($constant) || define($constant, $text);
    }
    $text = static fn (string $key): string => constant('_MI_' . strtoupper($dirname) . '_' . $key);

    return ['pages' => [
        'home'           => ['label' => $text('ADMINHOME'), 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'],
        'center'         => ['label' => $text('ADMININDEX'), 'url' => 'center.php?page=center', 'kind' => 'list', 'icon' => 'shield-halved'],
        'stats'          => ['label' => $text('ADMINSTATS'), 'url' => 'stats.php', 'kind' => 'tools', 'icon' => 'chart-column'],
        'advisory'       => ['label' => $text('ADVISORY'), 'url' => 'advisory.php', 'kind' => 'tools', 'icon' => 'clipboard-check'],
        'prefix_manager' => ['label' => $text('PREFIXMANAGER'), 'url' => 'prefix_manager.php', 'kind' => 'tools', 'icon' => 'database'],
        'about'          => ['label' => $text('ADMINABOUT'), 'url' => 'about.php', 'kind' => 'tools', 'icon' => 'circle-info'],
        'help'           => ['label' => _MI_PROTECTOR_HELP, 'url' => Workspace::helpUrl($module), 'kind' => 'tools', 'icon' => 'circle-question'],
    ]];
})();
