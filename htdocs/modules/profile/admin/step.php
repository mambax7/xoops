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

use Xmf\Request;

include_once __DIR__ . '/admin_header.php';
require_once dirname(__DIR__) . '/include/functions.php';
$op = Request::hasVar('op', 'POST') ? Request::getCmd('op', 'list', 'POST') : Request::getCmd('op', (Request::hasVar('id', 'GET') || Request::hasVar('id', 'POST')) ? 'edit' : 'list', 'GET');
$isList = in_array($op, ['list'], true);
$moduleWorkspace->header($isList ? [['label' => _ADD . ' ' . _PROFILE_AM_STEP, 'url' => 'step.php?op=new', 'icon' => 'plus', 'primary' => true]] : [], !$isList && 'order' !== $op);
$indexAdmin = \Xmf\Module\Admin::getInstance();

$indexAdmin->addItemButton(_ADD . ' ' . _PROFILE_AM_STEP, 'step.php?op=new', 'add', '');
$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
if (!$moduleWorkspace->modern()) {
    echo $indexAdmin->renderButton('right', '');
}

$handler = xoops_getModuleHandler('regstep');
switch ($op) {
    case 'list':
        $criteria = new CriteriaCompo();
        $criteria->setSort('step_order');
        $criteria->setOrder('ASC');
        if ($moduleWorkspace->modern()) {
            $token = '&XOOPS_TOKEN_REQUEST=' . $GLOBALS['xoopsSecurity']->createToken();
            $rows  = [];
            foreach ($handler->getObjects($criteria) as $step) {
                $id     = (int) $step->getVar('step_id');
                $rows[] = [
                    'id'         => $id,
                    'title'      => profile_resolveLang((string) $step->getVar('step_name', 'n')),
                    'url'        => "step.php?op=edit&id=$id",
                    'cells'      => ['order' => (int) $step->getVar('step_order'), 'save' => (int) $step->getVar('step_save') === 1 ? _YES : _NO],
                    // '' is the order without a choice: as set by the administrator
                    'sortValues' => ['order' => (int) $step->getVar('step_order'), '' => -count($rows)],
                    'actions'    => [
                        'edit'   => "step.php?op=edit&id=$id",
                        'toggle' => "step.php?op=toggle&step_id=$id$token",
                        'delete' => "step.php?op=delete&id=$id",
                    ],
                ];
            }
            $moduleWorkspace->arrayTable(['title' => _PROFILE_AM_STEPNAME, 'order' => _PROFILE_AM_STEPORDER, 'save' => _PROFILE_AM_STEPSAVE], $rows, ['item' => [
                'edit'   => ['label' => _EDIT, 'icon' => 'pen'],
                'toggle' => ['label' => _PROFILE_AM_STEPSAVE, 'icon' => 'floppy-disk'],
                'delete' => ['label' => _DELETE, 'icon' => 'trash'],
            ]]);
            break;
        }
        $steps = $handler->getObjects($criteria, true, false);
        foreach ($steps as &$step) {
            $step['step_name'] = profile_resolveLang((string) $step['step_name']);
            $step['step_desc'] = profile_resolveLang((string) $step['step_desc']);
        }
        unset($step);
        $GLOBALS['xoopsTpl']->assign('steps', $steps);
        // raw token value for the tokenised toggle action link
        $GLOBALS['xoopsTpl']->assign('steps_csrf', $GLOBALS['xoopsSecurity']->createToken());
        $template_main = 'profile_admin_steplist.tpl';
        break;

    case 'new':
        $obj = $handler->create();
        include_once dirname(__DIR__) . '/include/forms.php';
        $form = profile_getStepForm($obj);
        $form->display();
        break;

    case 'edit':
        $obj = $handler->get(Request::getInt('id', 0, 'GET'));
        if (!is_object($obj)) {
            redirect_header('step.php', 3, _TAKINGBACK);
        }
        include_once dirname(__DIR__) . '/include/forms.php';
        $form = profile_getStepForm($obj);
        $form->display();
        break;

    case 'save':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('step.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        if (Request::hasVar('id', 'POST')) {
            $obj = $handler->get(Request::getInt('id', 0, 'POST'));
            if (!is_object($obj)) {
                redirect_header('step.php', 3, _TAKINGBACK);
            }
        } else {
            $obj = $handler->create();
        }
        $obj->setVar('step_name', Request::getString('step_name', '', 'POST'));
        $obj->setVar('step_order', Request::getInt('step_order', 0, 'POST'));
        $obj->setVar('step_desc', Request::getString('step_desc', '', 'POST'));
        $obj->setVar('step_save', Request::getInt('step_save', 0, 'POST'));
        if ($handler->insert($obj)) {
            redirect_header('step.php', 3, sprintf(_PROFILE_AM_SAVEDSUCCESS, _PROFILE_AM_STEP));
        }
        echo $obj->getHtmlErrors();
        include_once dirname(__DIR__) . '/include/forms.php';
        $form = profile_getStepForm($obj);
        $form->display();
        break;

    case 'delete':
        $obj = $handler->get(Request::hasVar('id', 'POST') ? Request::getInt('id', 0, 'POST') : Request::getInt('id', 0, 'GET'));
        if (!is_object($obj)) {
            redirect_header('step.php', 3, _TAKINGBACK);
        }
        if (Request::getInt('ok', 0, 'POST') === 1) {
            if (!$GLOBALS['xoopsSecurity']->check()) {
                redirect_header('step.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
            }
            if ($handler->delete($obj)) {
                redirect_header('step.php', 3, sprintf(_PROFILE_AM_DELETEDSUCCESS, _PROFILE_AM_STEP));
            } else {
                echo $obj->getHtmlErrors();
            }
        } else {
            xoops_confirm(
                [
                    'ok' => 1,
                    'id' => $obj->getVar('step_id'),
                    'op' => 'delete',
                ],
                $_SERVER['REQUEST_URI'],
                sprintf(_PROFILE_AM_RUSUREDEL, profile_resolveLang((string) $obj->getVar('step_name'))),
            );
        }
        break;

    case 'toggle':
        if (!$GLOBALS['xoopsSecurity']->check(false)) {
            redirect_header('step.php', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
            break;
        }
        if (Request::hasVar('step_id', 'GET')) {
            $step_id = Request::getInt('step_id', 0, 'GET');
            profile_stepsave_toggle($step_id);
        }
        break;
}

if (!empty($template_main)) {
    $GLOBALS['xoopsTpl']->display("db:{$template_main}");
}

/**
 * @param int $stepId
 */
function profile_stepsave_toggle(int $stepId): void
{
    $handler  = xoops_getModuleHandler('regstep');
    $obj      = $handler->get($stepId);
    if (!is_object($obj)) {
        redirect_header('step.php', 1, _PROFILE_AM_SAVESTEP_TOGGLE_FAILED);
    }
    $obj->setVar('step_save', ($obj->getVar('step_save') == 1) ? 0 : 1);
    if ($handler->insert($obj, true)) {
        redirect_header('step.php', 1, _PROFILE_AM_SAVESTEP_TOGGLE_SUCCESS);
    } else {
        redirect_header('step.php', 1, _PROFILE_AM_SAVESTEP_TOGGLE_FAILED);
    }
}

include_once __DIR__ . '/admin_footer.php';
