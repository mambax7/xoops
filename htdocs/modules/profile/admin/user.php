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
// for the delete below; XoopsPreload loads it only for an active module
include_once dirname(__DIR__) . '/preloads/core.php';
$op = Request::hasVar('op', 'POST') ? Request::getCmd('op', 'list', 'POST') : Request::getCmd('op', 'list', 'GET');
if ($op === 'editordelete') {
    $op = Request::hasVar('delete', 'POST') ? 'delete' : 'edit';
}
$isList = in_array($op, ['list'], true);
$moduleWorkspace->header($isList ? [['label' => _PROFILE_AM_ADDUSER, 'url' => 'user.php?op=new', 'icon' => 'plus', 'primary' => true]] : [], !$isList && 'order' !== $op);
$indexAdmin = \Xmf\Module\Admin::getInstance();
$indexAdmin->addItemButton(_PROFILE_AM_ADDUSER, 'user.php?op=new', 'add', '');
$moduleWorkspace->navigation($indexAdmin, basename(__FILE__));
if (!$moduleWorkspace->modern()) {
    echo $indexAdmin->renderButton('right', '');
}

/** @var XoopsMemberHandler $handler */
$handler = xoops_getHandler('member');

switch ($op) {
    default:
    case 'list':
        if ($moduleWorkspace->modern()) {
            $level    = Request::getString('level', '', 'GET');
            $criteria = new CriteriaCompo();
            if ('0' === $level) {
                $criteria->add(new Criteria('level', 0));
            } elseif ('1' === $level) {
                $criteria->add(new Criteria('level', 0, '>'));
            } else {
                $level = '';
            }
            $moduleWorkspace->queryTable(
                xoops_getHandler('user'),
                $criteria,
                'uid',
                [
                    'title'  => ['label' => _PROFILE_MI_USERS, 'field' => 'uname'],
                    'email'  => ['label' => _US_EMAIL, 'field' => 'email'],
                    'joined' => ['label' => _PROFILE_MI_JOINED, 'field' => 'user_regdate'],
                    'login'  => ['label' => _PROFILE_MI_LAST_LOGIN, 'field' => 'last_login'],
                    'level'  => ['label' => _PROFILE_MI_ACTIVE, 'field' => 'level'],
                ],
                static function (XoopsObject $user): array {
                    $id = (int) $user->getVar('uid');

                    return [
                        'id'       => $id,
                        'title'    => (string) $user->getVar('uname', 'n'),
                        'url'      => "user.php?op=edit&id=$id",
                        'subtitle' => (string) $user->getVar('name', 'n'),
                        'cells'    => [
                            'email'  => (string) $user->getVar('email', 'n'),
                            'joined' => formatTimestamp((int) $user->getVar('user_regdate'), 's'),
                            'login'  => (int) $user->getVar('last_login') > 0 ? formatTimestamp((int) $user->getVar('last_login'), 's') : _PROFILE_MI_NEVER,
                            'level'  => (int) $user->getVar('level') > 0 ? _YES : _NO,
                        ],
                        'actions'  => ['edit' => "user.php?op=edit&id=$id", 'delete' => "user.php?op=delete&id=$id"],
                    ];
                },
                ['item' => ['edit' => ['label' => _EDIT, 'icon' => 'pen'], 'delete' => ['label' => _DELETE, 'icon' => 'trash']]],
                ['level' => ['label' => _PROFILE_MI_ACTIVE, 'options' => ['' => _ALL, '1' => _YES, '0' => _NO], 'value' => $level]]
            );
            break;
        }
        include_once $GLOBALS['xoops']->path('/class/xoopsformloader.php');
        $form = new XoopsThemeForm(_PROFILE_AM_EDITUSER, 'form', 'user.php');
        $lastUid = \Xmf\Request::getInt('lastuid', 0, 'GET');
        $form->addElement(new XoopsFormSelectUser(_PROFILE_AM_SELECTUSER, 'id', false, $lastUid));
        $form->addElement(new XoopsFormHidden('op', 'editordelete'));
        $button_tray = new XoopsFormElementTray('');
        $button_tray->addElement(new XoopsFormButton('', 'edit', _EDIT, 'submit'));
        $button_tray->addElement(new XoopsFormButton('', 'delete', _DELETE, 'submit'));
        $form->addElement($button_tray);
        $form->display();
        // no break;
    case 'new':
        xoops_loadLanguage('main', $GLOBALS['xoopsModule']->getVar('dirname', 'n'));
        include_once dirname(__DIR__) . '/include/forms.php';
        $obj = $handler->createUser();
        $obj->setGroups([XOOPS_GROUP_USERS]);
        $form = profile_getUserForm($obj);
        $form->display();
        break;

    case 'edit':
        xoops_loadLanguage('main', $GLOBALS['xoopsModule']->getVar('dirname', 'n'));
        $editId = Request::hasVar('id', 'POST') ? Request::getInt('id', 0, 'POST') : Request::getInt('id', 0, 'GET');
        $obj = $handler->getUser($editId);
        if (!is_object($obj)) {
            redirect_header('user.php', 3, _US_NOEDITRIGHT);
        }
        if (in_array(XOOPS_GROUP_ADMIN, $obj->getGroups()) && !in_array(XOOPS_GROUP_ADMIN, $GLOBALS['xoopsUser']->getGroups())) {
            // If not webmaster trying to edit a webmaster - disallow
            redirect_header('user.php', 3, _US_NOEDITRIGHT);
        }
        include_once dirname(__DIR__) . '/include/forms.php';
        $form = profile_getUserForm($obj);
        $form->display();
        break;

    case 'save':
        xoops_loadLanguage('main', $GLOBALS['xoopsModule']->getVar('dirname', 'n'));
        if (!$GLOBALS['xoopsSecurity']->check()) {
            redirect_header('user.php', 3, _US_NOEDITRIGHT . '<br>' . implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
            exit;
        }

        // Dynamic fields
        /** @var  ProfileProfileHandler $profile_handler */
        $profile_handler = xoops_getModuleHandler('profile');
        // Get fields
        $fields     = $profile_handler->loadFields();
        $userfields = $profile_handler->getUserVars();
        // Get ids of fields that can be edited
        $editable_fields = profile_getEditableFieldIds($fields, $GLOBALS['xoopsUser']);

        $uid = Request::getInt('uid', 0, 'POST');
        if (!empty($uid)) {
            $user    = $handler->getUser($uid);
            if (!is_object($user)) {
                redirect_header('user.php', 3, _US_NOEDITRIGHT);
            }
            // Same rule as the edit form: only a webmaster may change a webmaster.
            if (in_array(XOOPS_GROUP_ADMIN, $user->getGroups()) && !in_array(XOOPS_GROUP_ADMIN, $GLOBALS['xoopsUser']->getGroups())) {
                redirect_header('user.php', 3, _US_NOEDITRIGHT);
            }
            $profile = $profile_handler->get($uid);
            if (!is_object($profile)) {
                $profile = $profile_handler->create();
                $profile->setVar('profile_id', $uid);
            }
        } else {
            $user    = $handler->createUser();
            $profile = $profile_handler->create();
            if (count($fields) > 0) {
                foreach (array_keys($fields) as $i) {
                    $fieldname = $fields[$i]->getVar('field_name');
                    if (in_array($fieldname, $userfields)
                        && !$profile_handler->_fHandler->isAccountControlVar($fieldname)) {
                        $default = $fields[$i]->getVar('field_default');
                        if ($default === '' || $default === null) {
                            continue;
                        }
                        $user->setVar($fieldname, $default);
                    }
                }
            }
            $user->setVar('user_regdate', time());
            $user->setVar('level', 1);
            $user->setVar('user_avatar', 'avatars/blank.gif');
        }
        $myts = \MyTextSanitizer::getInstance();
        $user->setVar('uname', Request::getString('uname', '', 'POST'));
        $user->setVar('email', Request::getString('email', '', 'POST'));
        if (Request::hasVar('level', 'POST') && $user->getVar('level') != Request::getInt('level', 0, 'POST')) {
            $newLevel = Request::getInt('level', 0, 'POST');
            $user->setVar('level', $newLevel);
        }
        xoops_load('xoopsuserutility');
        $password = $vpass = null;
        if (Request::getVar('password', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM) !== '') {
            $password = Request::getVar('password', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM);
            $vpass    = Request::getVar('vpass', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM);
            // validate() below reports a password that cannot be stored; it is not hashed here.
            if ('' === XoopsUserUtility::passwordProblem($password)) {
                $user->setVar('pass', password_hash($password, PASSWORD_DEFAULT));
            }
        } elseif ($user->isNew()) {
            $password = $vpass = '';
        }
        $stop = XoopsUserUtility::validate($user, $password, $vpass);

        $errors = [];
        if ($stop != '') {
            $errors[] = $stop;
        }

        // uname, email, level and pass are set (and validated) above; a field of that name must not override them.
        foreach (array_keys($fields) as $i) {
            $fieldname = $fields[$i]->getVar('field_name');
            if ($profile_handler->_fHandler->isAccountControlVar($fieldname)) {
                continue;
            }
            if (in_array($fields[$i]->getVar('field_id'), $editable_fields) && Request::hasVar($fieldname, 'POST')) {
                $fieldValue = Request::getVar($fieldname, null, 'POST');
                if (in_array($fieldname, $userfields)) {
                    $value = $fields[$i]->getValueForSave($fieldValue, $user->getVar($fieldname, 'n'));
                    $user->setVar($fieldname, $value);
                } else {
                    $value = $fields[$i]->getValueForSave($fieldValue, $profile->getVar($fieldname, 'n'));
                    $profile->setVar($fieldname, $value);
                }
            }
        }

        $new_groups = Request::getArray('groups', [], 'POST');

        if (count($errors) == 0) {
            if ($handler->insertUser($user)) {
                XoopsUserUtility::refreshSessionFingerprint($user);
                $profile->setVar('profile_id', $user->getVar('uid'));
                $profile_handler->insert($profile);
                include_once $GLOBALS['xoops']->path('/modules/system/constants.php');
                if ($gperm_handler->checkRight('system_admin', XOOPS_SYSTEM_GROUP, $GLOBALS['xoopsUser']->getGroups(), 1)) {
                    //Update group memberships
                    $cur_groups = $user->getGroups();

                    $added_groups   = array_diff($new_groups, $cur_groups);
                    $removed_groups = array_diff($cur_groups, $new_groups);

                    if (count($added_groups) > 0) {
                        foreach ($added_groups as $groupid) {
                            $handler->addUserToGroup($groupid, $user->getVar('uid'));
                        }
                    }
                    if (count($removed_groups) > 0) {
                        foreach ($removed_groups as $groupid) {
                            $handler->removeUsersFromGroup($groupid, [$user->getVar('uid')]);
                        }
                    }
                }
                XoopsLoad::load('XoopsCache');
                $queryCache = XoopsCache::delete('formselectuser');
                if ($user->isNew()) {
                    redirect_header('user.php?lastuid=' . $user->getVar('uid'), 2, _PROFILE_AM_USERCREATED, false);
                } else {
                    redirect_header('user.php?lastuid=' . $user->getVar('uid'), 2, _US_PROFUPDATED, false);
                }
            }
        } else {
            foreach ($errors as $err) {
                $user->setErrors($err);
            }
        }
        $user->setGroups($new_groups);
        include_once dirname(__DIR__) . '/include/forms.php';
        echo $user->getHtmlErrors();
        $form = profile_getUserForm($user, $profile);
        $form->display();
        break;

    case 'delete':
        $deleteId = Request::hasVar('id', 'POST') ? Request::getInt('id', 0, 'POST') : Request::getInt('id', 0, 'GET');
        if ($deleteId == $GLOBALS['xoopsUser']->getVar('uid')) {
            redirect_header('user.php', 2, _PROFILE_AM_CANNOTDELETESELF);
        }
        $obj    = $handler->getUser($deleteId);
        if (!is_object($obj)) {
            redirect_header('user.php', 3, _US_NOEDITRIGHT);
        }
        $groups = $obj->getGroups();
        if (in_array(XOOPS_GROUP_ADMIN, $groups)) {
            redirect_header('user.php', 3, _PROFILE_AM_CANNOTDELETEADMIN, false);
        }

        if (Request::getInt('ok', 0, 'POST') === 1) {
            if (!$GLOBALS['xoopsSecurity']->check()) {
                redirect_header('user.php', 3, implode(',', $GLOBALS['xoopsSecurity']->getErrors()), false);
            }
            // The profile row goes with the account: deleteUser() raises
            // core.behavior.user.delete, and this module's preload removes
            // the row once the account is gone. A refused account keeps it.
            if (!$handler->deleteUser($obj)) {
                // A refused delete (tokens, memberships or the row) does not
                // always leave an error on the object; say what failed.
                $errors = $obj->getErrors();
                // A translated pack may predate this constant, or carry the
                // _PROFILE_AM_DELETEFAILED name that 2.7.4-Beta2 shipped.
                $failed = match (true) {
                    defined('_PROFILE_AM_DELETE_FAILED') => _PROFILE_AM_DELETE_FAILED,
                    defined('_PROFILE_AM_DELETEFAILED')  => constant('_PROFILE_AM_DELETEFAILED'),
                    default                              => 'Deleting %s failed; the account was not removed',
                };
                xoops_error([] === $errors ? sprintf($failed, (string) $obj->getVar('uname')) : $errors);
            } else {
                // This page also opens while the module is inactive, and an
                // inactive module's preload is not loaded: run the cleanup
                // here as well. After the listener it finds no row.
                try {
                    ProfileCorePreload::eventCoreBehaviorUserDelete($obj);
                } catch (\Throwable) {
                    // The account is gone and the listener has reported what
                    // failed; a row that stays goes on the next module update.
                }
                redirect_header('user.php', 3, sprintf(_PROFILE_AM_DELETEDSUCCESS, $obj->getVar('uname') . ' (' . $obj->getVar('email') . ')'), false);
            }
        } else {
            xoops_confirm(
                [
                    'ok' => 1,
                    'id' => $deleteId,
                    'op' => 'delete',
                ],
                $_SERVER['REQUEST_URI'],
                sprintf(_PROFILE_AM_RUSUREDEL, $obj->getVar('uname') . ' (' . $obj->getVar('email') . ')'),
            );
        }
        break;
}

include_once __DIR__ . '/admin_footer.php';
//xoops_cp_footer();
