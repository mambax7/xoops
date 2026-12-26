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
    '_PROFILE_MI_HELP' => 'Help',
    '_PROFILE_MI_ADD' => 'Add',
    '_PROFILE_MI_ORDER' => 'Change order',
    '_PROFILE_MI_OPTIONS' => 'Edit options',
    '_PROFILE_MI_INACTIVE' => '{count} accounts are not active',
    '_PROFILE_MI_JOINED' => 'Joined',
    '_PROFILE_MI_LAST_LOGIN' => 'Last sign-in',
    '_PROFILE_MI_ACTIVE' => 'Active',
    '_PROFILE_MI_NOT_ACTIVE' => 'Not active',
    '_PROFILE_MI_NEVER' => 'Never',
] as $name => $text) {
    defined($name) || define($name, $text);
}

$workspaceModule = \Xmf\Module\Helper::getHelper('profile')->getModule();

return ['pages' => [
    'home'        => ['label' => _PROFILE_MI_HOME, 'url' => 'index.php', 'kind' => 'home', 'icon' => 'house'],
    'user'        => ['label' => _PROFILE_MI_USERS, 'url' => 'user.php', 'kind' => 'list', 'icon' => 'users'],
    'category'    => ['label' => _PROFILE_MI_CATEGORIES, 'url' => 'category.php', 'kind' => 'list', 'icon' => 'folder'],
    'field'       => ['label' => _PROFILE_MI_FIELDS, 'url' => 'field.php', 'kind' => 'list', 'icon' => 'list'],
    'step'        => ['label' => _PROFILE_MI_STEPS, 'url' => 'step.php', 'kind' => 'list', 'icon' => 'shoe-prints'],
    'permissions' => ['label' => _PROFILE_MI_PERMISSIONS, 'url' => 'permissions.php', 'kind' => 'tools', 'icon' => 'key'],
    'tools'       => ModuleWorkspace::toolsPage(),
    'about'       => ['label' => _PROFILE_MI_ABOUT, 'url' => 'about.php', 'kind' => 'tools', 'icon' => 'circle-info'],
    'help'        => ['label' => _PROFILE_MI_HELP, 'url' => Workspace::helpUrl($workspaceModule), 'kind' => 'tools', 'icon' => 'circle-question'],
]];
