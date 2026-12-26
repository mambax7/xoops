<?php
/**
 * Extended User Profile
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             profile
 * @since               2.3.0
 * @author              Jan Pedersen
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 */

use Xmf\Module\Admin;
use Xmf\Permissions\CapabilityDefinition;
use Xmf\Permissions\PermissionPage;
use Xmf\Permissions\PermissionSection;
use Xmf\Request;

include_once __DIR__ . '/admin_header.php';
require_once dirname(__DIR__) . '/include/functions.php';

if ('visibility' === Request::getCmd('op', '', 'GET')) {
    header('Location: visibility.php');
    exit;
}

/** @var XoopsMemberHandler $member_handler */
$member_handler = xoops_getHandler('member');
$groups         = $member_handler->getGroupList();
unset($groups[XOOPS_GROUP_ANONYMOUS]);

$searchable_types = ['textbox', 'select', 'radio', 'yesno', 'date', 'datetime', 'timezone', 'language'];
$editable         = [];
$searchable       = [];
$profile_handler  = xoops_getModuleHandler('profile');
foreach ($profile_handler->loadFields() as $field) {
    $field_id = (int) $field->getVar('field_id');
    $title    = html_entity_decode(strip_tags(profile_resolveLang((string) $field->getVar('field_title', 'n'))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($field->getVar('field_edit')) {
        $editable[$field_id] = $title;
    }
    if (in_array($field->getVar('field_type'), $searchable_types, true)) {
        $searchable[$field_id] = $title;
    }
}

// Every permission on one page, saved with one click. The rows are the same
// group_permission entries the old three forms wrote. Guests have no profile
// to edit, so that section stays closed to them, as before.
$page = new PermissionPage((int) $GLOBALS['xoopsModule']->getVar('mid'), [
    new PermissionSection(
        'edit',
        _PROFILE_AM_PROF_EDITABLE,
        [new CapabilityDefinition('profile_edit', _PROFILE_AM_PROF_EDITABLE)],
        $editable,
        excludedGroups: [XOOPS_GROUP_ANONYMOUS],
    ),
    new PermissionSection(
        'search',
        _PROFILE_AM_PROF_SEARCH,
        [new CapabilityDefinition('profile_search', _PROFILE_AM_PROF_SEARCH)],
        $searchable,
    ),
    new PermissionSection(
        'access',
        _PROFILE_AM_PROF_ACCESS,
        [new CapabilityDefinition('profile_access', _PROFILE_AM_PROF_ACCESS)],
        $groups,
        trim(html_entity_decode(strip_tags(str_replace('</li>', ' ', _PROFILE_AM_PROF_ACCESS_DESC)), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
    ),
]);
$page->handle();

$moduleWorkspace->header();
$indexAdmin = Admin::getInstance();
$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
echo '<p><a href="visibility.php">' . _PROFILE_AM_PROF_VISIBLE . '</a></p>';
echo $page->render();
include_once __DIR__ . '/admin_footer.php';
