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

use Xmf\Request;

/**
 * @copyright    2000-2026 XOOPS Project (https://xoops.org)
 * @license      GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package
 * @since
 * @author       XOOPS Development Team, Kazumi Ono (AKA onokazu)
 */

// Check users rights
if (!is_object($xoopsUser) || !is_object($xoopsModule) || !$xoopsUser->isAdmin($xoopsModule->mid())) {
    exit(_NOPERM);
}
// Get Action type
$op = Request::getString('op', 'list');

$filter = Request::getInt('filter', 0);

$sel = [
    'selmod' => -2,
    'selgen' => -1,
    'selgrp' => -1,
    'selvis' => -1,
];

foreach ($sel as $key => $value) {
    $temp = isset($_SESSION[$key]) ? (int)$_SESSION[$key] : $value;
    ${$key} = Request::getInt($key, $temp);
    $_SESSION[$key] = ${$key};
}

$type = Request::getString('type', '');
if ($type === 'preview') {
    $op = 'preview';
}

$bid = Request::getInt('bid', 0);

// The block visibility/drag/order operations arrive via AJAX; validate the
// request token before any output and stop quietly on mismatch (these endpoints
// ignore the response body).
if (in_array($op, ['display', 'drag', 'order'], true) && !$GLOBALS['xoopsSecurity']->check(false)) {
    http_response_code(403);
    exit();
}

// Define main template
$GLOBALS['xoopsOption']['template_main'] = 'system_blocks.tpl';
// Call Header
xoops_cp_header();

// Define Breadcrumb and tips
$xoBreadCrumb->addLink(_AM_SYSTEM_CONFIG, XOOPS_URL . '/modules/system/admin.php');
if ('list' === $op) {
    $xoBreadCrumb->addLink(_AM_SYSTEM_BLOCKS_ADMIN);
} else {
    $xoBreadCrumb->addLink(_AM_SYSTEM_BLOCKS_ADMIN, system_adminVersion('blocks', 'adminpath'));
}

switch ($op) {

    case 'list':
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        // Define scripts
        $xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
        $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.ui.js');
        $xoTheme->addScript('modules/system/js/admin.js');
        $xoTheme->addScript('modules/system/js/blocks.js');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addHelp(system_adminVersion('blocksadmin', 'help'));
        $xoBreadCrumb->addTips(sprintf(_AM_SYSTEM_BLOCKS_TIPS, system_AdminIcons('block.png'), system_AdminIcons('success.png'), system_AdminIcons('cancel.png')));
        $xoBreadCrumb->render();

        // Initialize module handler
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $modules        = $module_handler->getObjects(null, true);
        $criteria       = new CriteriaCompo(new Criteria('hasmain', 1));

        $criteria->add(new Criteria('isactive', 1));
        // Modules for blocks to be visible in
        $display_list = $module_handler->getList($criteria);
        unset($criteria);
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Initialize module handler
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $modules        = $module_handler->getObjects(null, true);

        $filterform = new XoopsThemeForm('', 'filterform', 'admin.php', 'get');
        $filterform->addElement(new XoopsFormHidden('fct', 'blocksadmin'));
        $filterform->addElement(new XoopsFormHidden('op', 'list'));
        $filterform->addElement(new XoopsFormHidden('filter', 1));
        $sel_gen = new XoopsFormSelect(_AM_SYSTEM_BLOCKS_GENERATOR, 'selgen', $selgen);
        $sel_gen->setExtra("onchange='submit()'");
        $sel_gen->addOption(-1, _AM_SYSTEM_BLOCKS_TYPES);
        $sel_gen->addOption(0, _AM_SYSTEM_BLOCKS_CUSTOM);
        foreach ($modules as $list) {
            $sel_gen->addOption($list->getVar('mid'), $list->name());
        }
        $filterform->addElement($sel_gen);

        $sel_mod = new XoopsFormSelect(_AM_SYSTEM_BLOCKS_SVISIBLEIN, 'selmod', $selmod);
        $sel_mod->setExtra("onchange='submit()'");
        ksort($display_list);
        $display_list_spec[0]  = _AM_SYSTEM_BLOCKS_ALLPAGES;
        $display_list_spec[-1] = _AM_SYSTEM_BLOCKS_TOPPAGE;
        $display_list_spec[-2] = _AM_SYSTEM_BLOCKS_TYPES;
        $display_list          = $display_list_spec + $display_list;
        foreach ($display_list as $k => $v) {
            $sel_mod->addOption($k, $v);
        }
        $filterform->addElement($sel_mod);

        // For selection of group access
        $sel_grp = new XoopsFormSelect(_AM_SYSTEM_BLOCKS_GROUP, 'selgrp', $selgrp);
        $sel_grp->setExtra("onchange='submit()'");
        /** @var XoopsMemberHandler $member_handler */
        $member_handler = xoops_getHandler('member');
        $group_list     = $member_handler->getGroupList();
        $sel_grp->addOption(-1, _AM_SYSTEM_BLOCKS_TYPES);
        $sel_grp->addOption(0, _AM_SYSTEM_BLOCKS_UNASSIGNED);
        foreach ($group_list as $k => $v) {
            $sel_grp->addOption($k, $v);
        }
        $filterform->addElement($sel_grp);

        $sel_vis = new XoopsFormSelect(_AM_SYSTEM_BLOCKS_VISIBLE, 'selvis', $selvis);
        $sel_vis->setExtra("onchange='submit()'");
        $sel_vis->addOption(-1, _AM_SYSTEM_BLOCKS_TYPES);
        $sel_vis->addOption(0, _NO);
        $sel_vis->addOption(1, _YES);

        $filterform->addElement($sel_vis);

        $filterform->assign($xoopsTpl);

        /* Get blocks */
        $selvis      = ($selvis == -1) ? null : $selvis;
        $selmod      = ($selmod == -2) ? null : $selmod;
        $order_block = (isset($selvis) ? '' : 'b.visible DESC, ') . 'b.side,b.weight,b.bid';

        if ($selgrp == 0) {
            // get blocks that are not assigned to any groups
            $blocks_arr = $block_handler->getNonGroupedBlocks($selmod, $toponlyblock = false, $selvis, $order_block);
        } else {
            $blocks_arr = $block_handler->getAllByGroupModule($selgrp, $selmod, $toponlyblock = false, $selvis, $order_block);
        }

        if ($selgen >= 0) {
            foreach (array_keys($blocks_arr) as $bid) {
                if ($blocks_arr[$bid]->getVar('mid') != $selgen) {
                    unset($blocks_arr[$bid]);
                }
            }
        }

        $arr = [];
		if (!empty($blocks_arr)){
			foreach (array_keys($blocks_arr) as $i) {
				$arr[$i] = $blocks_arr[$i]->toArray();
				$arr[$i]['name'] = $blocks_arr[$i]->name('s');
				$arr[$i]['title'] = $blocks_arr[$i]->title('s');
				$xoopsTpl->append('blocks', $arr[$i]);
			}
		} else {
			$xoopsTpl->assign('blocks', []);
		}
        // Call Footer
        xoops_cp_footer();
        break;

    case 'add':
        // Define Stylesheet
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
        $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/ui/' . xoops_getModuleOption('jquery_theme', 'system') . '/ui.all.css');
        // Define scripts
        $xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
        $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.ui.js');
        $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.form.js');
        $xoTheme->addScript('modules/system/js/admin.js');
        $xoTheme->addScript('modules/system/js/blocks.js');
        // Define Breadcrumb and tips
        $xoBreadCrumb->addLink(_AM_SYSTEM_BLOCKS_ADDBLOCK);
        $xoBreadCrumb->render();
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        /** @var  SystemBlock $block */
        $block         = $block_handler->create();
        $blockform     = $block->getForm();
        $xoopsTpl->assign('blockform', $blockform->render());
        // Call Footer
        xoops_cp_footer();
        break;

    case 'display':
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get variable
        $block_id = Request::getInt('bid', 0);
        $visible  = Request::getInt('visible', 0);
        if ($block_id > 0) {
            $block = $block_handler->get($block_id);
            $block->setVar('visible', $visible);
            if (false === $block_handler->insert($block)) {
                $error = true;
            }
        }
        break;

    case 'drag':
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get variable
        $block_id = Request::getInt('bid', 0);
        $side     = Request::getInt('side', 0);
        if ($block_id > 0) {
            $block = $block_handler->get($block_id);
            $block->setVar('side', $side);
            if (false === $block_handler->insert($block)) {
                $error = true;
            }
        }
        break;

    case 'order':
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        if (Request::hasVar('blk', 'POST')) {
            $i = 0;
            foreach (Request::getArray('blk', [], 'POST') as $order) {
                if ($order > 0) {
                    $block = $block_handler->get($order);
                    $block->setVar('weight', $i);
                    if (false === $block_handler->insert($block)) {
                        $error = true;
                    }
                    ++$i;
                }
            }
        }
        exit;
        break;

    case 'preview':
        // Keep the token: the same form asks for the next preview.
        if (!$GLOBALS['xoopsSecurity']->check(false)) {
            redirect_header('admin.php?fct=blocksadmin', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        /** @var SystemBlock $block */
        $block = $block_handler->create();
        $blockVars = [
            'title'      => Request::getString('title', '', 'POST'),
            'side'       => Request::getInt('side', 0, 'POST'),
            'weight'     => Request::getInt('weight', 0, 'POST'),
            'visible'    => Request::getInt('visible', 0, 'POST'),
            'c_type'     => strtoupper(Request::getCmd('c_type', '', 'POST')),
            'block_type' => Request::getString('block_type', '', 'POST'),
            'bcachetime' => Request::getInt('bcachetime', 0, 'POST'),
        ];
        $block->setVars($blockVars);
        $content = Request::getText('content_block', '', 'POST');
        $block->setVar('content', $content);
        $myts = \MyTextSanitizer::getInstance();
        $window = '<div id="xo-preview-dialog" title="' . $block->getVar('title', 's') . '">' . $block->getContent('s', (string) $block->getVar('c_type')) . '</div>';
        // Only the window, not the page around it with its scripts
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        echo $window;
        exit();

    case 'save':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('admin.php?fct=blocksadmin', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get block id
        $block_id = Request::getInt('bid', 0);
        if ($block_id > 0) {
            $block = $block_handler->get($block_id);
        } else {
            $block = $block_handler->create();
            // A clone of a module block (type D) copies its module binding and
            // callbacks from the stored source block named by clone_bid; the
            // form never supplies them. A new custom block has none.
            if ('D' === Request::getString('block_type', '', 'POST')) {
                $source = $block_handler->get(Request::getInt('clone_bid', 0, 'POST'));
                if (!is_object($source) || $source->isNew() || $source->isCustom()) {
                    redirect_header('admin.php?fct=blocksadmin', 3, _AM_SYSTEM_BLOCKS_INVALID_CLONE);
                }
                foreach (['mid', 'func_num', 'func_file', 'show_func', 'edit_func', 'template', 'dirname', 'name'] as $key) {
                    $block->setVar($key, $source->getVar($key, 'n'));
                }
            }
        }
        // A stored block keeps its type: relabelling it would lift the protection
        // the delete handler applies to system and module blocks. A new block is
        // only ever custom or a clone; a forged M/S row would let the delete
        // handler count a duplicate and release the genuine module block.
        if ($block->isNew()) {
            $block_type = Request::getString('block_type', '', 'POST');
            if (!in_array($block_type, ['C', 'D'], true)) {
                redirect_header('admin.php?fct=blocksadmin', 3, _AM_SYSTEM_BLOCKS_INVALID_CLONE);
            }
        } else {
            $block_type = (string) $block->getVar('block_type');
        }
        $block->setVar('block_type', $block_type);

        $block->setTitle(Request::getString('title', '', 'POST'));

        $blockVars = [
            'side'       => Request::getInt('side', 0, 'POST'),
            'weight'     => Request::getInt('weight', 0, 'POST'),
            'visible'    => Request::getInt('visible', 0, 'POST'),
            'c_type'     => strtoupper(Request::getCmd('c_type', '', 'POST')),
            'bcachetime' => Request::getInt('bcachetime', 0, 'POST'),
        ];
        if (!$block->isCustom()) {
            $block->setVars($blockVars);
            $type = $block->getVar('block_type');
            $name = $block->rawName('n');
            // Save block options
            $options = Xmf\Request::getArray('options', [], 'POST');
            if (!empty($options) && \is_array($options)) {
                $options_count = count($options);
                if ($options_count > 0) {
                    //Convert array values to comma-separated
                    for ($i = 0; $i < $options_count; ++$i) {
                        if (is_array($options[$i])) {
                            $options[$i] = implode(',', $options[$i]);
                        }
                    }
                    $options = implode('|', $options);
                    $block->setVar('options', $options);
                }
            }
        } else {
            $block->setVars($blockVars);
            switch ($block->getVar('c_type')) {
                case 'H':
                    $name = _AM_SYSTEM_BLOCKS_CUSTOMHTML;
                    break;
                case 'P':
                    $name = _AM_SYSTEM_BLOCKS_CUSTOMPHP;
                    break;
                case 'S':
                    $name = _AM_SYSTEM_BLOCKS_CUSTOMSMILE;
                    break;
                default:
                    $name = _AM_SYSTEM_BLOCKS_CUSTOMNOSMILE;
                    break;
            }
        }
        $block->setVar('name', $name);
        $block->setVar('isactive', 1);

        $content = Request::getText('content_block', '', 'POST');
        $block->setVar('content', $content);

        if (!$newid = $block_handler->insert($block)) {
            xoops_cp_header();
            xoops_error($block->getHtmlErrors());
            xoops_cp_footer();
            exit();
        }
        if ($newid != 0) {
            $blocklinkmodule_handler = xoops_getModuleHandler('blocklinkmodule');
            // Delete old link
            $criteria = new CriteriaCompo(new Criteria('block_id', $newid));
            $blocklinkmodule_handler->deleteAll($criteria);
            // Assign link
            $modules = Request::getArray('modules', [], 'POST');
            foreach ($modules as $mid) {
                $blocklinkmodule = $blocklinkmodule_handler->create();
                $blocklinkmodule->setVar('block_id', $newid);
                $blocklinkmodule->setVar('module_id', $mid);
                if (!$blocklinkmodule_handler->insert($blocklinkmodule)) {
                    xoops_cp_header();
                    xoops_error($blocklinkmodule->getHtmlErrors());
                    xoops_cp_footer();
                    exit();
                }
            }
        }
        /** @var XoopsGroupPermHandler $groupperm_handler */
        $groupperm_handler  = xoops_getHandler('groupperm');
        $groups             = Request::getArray('groups', [], 'POST');
        $groups_with_access = $groupperm_handler->getGroupIds('block_read', $newid);
        $removed_groups     = array_diff($groups_with_access, $groups);
        if (count($removed_groups) > 0) {
            foreach ($removed_groups as $groupid) {
                $criteria = new CriteriaCompo(new Criteria('gperm_name', 'block_read'));
                $criteria->add(new Criteria('gperm_groupid', $groupid));
                $criteria->add(new Criteria('gperm_itemid', $newid));
                $criteria->add(new Criteria('gperm_modid', 1));
                $perm = $groupperm_handler->getObjects($criteria);
                if (isset($perm[0]) && is_object($perm[0])) {
                    $groupperm_handler->delete($perm[0]);
                }
            }
        }
        $new_groups = array_diff($groups, $groups_with_access);
        if (count($new_groups) > 0) {
            foreach ($new_groups as $groupid) {
                $groupperm_handler->addRight('block_read', $newid, $groupid);
            }
        }
        redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_BLOCKS_DBUPDATED);
        break;

    case 'edit':
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get block id
        $block_id = Request::getInt('bid', 0);
        if ($block_id > 0) {
            // Define Stylesheet
            $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
            $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/ui/' . xoops_getModuleOption('jquery_theme', 'system') . '/ui.all.css');
            // Define scripts
            $xoTheme->addScript('browse.php?Frameworks/jquery/jquery.js');
            $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.ui.js');
            $xoTheme->addScript('browse.php?Frameworks/jquery/plugins/jquery.form.js');
            $xoTheme->addScript('modules/system/js/admin.js');
            // Define Breadcrumb and tips
            $xoBreadCrumb->addLink(_AM_SYSTEM_BLOCKS_EDITBLOCK);
            $xoBreadCrumb->render();

            $block     = $block_handler->get($block_id);
            $blockform = $block->getForm();
            $xoopsTpl->assign('blockform', $blockform->render());
            // Call Footer
            xoops_cp_footer();
        } else {
            redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_DBERROR);
        }
        break;

    case 'delete':
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get block id
        $block_id = Request::getInt('bid', 0);
        if ($block_id > 0) {
            $block = $block_handler->get($block_id);
            if (!is_object($block)) {
                redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_DBERROR);
            }
            if (null !== ($refusal = $block_handler->deletionRefusal($block))) {
                redirect_header('admin.php?fct=blocksadmin', 4, $refusal);
            }
            // Define main template
            $GLOBALS['xoopsOption']['template_main'] = 'system_header.tpl';
            // Call Header
            xoops_cp_header();
            // Display Question
            xoops_confirm(
                [
                              'op'  => 'delete_ok',
                              'fct' => 'blocksadmin',
                    'bid' => $block->getVar('bid'),
                ],
                'admin.php',
                sprintf(_AM_SYSTEM_BLOCKS_RUSUREDEL, $block->getVar('title')),
            );
            // Call Footer
            xoops_cp_footer();
        }
        break;

    case 'delete_ok':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('admin.php?fct=blocksadmin', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get block id
        $block_id = Request::getInt('bid', 0);
        if ($block_id > 0) {
            $block = $block_handler->get($block_id);
            // The confirmation step can be skipped by posting here directly.
            if (!is_object($block)) {
                redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_DBERROR);
            }
            if (null !== ($refusal = $block_handler->deletionRefusal($block))) {
                redirect_header('admin.php?fct=blocksadmin', 4, $refusal);
            }
            if ($block_handler->deleteGuarded($block)) {
                // Delete Group link
                $blocklinkmodule_handler = xoops_getModuleHandler('blocklinkmodule');
                $blocklinkmodule         = $blocklinkmodule_handler->getObjects(new CriteriaCompo(new Criteria('block_id', $block_id)));
                foreach ($blocklinkmodule as $link) {
                    $blocklinkmodule_handler->delete($link, true);
                }
                // Delete Group permission
                /** @var  XoopsGroupPermHandler $groupperm_handler */
                $groupperm_handler = xoops_getHandler('groupperm');
                $criteria          = new CriteriaCompo(new Criteria('gperm_name', 'block_read'));
                $criteria->add(new Criteria('gperm_itemid', $block_id));
                $groupperm = $groupperm_handler->getObjects($criteria);
                foreach ($groupperm as $perm) {
                    $groupperm_handler->delete($perm, true);
                }
                // Delete template
                if ($block->getVar('template') != '') {
                    $tplfile_handler = xoops_getHandler('tplfile');
                    $btemplate       = $tplfile_handler->find($GLOBALS['xoopsConfig']['template_set'], 'block', $block_id);
                    if (count($btemplate) > 0) {
                        $tplfile_handler->delete($btemplate[0]);
                    }
                }
                redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_BLOCKS_DBUPDATED);
            }
            // The guarded delete refused: its sibling went in the meantime.
            redirect_header('admin.php?fct=blocksadmin', 4, $block_handler->deletionRefusal($block) ?? _AM_SYSTEM_DBERROR);
        } else {
            redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_DBERROR);
        }
        break;

    case 'clone':
        // Initialize blocks handler
        /** @var SystemBlockHandler $block_handler */
        $block_handler = xoops_getModuleHandler('block');
        // Get block id
        $block_id = Request::getInt('bid', 0);
        if ($block_id > 0) {
            // Define Stylesheet
            $xoTheme->addStylesheet(XOOPS_URL . '/modules/system/css/admin.css');
            // Define Breadcrumb and tips
            $xoBreadCrumb->addLink(_AM_SYSTEM_BLOCKS_CLONEBLOCK);
            $xoBreadCrumb->render();
            /** @var XoopsBlock $block */
            $block     = $block_handler->get($block_id);
            $blockform = $block->getForm('clone');
            $xoopsTpl->assign('blockform', $blockform->render());
            // Call Footer
            xoops_cp_footer();
        } else {
            redirect_header('admin.php?fct=blocksadmin', 1, _AM_SYSTEM_DBERROR);
        }
        break;

}
