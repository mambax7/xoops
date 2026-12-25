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
 * @license             GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             profile
 * @since               2.3.0
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 * @author              Jan Pedersen
 * @author              trabis <lusopoemas@gmail.com>
 */

use Xmf\Request;

include __DIR__ . '/header.php';
require_once __DIR__ . '/include/functions.php';

if ($GLOBALS['xoopsUser']) {
    header('location: userinfo.php?uid= ' . $GLOBALS['xoopsUser']->getVar('uid'));
    exit();
}

$regOp = Request::getString('op', '', 'GET');
if ($regOp !== '' && in_array($regOp, ['actv', 'activate'])) {
    // Rebuild the query string before reflecting it into the Location header:
    // reflected verbatim, the attacker-controlled QUERY_STRING invites
    // cache-poisoning and phishing parameter injection. One shared
    // implementation: see xoops_rebuildQueryString() in include/file_safety.php
    // for the threat model.
    require_once XOOPS_ROOT_PATH . '/include/file_safety.php';
    header('location: ./activate.php' . xoops_rebuildQueryString($_SERVER['QUERY_STRING'] ?? ''));
    exit();
}

xoops_load('XoopsUserUtility');
$myts = \MyTextSanitizer::getInstance();

/** @var XoopsConfigHandler $config_handler */
$config_handler             = xoops_getHandler('config');
$GLOBALS['xoopsConfigUser'] = $config_handler->getConfigsByCat(XOOPS_CONF_USER);
if (empty($GLOBALS['xoopsConfigUser']['allow_register'])) {
    redirect_header('index.php', 6, _US_NOREGISTER);
}

// get the key we need to access our 'op' in $_POST
// if this key is not set, empty $_POST since this is a new registration and
// no legitimate data would be there.
$opkey = 'profile_opname';
if (isset($_SESSION[$opkey])) {
    $current_opname = $_SESSION[$opkey];
    unset($_SESSION[$opkey]);
    if (!Request::hasVar($current_opname, 'POST')) {
        $_POST = [];
    }
} else {
    $_POST          = [];
    $current_opname = 'op'; // does not matter, it isn't there
}

$op           = !Request::hasVar($current_opname, 'POST') ? 'register' : Request::getString($current_opname, '', 'POST');
$current_step = Request::getInt('step', 0, 'POST');

// The newly introduced variable $_SESSION['profile_post'] is contaminated by $_POST, thus we use an old vaiable to hold uid parameter
$uid = !empty($_SESSION['profile_register_uid']) ? (int) $_SESSION['profile_register_uid'] : 0;

// First step is already secured by with the captcha Token so lets check the others
if ($current_step > 0 && !$GLOBALS['xoopsSecurity']->check()) {
    redirect_header('user.php', 5, _PROFILE_MA_EXPIRED);
}
// A POST completes the form this session rendered last (step N posts form N-1):
// the posted number cannot skip ahead to fields of a step never shown.
if ($current_step > 0 && $current_step > (int) ($_SESSION['profile_register_shown'] ?? -1) + 1) {
    redirect_header('register.php', 5, _PROFILE_MA_EXPIRED);
}

$criteria = new CriteriaCompo();
$criteria->setSort('step_order');
$regstep_handler = xoops_getModuleHandler('regstep');

if (!$steps = $regstep_handler->getAll($criteria, null, false, false)) {
    redirect_header(XOOPS_URL . '/', 6, _PROFILE_MA_NOSTEPSAVAILABLE);
}

foreach (array_keys($steps) as $key) {
    $steps[$key]['step_no'] = $key + 1;
    $steps[$key]['step_name'] = profile_resolveLang((string) $steps[$key]['step_name']);
    $steps[$key]['step_desc'] = profile_resolveLang((string) $steps[$key]['step_desc']);
}

$GLOBALS['xoopsOption']['template_main'] = 'profile_register.tpl';
include $GLOBALS['xoops']->path('header.php');

$GLOBALS['xoopsTpl']->assign('steps', $steps);
$GLOBALS['xoopsTpl']->assign('lang_register_steps', _PROFILE_MA_REGISTER_STEPS);

$xoBreadcrumbs[] = [
    'link'  => XOOPS_URL . '/modules/' . $GLOBALS['xoopsModule']->getVar('dirname', 'n') . '/register.php',
    'title' => _PROFILE_MA_REGISTER,
];
if (isset($steps[$current_step])) {
    $xoBreadcrumbs[] = ['title' => profile_resolveLang((string) $steps[$current_step]['step_name'])];
}

/** @var XoopsMemberHandler $member_handler */
$member_handler  = xoops_getHandler('member');
$profile_handler = xoops_getModuleHandler('profile');

$fields     = $profile_handler->loadFields();
$userfields = $profile_handler->getUserVars();
// Never written through a profile field: neither a default nor a posted value.
$protected  = $profile_handler->_fHandler->getProtectedUserVars();

if ($uid == 0) {
    // No user yet? Create one and set default values.
    $newuser = $member_handler->createUser();
    $profile = $profile_handler->create();
    if (count($fields) > 0) {
        foreach (array_keys($fields) as $i) {
            $fieldname = $fields[$i]->getVar('field_name');
            if (in_array($fieldname, $userfields) && !in_array(strtolower(trim((string) $fieldname)), $protected, true)) {
                $default = $fields[$i]->getVar('field_default');
                if ($default === '' || $default === null) {
                    continue;
                }
                $newuser->setVar($fieldname, $default);
            }
        }
    }
} else {
    // We already have a user? Just load it! Security is handled by token so there is no fake uid here.
    $newuser = $member_handler->getUser($uid);
    $profile = $profile_handler->get($uid);
}

// Let's merge current $_POST  with $_SESSION['profile_post'] so we can have access to info submited in previous steps
// Get all fields that we can expect from a $_POST inlcuding our private '_message_'
$fieldnames = [];
foreach (array_keys($fields) as $i) {
    $fieldnames[] = $fields[$i]->getVar('field_name');
}
$fieldnames   = array_merge($fieldnames, $userfields);
$fieldnames[] = '_message_';

// Get $_POST that matches above criteria, we do not need to store step, tokens, etc
$postfields = [];
foreach ($fieldnames as $fieldname) {
    if (Request::hasVar($fieldname, 'POST')) {
        // The password is hashed and validated exactly as typed at the save
        // step, so it must not be tag-stripped or trimmed on the way through
        // the session like the other fields.
        $postfields[$fieldname] = ('pass' === $fieldname || 'vpass' === $fieldname)
            ? Request::getVar($fieldname, '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM)
            : Request::getVar($fieldname, '', 'POST');
    }
}

if ($current_step == 0) {
    // Reset any previous session for first step
    $_SESSION['profile_post']               = [];
    $_SESSION['profile_register_uid']       = null;
    $_SESSION['profile_register_validated'] = false;
} else {
    // Merge current $_POST  with $_SESSION['profile_post']; the session copy is
    // null once a flow has finished, or absent when a later step arrives first.
    $_SESSION['profile_post'] = array_merge($_SESSION['profile_post'] ?? [], $postfields);
    $_POST                    = array_merge($_SESSION['profile_post'], $_POST);
}

// Set vars from $_POST/$_SESSION['profile_post']
// Only fields of the steps this visitor has been shown (step N posts after steps 0..N-1):
// a field on no registration step, or on a later one, is never written from the request.
$reachedStepIds = array_map('intval', array_column(array_slice($steps, 0, max(0, $current_step)), 'step_id'));
foreach (array_keys($fields) as $field) {
    // Column names are case-insensitive: a field named PASS writes pass.
    if (!Request::hasVar($field, 'POST') || in_array(strtolower(trim((string) $field)), $protected, true)
        || !in_array((int) $fields[$field]->getVar('step_id'), $reachedStepIds, true)) {
        continue;
    }

    $value = $fields[$field]->getValueForSave(Request::getVar($field, '', 'POST'));
    if (in_array($field, $userfields)) {
        $newuser->setVar($field, $value);
    } else {
        $profile->setVar($field, $value);
    }
}

$stop = '';

// Required fields of the step being posted (step N posts the form of steps[N-1]),
// never of whichever form this session rendered last.
if ($current_step > 0 && isset($steps[$current_step - 1])) {
    $postedStepId = (int) $steps[$current_step - 1]['step_id'];
    foreach ($fields as $name => $field) {
        if ((int) $field->getVar('step_id') !== $postedStepId || !$field->getVar('field_required') || $field->isAccountControl()) {
            continue;
        }
        if (!Request::hasVar($name, 'POST') || empty(Request::getVar($name, '', 'POST'))) {
            $stop .= sprintf(_FORM_ENTER, profile_titleForHtml((string) $field->getVar('field_title', 'n'))) . '<br>';
        }
    }
}

// Check user data at first step
if ($current_step == 1) {
    $uname      = Request::getString('uname', '', 'POST');
    $email      = Request::getEmail('email', '', 'POST');
    $url        = Request::getUrl('url', '', 'POST');
    $pass       = Request::getVar('pass', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM);
    $vpass      = Request::getVar('vpass', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM);
    $agree_disc = Request::getInt('agree_disc', 0, 'POST') ? 1 : 0;


    if ($GLOBALS['xoopsConfigUser']['reg_dispdsclmr'] != 0 && $GLOBALS['xoopsConfigUser']['reg_disclaimer'] !== '') {
        if (empty($agree_disc)) {
            $stop .= _US_UNEEDAGREE . '<br>';
        }
    }

    $newuser->setVar('uname', $uname);
    $newuser->setVar('email', $email);
    // validate() below reports a password that cannot be stored; it is not hashed here.
    $newuser->setVar('pass', ($pass && '' === XoopsUserUtility::passwordProblem($pass)) ? password_hash($pass, PASSWORD_DEFAULT) : '');
    $stop .= XoopsUserUtility::validate($newuser, $pass, $vpass);

    xoops_load('XoopsCaptcha');
    $xoopsCaptcha = XoopsCaptcha::getInstance();
    if (!$xoopsCaptcha->verify()) {
        $stop .= $xoopsCaptcha->getMessage();
    }
    // Remembered so the save step can tell a request that passed this step
    // from one that merely claims a later step number.
    $_SESSION['profile_register_validated'] = ('' === $stop);
}

// If the last step required SAVE or if we're on the last step then we will insert/update user on database
if ($current_step > 0 && empty($stop) && (!empty($steps[$current_step - 1]['step_save']) || !isset($steps[$current_step]))) {
    if ($GLOBALS['xoopsModuleConfig']['profileCaptchaAfterStep1'] == 1 && $current_step > 1) {
        xoops_load('XoopsCaptcha');
        $xoopsCaptcha2 = XoopsCaptcha::getInstance();
        if (!$xoopsCaptcha2->verify()) {
            $stop .= $xoopsCaptcha2->getMessage();
        }
    }

    if (empty($stop)) {
        $isNew = $newuser->isNew();

        //Did you create a user already? If not, then let us set some extra info
        if ($isNew) {
            $uname = Request::getString('uname', '', 'POST');
            $email = Request::getEmail('email', '', 'POST');
            $url   = Request::getUrl('url', '', 'POST');
            $pass  = Request::getVar('pass', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM);
            $newuser->setVar('uname', $uname);
            $newuser->setVar('email', $email);
            $storable = $pass && '' === XoopsUserUtility::passwordProblem($pass);
            $newuser->setVar('pass', $storable ? password_hash($pass, PASSWORD_DEFAULT) : '');
            // The step number is supplied by the client, so this request may
            // never have passed step 1, or may carry different identity values
            // now. Check both at the point of insertion.
            if (empty($_SESSION['profile_register_validated'])) {
                $stop .= _US_REGISTERNG . '<br>';
            } else {
                $vpass = Request::getVar('vpass', $pass, 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM);
                $stop .= XoopsUserUtility::validate($newuser, $pass, $vpass);
            }
            $actkey = bin2hex(random_bytes(4));
            $newuser->setVar('actkey', $actkey, true);
            $newuser->setVar('user_regdate', time(), true);
            $newuser->setVar('uorder', $GLOBALS['xoopsConfig']['com_order'], true);
            $newuser->setVar('umode', $GLOBALS['xoopsConfig']['com_mode'], true);
            $newuser->setVar('theme', $GLOBALS['xoopsConfig']['theme_set'], true);
            $newuser->setVar('user_avatar', 'avatars/blank.gif', true);
            if ($GLOBALS['xoopsConfigUser']['activation_type'] == 1) {
                $newuser->setVar('level', 1, true);
            } else {
                $newuser->setVar('level', 0, true);
            }
        }

        // Insert/update user and check if we have succeded
        if ('' !== $stop) {
            // Validation above failed: fall through to redisplay the form.
        } elseif (!$member_handler->insertUser($newuser)) {
            $stop .= _US_REGISTERNG . '<br>';
            $stop .= implode('<br>', $newuser->getErrors());
        } else {
            // User inserted! Now insert custom profile fields
            $profile->setVar('profile_id', $newuser->getVar('uid'));
            $profile_handler->insert($profile);

            // We are good! If this is 'was' a new user then we handle notification
            if ($isNew) {
                if ($GLOBALS['xoopsConfigUser']['new_user_notify'] == 1 && !empty($GLOBALS['xoopsConfigUser']['new_user_notify_group'])) {
                    $xoopsMailer = xoops_getMailer();
                    $xoopsMailer->reset();
                    $xoopsMailer->useMail();
                    $xoopsMailer->setToGroups($member_handler->getGroup($GLOBALS['xoopsConfigUser']['new_user_notify_group']));
                    $xoopsMailer->setFromEmail($GLOBALS['xoopsConfig']['adminmail']);
                    $xoopsMailer->setFromName($GLOBALS['xoopsConfig']['sitename']);
                    $xoopsMailer->setSubject(sprintf(_US_NEWUSERREGAT, $GLOBALS['xoopsConfig']['sitename']));
                    $xoopsMailer->setBody(sprintf(_US_HASJUSTREG, $newuser->getVar('uname')));
                    $xoopsMailer->send(true);
                }

                $message = '';
                if (!$member_handler->addUserToGroup(XOOPS_GROUP_USERS, $newuser->getVar('uid'))) {
                    $message = _PROFILE_MA_REGISTER_NOTGROUP . '<br>';
                } else {
                    if ($GLOBALS['xoopsConfigUser']['activation_type'] == 1) {
                        XoopsUserUtility::sendWelcome($newuser);
                    } else {
                        if ($GLOBALS['xoopsConfigUser']['activation_type'] == 0) {
                            $xoopsMailer = xoops_getMailer();
                            $xoopsMailer->reset();
                            $xoopsMailer->useMail();
                            $xoopsMailer->setTemplate('register.tpl');
                            $xoopsMailer->assign('SITENAME', $GLOBALS['xoopsConfig']['sitename']);
                            $xoopsMailer->assign('ADMINMAIL', $GLOBALS['xoopsConfig']['adminmail']);
                            $xoopsMailer->assign('SITEURL', XOOPS_URL . '/');
                            $xoopsMailer->assign('X_UPASS', Request::getVar('vpass', '', 'POST', 'string', Request::MASK_ALLOW_RAW | Request::MASK_NO_TRIM)); //i$_POST['vpass']);
                            $xoopsMailer->setToUsers($newuser);
                            $xoopsMailer->setFromEmail($GLOBALS['xoopsConfig']['adminmail']);
                            $xoopsMailer->setFromName($GLOBALS['xoopsConfig']['sitename']);
                            $xoopsMailer->setSubject(sprintf(_US_USERKEYFOR, $newuser->getVar('uname')));
                            if (!$xoopsMailer->send(true)) {
                                $_SESSION['profile_post']['_message_'] = 0;
                            } else {
                                $_SESSION['profile_post']['_message_'] = 1;
                            }
                        } else {
                            if ($GLOBALS['xoopsConfigUser']['activation_type'] == 2) {
                                $xoopsMailer = xoops_getMailer();
                                $xoopsMailer->reset();
                                $xoopsMailer->useMail();
                                $xoopsMailer->setTemplate('adminactivate.tpl');
                                $xoopsMailer->assign('USERNAME', $newuser->getVar('uname'));
                                $xoopsMailer->assign('USEREMAIL', $newuser->getVar('email'));
                                $xoopsMailer->assign('USERACTLINK', XOOPS_URL . '/modules/' . $GLOBALS['xoopsModule']->getVar('dirname', 'n') . '/activate.php?id=' . $newuser->getVar('uid') . '&actkey=' . $newuser->getVar('actkey', 'n'));
                                $xoopsMailer->assign('SITENAME', $GLOBALS['xoopsConfig']['sitename']);
                                $xoopsMailer->assign('ADMINMAIL', $GLOBALS['xoopsConfig']['adminmail']);
                                $xoopsMailer->assign('SITEURL', XOOPS_URL . '/');
                                $xoopsMailer->setToGroups($member_handler->getGroup($GLOBALS['xoopsConfigUser']['activation_group']));
                                $xoopsMailer->setFromEmail($GLOBALS['xoopsConfig']['adminmail']);
                                $xoopsMailer->setFromName($GLOBALS['xoopsConfig']['sitename']);
                                $xoopsMailer->setSubject(sprintf(_US_USERKEYFOR, $newuser->getVar('uname')));
                                if (!$xoopsMailer->send()) {
                                    $_SESSION['profile_post']['_message_'] = 2;
                                } else {
                                    $_SESSION['profile_post']['_message_'] = 3;
                                }
                            }
                        }
                    }
                }
                if ($message) {
                    $GLOBALS['xoopsTpl']->append('confirm', $message);
                }
                $_SESSION['profile_register_uid'] = $newuser->getVar('uid');
                // The step-1 record authorises exactly one insert.
                $_SESSION['profile_register_validated'] = false;
            }
        }
    }
}

if (!empty($stop) || isset($steps[$current_step])) {
    include_once __DIR__ . '/include/forms.php';
    $current_step = empty($stop) ? $current_step : $current_step - 1;
    // Furthest form shown in this flow; step 0 starts a new flow.
    $_SESSION['profile_register_shown'] = 0 === $current_step
        ? 0 : max($current_step, (int) ($_SESSION['profile_register_shown'] ?? 0));
    $reg_form     = profile_getRegisterForm($newuser, $profile, $steps[$current_step]);
    $reg_form->assign($GLOBALS['xoopsTpl']);
    $GLOBALS['xoopsTpl']->assign('current_step', $current_step);
    $GLOBALS['xoopsTpl']->assign('stop', $stop);
} else {
    // No errors and no more steps, finish
    $GLOBALS['xoopsTpl']->assign('finish', _PROFILE_MA_REGISTER_FINISH);
    $GLOBALS['xoopsTpl']->assign('current_step', -1);
    if ($GLOBALS['xoopsConfigUser']['activation_type'] == 1 && !empty($_SESSION['profile_post']['pass'])) {
        $GLOBALS['xoopsTpl']->assign('finish_login', _PROFILE_MA_FINISH_LOGIN);
        $GLOBALS['xoopsTpl']->assign('finish_uname', $newuser->getVar('uname'));
        $GLOBALS['xoopsTpl']->assign('finish_pass', htmlspecialchars($_SESSION['profile_post']['pass'], ENT_QUOTES | ENT_HTML5));
    }
    if (isset($_SESSION['profile_post']['_message_'])) {
        //todo, if user is activated by admin, then we should inform it along with error messages.  _US_YOURREGMAILNG is not enough
        $messages = [_US_YOURREGMAILNG, _US_YOURREGISTERED, _US_YOURREGMAILNG, _US_YOURREGISTERED2];
        $GLOBALS['xoopsTpl']->assign('finish_message', $messages[$_SESSION['profile_post']['_message_']]);
    }
    $_SESSION['profile_post'] = null;
}

include __DIR__ . '/footer.php';
