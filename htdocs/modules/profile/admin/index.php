<?php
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
 * @copyright      {@link https://xoops.org/ XOOPS Project}
 * @license        {@link https://www.gnu.org/licenses/gpl-2.0.html GNU GPL 2 or later}
 * @package
 * @since
 * @author         XOOPS Development Team, Raul Recio (AKA UNFOR)
 */

include_once __DIR__ . '/admin_header.php';
$moduleWorkspace->header();

if ($moduleWorkspace->modern()) {
    /** @var XoopsUserHandler $userHandler */
    $userHandler = xoops_getHandler('user');
    $inactive    = (int) $userHandler->getCount(new Criteria('level', 0));
    $moduleWorkspace->home(
        $inactive > 0 ? [['label' => _PROFILE_MI_INACTIVE, 'count' => $inactive, 'url' => 'user.php?level=0', 'icon' => 'user-clock']] : [],
        [
            _PROFILE_MI_USERS      => (int) $userHandler->getCount(),
            _PROFILE_MI_CATEGORIES => (int) xoops_getModuleHandler('category')->getCount(),
            _PROFILE_MI_FIELDS     => (int) xoops_getModuleHandler('field')->getCount(),
            _PROFILE_MI_STEPS      => (int) xoops_getModuleHandler('regstep')->getCount(),
        ],
        \Xoops\ModuleTools\Admin\ModuleWorkspace::recent($userHandler, 'user_regdate', static fn (XoopsObject $user): array => [
            'label'  => (string) $user->getVar('uname', 'n'),
            'url'    => 'user.php?op=edit&id=' . (int) $user->getVar('uid'),
            'status' => (int) $user->getVar('level') > 0 ? _PROFILE_MI_ACTIVE : _PROFILE_MI_NOT_ACTIVE,
            'tone'   => (int) $user->getVar('level') > 0 ? 'success' : 'warning',
            'author' => (string) $user->getVar('email', 'n'),
        ]),
        '<p>' . htmlspecialchars(XOOPS_VERSION . ' · PHP ' . PHP_VERSION, ENT_QUOTES | ENT_HTML5) . '</p>'
    );
    $moduleWorkspace->footer();

    return;
}

$indexAdmin = \Xmf\Module\Admin::getInstance();
//-----------------------
// $xpPartnerHandler = xoops_getModuleHandler('partners', $xoopsModule->getVar('dirname'));

// $totalPartners = $xpPartnerHandler->getCount();
// $totalNonActivePartners = $xpPartnerHandler->getCount(new Criteria('status', 0, '='));
// $totalActivePartners = $totalPartners - $totalNonActivePartners;

// $indexAdmin->addInfoBox(_MD_XPARTNERS_DASHBOARD);

// $indexAdmin->addInfoBoxLine(_MD_XPARTNERS_DASHBOARD, "<infolabel>" ._MD_XPARTNERS_TOTALACTIVE. "</infolabel>", $totalActivePartners, 'Green');
// $indexAdmin->addInfoBoxLine(_MD_XPARTNERS_DASHBOARD,  "<infolabel>" ._MD_XPARTNERS_TOTALNONACTIVE. "</infolabel>", $totalNonActivePartners, 'Red');
// $indexAdmin->addInfoBoxLine(_MD_XPARTNERS_DASHBOARD,  "<infolabel>" ._MD_XPARTNERS_TOTALPARTNERS. "</infolabel><infotext>", $totalPartners."</infotext>");
//----------------------------

$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
echo $indexAdmin->renderIndex();

include_once __DIR__ . '/admin_footer.php';
//xoops_cp_footer();
