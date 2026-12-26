<?php

declare(strict_types=1);

/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

/**
 * Pages of the admin workspace.
 *
 * @copyright 2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

use Xoops\ModuleTools\Admin\ModuleWorkspace;
use Xoops\ModuleTools\Admin\Workspace;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

// New texts; a language pack may define them first.
foreach ([
    '_MI_PM_HELP'       => 'Help',
    '_MI_PM_MESSAGES'   => 'Messages',
    '_MI_PM_UNREAD'     => 'Unread',
    '_MI_PM_SAVED'      => 'Saved',
    '_MI_PM_THIS_WEEK'  => 'Last 7 days',
] as $name => $text) {
    defined($name) || define($name, $text);
}

$workspaceModule = \Xmf\Module\Helper::getHelper('pm')->getModule();

return ['pages' => [
    'home'  => ['label' => _MI_PM_INDEX, 'url' => 'admin.php', 'kind' => 'home', 'icon' => 'house'],
    'prune' => ['label' => _MI_PM_PRUNE, 'url' => 'prune.php', 'kind' => 'form', 'icon' => 'broom'],
    'tools' => ModuleWorkspace::toolsPage(),
    'about' => ['label' => _MI_PM_ABOUT, 'url' => 'about.php', 'kind' => 'tools', 'icon' => 'circle-info'],
    'help'  => ['label' => _MI_PM_HELP, 'url' => Workspace::helpUrl($workspaceModule), 'kind' => 'tools', 'icon' => 'circle-question'],
]];
