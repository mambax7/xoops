<?php
/**
 * Private message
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
 * @package             pm
 * @since               2.3.0
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 */

include_once __DIR__ . '/admin_header.php';
$moduleWorkspace->header(active: 'home');

if ($moduleWorkspace->modern()) {
    // Numbers only: nobody needs to see private messages here.
    $messageHandler = xoops_getModuleHandler('message');
    $saved          = new CriteriaCompo(new Criteria('to_save', 1));
    $saved->add(new Criteria('from_save', 1), 'OR');
    $moduleWorkspace->home([], [
        _MI_PM_MESSAGES  => (int) $messageHandler->getCount(),
        _MI_PM_UNREAD    => (int) $messageHandler->getCount(new Criteria('read_msg', 0)),
        _MI_PM_SAVED     => (int) $messageHandler->getCount($saved),
        _MI_PM_THIS_WEEK => (int) $messageHandler->getCount(new Criteria('msg_time', time() - 7 * 86400, '>')),
    ], null, '<p>' . htmlspecialchars(XOOPS_VERSION . ' · PHP ' . PHP_VERSION, ENT_QUOTES | ENT_HTML5) . '</p>');
    $moduleWorkspace->footer();

    return;
}

$indexAdmin = \Xmf\Module\Admin::getInstance();

$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
echo $indexAdmin->renderIndex();

include_once __DIR__ . '/admin_footer.php';
//xoops_cp_footer();
