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
$moduleWorkspace->header($isList ? [['label' => _ADD . ' ' . _PROFILE_AM_FIELD, 'url' => 'field.php?op=new', 'icon' => 'plus', 'primary' => true], ['label' => _PROFILE_MI_ORDER, 'url' => 'field.php?op=order', 'icon' => 'arrow-down-1-9']] : [], !$isList && 'order' !== $op);
$indexAdmin = \Xmf\Module\Admin::getInstance();

$indexAdmin->addItemButton(_ADD . ' ' . _PROFILE_AM_FIELD, 'field.php?op=new', 'add', '');

$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
if (!$moduleWorkspace->modern()) {
    echo $indexAdmin->renderButton('right', '');
}

/** @var ProfileFieldHandler $profilefield_handler */
$profilefield_handler = xoops_getModuleHandler('field');

switch ($op) {
    default:
    case 'list':
    case 'order':
        $fields = $profilefield_handler->getObjects(null, true, false);

        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $modules        = $module_handler->getObjects(null, true);

        /** @var XoopsModuleHandler $cat_handler */
        $cat_handler = xoops_getModuleHandler('category');
        $criteria    = new CriteriaCompo();
        $criteria->setSort('cat_weight');
        $cats = $cat_handler->getObjects($criteria, true);
        unset($criteria);

        $categories[0] = _PROFILE_AM_DEFAULT;
        if (count($cats) > 0) {
            foreach (array_keys($cats) as $i) {
                $categories[$cats[$i]->getVar('cat_id')] = profile_resolveLang((string) $cats[$i]->getVar('cat_title'));
            }
        }
        $GLOBALS['xoopsTpl']->assign('categories', $categories);
        $categoryNames = $categories;
        unset($categories);
        $valuetypes = [
            XOBJ_DTYPE_ARRAY   => _PROFILE_AM_ARRAY,
            XOBJ_DTYPE_EMAIL   => _PROFILE_AM_EMAIL,
            XOBJ_DTYPE_INT     => _PROFILE_AM_INT,
            XOBJ_DTYPE_TXTAREA => _PROFILE_AM_TXTAREA,
            XOBJ_DTYPE_TXTBOX  => _PROFILE_AM_TXTBOX,
            XOBJ_DTYPE_URL     => _PROFILE_AM_URL,
            XOBJ_DTYPE_OTHER   => _PROFILE_AM_OTHER,
            XOBJ_DTYPE_MTIME   => _PROFILE_AM_DATE,
        ];

        $fieldtypes = [
            'checkbox'     => _PROFILE_AM_CHECKBOX,
            'group'        => _PROFILE_AM_GROUP,
            'group_multi'  => _PROFILE_AM_GROUPMULTI,
            'language'     => _PROFILE_AM_LANGUAGE,
            'radio'        => _PROFILE_AM_RADIO,
            'select'       => _PROFILE_AM_SELECT,
            'select_multi' => _PROFILE_AM_SELECTMULTI,
            'textarea'     => _PROFILE_AM_TEXTAREA,
            'dhtml'        => _PROFILE_AM_DHTMLTEXTAREA,
            'textbox'      => _PROFILE_AM_TEXTBOX,
            'timezone'     => _PROFILE_AM_TIMEZONE,
            'yesno'        => _PROFILE_AM_YESNO,
            'date'         => _PROFILE_AM_DATE,
            'datetime'     => _PROFILE_AM_DATETIME,
            'longdate'     => _PROFILE_AM_LONGDATE,
            'theme'        => _PROFILE_AM_THEME,
            'autotext'     => _PROFILE_AM_AUTOTEXT,
            'rank'         => _PROFILE_AM_RANK,
        ];

        foreach (array_keys($fields) as $i) {
            $fields[$i]['field_title'] = profile_resolveLang((string) $fields[$i]['field_title']);
            $fields[$i]['field_description'] = profile_resolveLang((string) $fields[$i]['field_description']);
            $fields[$i]['canEdit']               = $fields[$i]['field_config'] || $fields[$i]['field_show'] || $fields[$i]['field_edit'];
            $fields[$i]['canDelete']             = $fields[$i]['field_config'];
            $fields[$i]['fieldtype']             = $fieldtypes[$fields[$i]['field_type']];
            $fields[$i]['valuetype']             = $valuetypes[$fields[$i]['field_valuetype']];
            $fields[$i]['category']              = $categoryNames[$fields[$i]['cat_id']] ?? _PROFILE_AM_DEFAULT;
            $categories[$fields[$i]['cat_id']][] = $fields[$i];
            $weights[$fields[$i]['cat_id']][]    = $fields[$i]['field_weight'];
        }
        if ('order' !== $op && $moduleWorkspace->modern()) {
            $place = static fn(array $field): array => [
                isset($cats[$field['cat_id']]) ? (int) $cats[$field['cat_id']]->getVar('cat_weight') : -1,
                (int) $field['cat_id'],
                (int) $field['field_weight'],
                (int) $field['field_id'],
            ];
            usort($fields, static fn(array $a, array $b): int => $place($a) <=> $place($b));
            $rows = [];
            foreach ($fields as $field) {
                $id      = (int) $field['field_id'];
                $actions = $field['canEdit'] ? ['edit' => "field.php?op=edit&id=$id"] : [];
                if ($field['canEdit'] && !empty($field['field_options'])) {
                    $actions['options'] = "field.php?op=edit-option-strings&id=$id";
                }
                if ($field['canDelete']) {
                    $actions['delete'] = "field.php?op=delete&id=$id";
                }
                // Objects as arrays carry values that are already prepared for the page.
                $title  = html_entity_decode((string) $field['field_title'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $rows[] = [
                    'id'         => $id,
                    'title'      => '' !== $title ? $title : (string) $field['field_name'],
                    'url'        => $actions['edit'] ?? 'field.php',
                    'subtitle'   => (string) $field['field_name'],
                    'cells'      => [
                        'category' => html_entity_decode((string) $field['category'], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'type'     => (string) $field['fieldtype'],
                        'required' => $field['field_required'] ? _YES : _NO,
                        'weight'   => (int) $field['field_weight'],
                    ],
                    // '' is the order without a choice: categories and fields as set by the administrator
                    'sortValues' => ['weight' => (int) $field['field_weight'], '' => -count($rows)],
                    'actions'    => $actions,
                ];
            }
            $moduleWorkspace->arrayTable([
                'title' => _PROFILE_AM_TITLE, 'category' => _PROFILE_AM_CATEGORY, 'type' => _PROFILE_AM_TYPE,
                'required' => _PROFILE_AM_REQUIRED, 'weight' => _PROFILE_AM_WEIGHT,
            ], $rows, ['item' => [
                'edit'    => ['label' => _EDIT, 'icon' => 'pen'],
                'options' => ['label' => _PROFILE_MI_OPTIONS, 'icon' => 'list-check'],
                'delete'  => ['label' => _DELETE, 'icon' => 'trash'],
            ]]);
            break;
        }
        //sort fields order in categories
        foreach (array_keys($categories) as $i) {
            array_multisort($weights[$i], SORT_ASC, array_keys($categories[$i]), SORT_ASC, $categories[$i]);
        }
        ksort($categories);
        $GLOBALS['xoopsTpl']->assign('fieldcategories', $categories);
        require_once $GLOBALS['xoops']->path('class/xoopsformloader.php');
        $token = new XoopsFormHiddenToken();
        $GLOBALS['xoopsTpl']->assign('token', $token->render());
        $GLOBALS['xoopsTpl']->assign('fieldToken', $token->getValue());
        $template_main = 'profile_admin_fieldlist.tpl';
        break;

    case 'new':
        include_once dirname(__DIR__) . '/include/forms.php';
        $obj  = $profilefield_handler->create();
        $form = profile_getFieldForm($obj);
        $form->display();
        break;

    case 'edit':
        $obj = $profilefield_handler->get(Request::getInt('id', 0, 'GET'));
        if (!is_object($obj)) {
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        if (!$obj->getVar('field_config') && !$obj->getVar('field_show') && !$obj->getVar('field_edit')) { //If no configs exist
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        include_once dirname(__DIR__) . '/include/forms.php';
        $form = profile_getFieldForm($obj);
        $form->display();
        break;

    case 'edit-option-strings':
        $obj = $profilefield_handler->get(Request::getInt('id', 0, 'GET'));
        if (!is_object($obj)) {
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        $fieldOptions = $obj->getVar('field_options');
        if (empty($fieldOptions)) { //If no option strings exist
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        include_once dirname(__DIR__) . '/include/forms.php';
        $form = profile_getFieldOptionForm($obj);
        $form->display();
        break;

    case 'reorder':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('field.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        $field_ids = Request::getArray('field_ids', [], 'POST');
        if (count($field_ids) > 0) {
            $oldweight = Request::getArray('oldweight', [], 'POST');
            $oldcat    = Request::getArray('oldcat', [], 'POST');
            $category  = Request::getArray('category', [], 'POST');
            $weight    = Request::getArray('weight', [], 'POST');
            $ids       = [];
            foreach ($field_ids as $field_id) {
                if ($oldweight[$field_id] != $weight[$field_id] || $oldcat[$field_id] != $category[$field_id]) {
                    //if field has changed
                    $ids[] = (int) $field_id;
                }
            }
            if (count($ids) > 0) {
                $errors = [];
                //if there are changed fields, fetch the fieldcategory objects
                /** @var XoopsModuleHandler $field_handler */
                $field_handler = xoops_getModuleHandler('field');
                $fields        = $field_handler->getObjects(new Criteria('field_id', $ids, 'IN'), true);
                foreach ($ids as $i) {
                    $fields[$i]->setVar('field_weight', (int) $weight[$i]);
                    $fields[$i]->setVar('cat_id', (int) $category[$i]);
                    if (!$field_handler->insert($fields[$i])) {
                        $errors = array_merge($errors, $fields[$i]->getErrors());
                    }
                }
                if (count($errors) == 0) {
                    //no errors
                    redirect_header('field.php', 2, sprintf(_PROFILE_AM_SAVEDSUCCESS, _PROFILE_AM_FIELDS));
                } else {
                    redirect_header('field.php', 3, implode('<br>', $errors));
                }
            }
        }
        break;

    case 'save':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('field.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        $redirect_to_edit = false;
        $fieldId = Request::getInt('id', 0, 'POST');
        if ($fieldId > 0) {
            $obj = $profilefield_handler->get($fieldId);
            if (!is_object($obj)) {
                redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
            }
            if (!$obj->getVar('field_config') && !$obj->getVar('field_show') && !$obj->getVar('field_edit')) { //If no configs exist
                redirect_header('admin.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
            }
        } else {
            $fieldName = Request::getCmd('field_name', '', 'POST');
            if ($profilefield_handler->isAccountControlVar($fieldName)) {
                redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
            }
            $obj = $profilefield_handler->create();
            $obj->setVar('field_name', $fieldName);
            $obj->setVar('field_moduleid', $GLOBALS['xoopsModule']->getVar('mid'));
            $obj->setVar('field_show', 1);
            $obj->setVar('field_edit', 1);
            $obj->setVar('field_config', 1);
            $redirect_to_edit = true;
        }
        $obj->setVar('field_title', Request::getString('field_title', '', 'POST'));
        $obj->setVar('field_description', Request::getString('field_description', '', 'POST'));
        if ($obj->getVar('field_config')) {
            $obj->setVar('field_type', Request::getCmd('field_type', '', 'POST'));
            if (Request::hasVar('field_valuetype', 'POST')) {
                $obj->setVar('field_valuetype', Request::getInt('field_valuetype', 0, 'POST'));
            }
            $options = $obj->getVar('field_options');

            $removeOptions = Request::getArray('removeOptions', [], 'POST');
            if (!empty($removeOptions)) {
                foreach ($removeOptions as $index) {
                    unset($options[$index]);
                }
                $redirect_to_edit = true;
            }

            $addOption = Request::getArray('addOption', [], 'POST');
            if (!empty($addOption)) {
                foreach ($addOption as $option) {
                    if (!is_array($option) || !is_scalar($option['key'] ?? '') || !is_scalar($option['value'] ?? null)
                        || empty($option['value'])) {
                        continue;
                    }
                    $options[$option['key']] = $option['value'];
                    $redirect_to_edit        = true;
                }
            }
            $obj->setVar('field_options', $options);
        }
        if ($obj->getVar('field_edit')) {
            $required = Request::getInt('field_required', 0, 'POST');
            $obj->setVar('field_required', $required); //0 = no, 1 = yes
            if (Request::hasVar('field_maxlength', 'POST')) {
                $obj->setVar('field_maxlength', Request::getInt('field_maxlength', 0, 'POST'));
            }
            if (Request::hasVar('field_default', 'POST')) {
                $field_default = $obj->getValueForSave(Request::getVar('field_default', null, 'POST'));
                //Check for multiple selections
                if (is_array($field_default)) {
                    $obj->setVar('field_default', serialize($field_default));
                } else {
                    $obj->setVar('field_default', $field_default);
                }
            }
        }

        if ($obj->getVar('field_show')) {
            $obj->setVar('field_weight', Request::getInt('field_weight', 0, 'POST'));
            $obj->setVar('cat_id', Request::getInt('field_category', 0, 'POST'));
        }
        if (Request::hasVar('step_id', 'POST')) {
            $obj->setVar('step_id', Request::getInt('step_id', 0, 'POST'));
        }
        if ($profilefield_handler->insert($obj)) {
            /** @var XoopsGroupPermHandler $groupperm_handler */
            $groupperm_handler = xoops_getHandler('groupperm');

            $perm_arr = [];
            if ($obj->getVar('field_show')) {
                $perm_arr[] = 'profile_show';
                $perm_arr[] = 'profile_visible';
            }
            if ($obj->getVar('field_edit')) {
                $perm_arr[] = 'profile_edit';
            }
            if ($obj->getVar('field_edit') || $obj->getVar('field_show')) {
                $perm_arr[] = 'profile_search';
            }
            if (count($perm_arr) > 0) {
                foreach ($perm_arr as $perm) {
                    $criteria = new CriteriaCompo(new Criteria('gperm_name', $perm));
                    $criteria->add(new Criteria('gperm_itemid', (int) $obj->getVar('field_id')));
                    $criteria->add(new Criteria('gperm_modid', (int) $GLOBALS['xoopsModule']->getVar('mid')));
                    $permGroups = Request::getArray($perm, [], 'POST');
                    if (!empty($permGroups)) {
                        $perms = $groupperm_handler->getObjects($criteria);
                        if (count($perms) > 0) {
                            foreach (array_keys($perms) as $i) {
                                $groups[$perms[$i]->getVar('gperm_groupid')] = & $perms[$i];
                            }
                        } else {
                            $groups = [];
                        }
                        foreach ($permGroups as $groupid) {
                            $groupid = (int) $groupid;
                            if (!isset($groups[$groupid])) {
                                $perm_obj = $groupperm_handler->create();
                                $perm_obj->setVar('gperm_name', $perm);
                                $perm_obj->setVar('gperm_itemid', (int) $obj->getVar('field_id'));
                                $perm_obj->setVar('gperm_modid', $GLOBALS['xoopsModule']->getVar('mid'));
                                $perm_obj->setVar('gperm_groupid', $groupid);
                                $groupperm_handler->insert($perm_obj);
                                unset($perm_obj);
                            }
                        }
                        $removed_groups = array_diff(array_keys($groups), $permGroups);
                        if (count($removed_groups) > 0) {
                            $criteria->add(new Criteria('gperm_groupid', array_map('intval', $removed_groups), 'IN'));
                            $groupperm_handler->deleteAll($criteria);
                        }
                        unset($groups);
                    } else {
                        $groupperm_handler->deleteAll($criteria);
                    }
                    unset($criteria);
                }
            }
            $url = $redirect_to_edit ? 'field.php?op=edit&amp;id=' . $obj->getVar('field_id') : 'field.php';
            redirect_header($url, 3, sprintf(_PROFILE_AM_SAVEDSUCCESS, _PROFILE_AM_FIELD));
        }
        include_once dirname(__DIR__) . '/include/forms.php';
        echo $obj->getHtmlErrors();
        $form = profile_getFieldForm($obj);
        $form->display();
        break;

    case 'save-option-strings':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('field.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        $obj = $profilefield_handler->get(Request::getInt('id', 0, 'POST'));
        if (!is_object($obj)) {
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        // Only keys the field already has, with text values: a nested array cannot be stored.
        $fieldOptions = array_intersect_key(
            array_filter(Request::getArray('field_options', [], 'POST'), 'is_scalar'),
            (array) $obj->getVar('field_options')
        );
        if (empty($fieldOptions)) { //If no option strings exist
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        $obj->setVar('field_options', $fieldOptions);
        if ($profilefield_handler->insert($obj)) {
            redirect_header('field.php', 2, sprintf(_PROFILE_AM_SAVEDSUCCESS, _PROFILE_AM_FIELD));
        }
        redirect_header('field.php', 2, implode(',', $obj->getErrors()));
        break;

    case 'delete':
        $obj = $profilefield_handler->get(Request::hasVar('id', 'POST') ? Request::getInt('id', 0, 'POST') : Request::getInt('id', 0, 'GET'));
        if (!is_object($obj)) {
            redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        if (!$obj->getVar('field_config')) {
            redirect_header('index.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
        }
        if (Request::getInt('ok', 0, 'POST') === 1) {
            if (!$GLOBALS['xoopsSecurity']->check()) {
                redirect_header('field.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
            }
            if ($profilefield_handler->delete($obj)) {
                redirect_header('field.php', 3, sprintf(_PROFILE_AM_DELETEDSUCCESS, _PROFILE_AM_FIELD));
            } else {
                echo $obj->getHtmlErrors();
            }
        } else {
            xoops_confirm(
                [
                    'ok' => 1,
                    'id' => $obj->getVar('field_id'),
                    'op' => 'delete',
                ],
                $_SERVER['REQUEST_URI'],
                sprintf(_PROFILE_AM_RUSUREDEL, profile_titleForHtml((string) $obj->getVar('field_title', 'n'))),
            );
        }
        break;

    case 'toggle':
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('field.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()));
        }
        $field_id = Request::getInt('field_id', 0, 'POST');
        if ($field_id > 0) {
            $field_required = Request::getInt('field_required', 0, 'POST');
            profile_visible_toggle($field_id, $field_required);
        }
        break;
}

if (isset($template_main)) {
    $GLOBALS['xoopsTpl']->display("db:{$template_main}");
}

/**
 * @param $field_id
 * @param $field_required
 */
function profile_visible_toggle($field_id, $field_required)
{
    $field_required = ($field_required == 1) ? 0 : 1;
    $this_handler   = xoops_getModuleHandler('field', 'profile');
    $obj            = $this_handler->get($field_id);
    if (!is_object($obj)) {
        redirect_header('field.php', 2, _PROFILE_AM_FIELDNOTCONFIGURABLE);
    }
    $obj->setVar('field_required', $field_required);
    if ($this_handler->insert($obj, true)) {
        redirect_header('field.php', 1, _PROFILE_AM_REQUIRED_TOGGLE_SUCCESS);
    } else {
        redirect_header('field.php', 1, _PROFILE_AM_REQUIRED_TOGGLE_FAILED);
    }
}

include_once __DIR__ . '/admin_footer.php';
