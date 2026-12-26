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
 * @author         XOOPS Development Team
 */

use Xmf\Request;

include_once __DIR__ . '/admin_header.php';
require_once dirname(__DIR__) . '/include/functions.php';
$op = Request::hasVar('op', 'POST') ? Request::getCmd('op', 'list', 'POST') : Request::getCmd('op', (Request::hasVar('id', 'GET') || Request::hasVar('id', 'POST')) ? 'edit' : 'list', 'GET');
$isList = in_array($op, ['list'], true);
$moduleWorkspace->header($isList ? [['label' => _ADD . ' ' . _PROFILE_AM_CATEGORY, 'url' => 'category.php?op=new', 'icon' => 'plus', 'primary' => true]] : [], !$isList && 'order' !== $op);
$indexAdmin = \Xmf\Module\Admin::getInstance();

$indexAdmin->addItemButton(_ADD . ' ' . _PROFILE_AM_CATEGORY, 'category.php?op=new', 'add', '');

$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
if (!$moduleWorkspace->modern()) {
    echo $indexAdmin->renderButton('right', '');
}

/** @var ProfileCategoryHandler $handler */
$handler = xoops_getModuleHandler('category');
switch ($op) {
    default:
    case 'list':
        $criteria = new CriteriaCompo();
        $criteria->setSort('cat_weight');
        $criteria->setOrder('ASC');
        if ($moduleWorkspace->modern()) {
            $rows = [];
            foreach ($handler->getObjects($criteria) as $category) {
                $id     = (int) $category->getVar('cat_id');
                $rows[] = [
                    'id'         => $id,
                    'title'      => profile_resolveLang((string) $category->getVar('cat_title', 'n')),
                    'url'        => "category.php?op=edit&id=$id",
                    'subtitle'   => profile_resolveLang((string) $category->getVar('cat_description', 'n')),
                    'cells'      => ['weight' => (int) $category->getVar('cat_weight')],
                    // '' is the order without a choice: as set by the administrator
                    'sortValues' => ['weight' => (int) $category->getVar('cat_weight'), '' => -count($rows)],
                    'actions'    => ['edit' => "category.php?op=edit&id=$id", 'delete' => "category.php?op=delete&id=$id"],
                ];
            }
            $moduleWorkspace->arrayTable(['title' => _PROFILE_AM_TITLE, 'weight' => _PROFILE_AM_WEIGHT], $rows, ['item' => [
                'edit'   => ['label' => _EDIT, 'icon' => 'pen'],
                'delete' => ['label' => _DELETE, 'icon' => 'trash'],
            ]]);
            break;
        }
        $categories = $handler->getObjects($criteria, true, false);
        foreach ($categories as &$category) {
            $category['cat_title'] = profile_resolveLang((string) $category['cat_title']);
            $category['cat_description'] = profile_resolveLang((string) $category['cat_description']);
        }
        unset($category);
        $GLOBALS['xoopsTpl']->assign('categories', $categories);
        $template_main = 'profile_admin_categorylist.tpl';
        break;

    case 'new':
        include_once dirname(__DIR__) . '/include/forms.php';
        $obj  = $handler->create();
        $form = $obj->getForm();
        $form->display();
        break;

    case 'edit':
        include_once dirname(__DIR__) . '/include/forms.php';
        $obj = $handler->get(Request::getInt('id', 0, 'GET'));
        if (!$obj) {
            redirect_header('category.php', 3, _TAKINGBACK);
        }
        $form = $obj->getForm();
        $form->display();
        break;

    case 'save':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('category.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        $categoryId = Request::getInt('id', 0, 'POST');
        if ($categoryId <= 0) {
            $categoryId = Request::getInt('id', 0, 'GET');
        }
        if ($categoryId > 0) {
            $obj = $handler->get($categoryId);
            if (!$obj) {
                redirect_header('category.php', 3, _TAKINGBACK);
            }
        } else {
            $obj = $handler->create();
        }
        $obj->setVar('cat_title', Request::getString('cat_title', '', 'POST'));
        $obj->setVar('cat_description', Request::getString('cat_description', '', 'POST'));
        $obj->setVar('cat_weight', Request::getInt('cat_weight', 0, 'POST'));
        if ($handler->insert($obj)) {
            redirect_header('category.php', 3, sprintf(_PROFILE_AM_SAVEDSUCCESS, _PROFILE_AM_CATEGORY));
        }
        include_once dirname(__DIR__) . '/include/forms.php';
        echo $obj->getHtmlErrors();
        /** @var  XoopsThemeForm $form */
        $form = $obj->getForm();
        $form->display();
        break;

    case 'delete':
        $categoryId = Request::hasVar('id', 'POST') ? Request::getInt('id', 0, 'POST') : Request::getInt('id', 0, 'GET');
        $obj = $handler->get($categoryId);
        if (!$obj) {
            redirect_header('category.php', 3, _TAKINGBACK);
        }
        if (Request::getInt('ok', 0, 'POST') === 1) {
            if (!$GLOBALS['xoopsSecurity']->check()) {
                redirect_header('category.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
            }
            if ($handler->delete($obj)) {
                redirect_header('category.php', 3, sprintf(_PROFILE_AM_DELETEDSUCCESS, _PROFILE_AM_CATEGORY));
            } else {
                echo $obj->getHtmlErrors();
            }
        } else {
            xoops_confirm(
                [
                    'ok' => 1,
                    'id' => $categoryId,
                    'op' => 'delete',
                ],
                $_SERVER['REQUEST_URI'],
                sprintf(_PROFILE_AM_RUSUREDEL, profile_resolveLang((string) $obj->getVar('cat_title'))),
            );
        }
        break;
}
if (isset($template_main)) {
    $GLOBALS['xoopsTpl']->display("db:{$template_main}");
}
include_once __DIR__ . '/admin_footer.php';
