<?php
/**
 * XOOPS Notifications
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
 * @package             kernel
 * @subpackage          Xoop Notifications Functions
 * @since               2.0.0
 * @author              Kazumi Ono (AKA onokazu) http://www.myweb.ne.jp/, http://jp.xoops.org/
 */

use Xmf\Request;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

// RMV-NOTIFY

// FIXME: Do some caching, so we don't retrieve the same category / event
// info many times.

/**
 * Preserve the information needed to render one notification per recipient locale.
 *
 * Module metadata historically materializes mail_subject constants immediately and
 * stores a concrete request-locale template directory. Retain the key when it can be
 * identified safely, and keep a logical module root so the mailer can choose a folder
 * later. Existing literal subjects remain valid when no unique key can be recovered.
 *
 * @param array<string,mixed> $event
 * @return array<string,mixed>
 */
function notificationPrepareMailEvent(
    array $event,
    string $dirname,
    ?XoopsRecipientMailResolver $resolver = null,
): array {
    require_once XOOPS_ROOT_PATH . '/class/language/RecipientMailResolver.php';

    if (null === $resolver) {
        $database = $GLOBALS['xoopsDB'] ?? null;
        if (!($database instanceof XoopsMySQLDatabase)) {
            $database = null;
        }
        $resolver = XoopsRecipientMailResolver::fromEnvironment(
            XOOPS_ROOT_PATH,
            (string) ($GLOBALS['xoopsConfig']['language'] ?? 'english'),
            $database,
        );
    }

    $subjectKey = trim((string) ($event['mail_subject_key'] ?? ''));
    if ('' === $subjectKey) {
        $subject = (string) ($event['mail_subject'] ?? '');
        $isOwnedToken = ('' !== $dirname && 1 === preg_match('/^_?(?:MI|MB|MD|AM)_[A-Z0-9_]+$/D', $subject))
            || ('' === $dirname && 1 === preg_match('/^_NOT_[A-Z0-9_]+$/D', $subject));
        $subjectKey = $isOwnedToken ? $subject : $resolver->inferSubjectKey($subject, $dirname);
    }

    $event['mail_template_dir'] = $dirname;
    $event['mail_subject_key'] = $subjectKey;

    return $event;
}

/**
 * Determine if notification is enabled for the selected module.
 *
 * @param  string $style     Subscription style: 'block' or 'inline'
 * @param  int    $module_id ID of the module  (default current module)
 * @return bool
 */
function notificationEnabled($style, $module_id = null)
{
    if (isset($GLOBALS['xoopsModuleConfig']['notification_enabled'])) {
        $status = $GLOBALS['xoopsModuleConfig']['notification_enabled'];
    } else {
        if (!isset($module_id)) {
            return false;
        }
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $module         = $module_handler->get($module_id);
        if (!empty($module) && $module->getVar('hasnotification') == 1) {
            /** @var XoopsConfigHandler $config_handler */
            $config_handler = xoops_getHandler('config');
            $config         = $config_handler->getConfigsByCat(0, $module_id);
            $status         = $config['notification_enabled'];
        } else {
            return false;
        }
    }
    include_once $GLOBALS['xoops']->path('include/notification_constants.php');
    if (($style === 'block') && ($status === XOOPS_NOTIFICATION_ENABLEBLOCK || $status === XOOPS_NOTIFICATION_ENABLEBOTH)) {
        return true;
    }

    return ($style === 'inline') && ($status === XOOPS_NOTIFICATION_ENABLEINLINE || $status === XOOPS_NOTIFICATION_ENABLEBOTH);
}

/**
 * Get an associative array of info for a particular notification
 * category in the selected module.  If no category is selected,
 * return an array of info for all categories.
 *
 * @param string $category_name
 * @param  int|null   $module_id ID of the module (default current module)
 *
 * @internal param string $name Category name (default all categories)
 * @return mixed
 */
function &notificationCategoryInfo($category_name = '', ?int $module_id = null)
{
    if (!isset($module_id)) {
        global $xoopsModule;
        $module_id = !empty($xoopsModule) ? $xoopsModule->getVar('mid') : 0;
        $module    = & $xoopsModule;
    } else {
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $module         = $module_handler->get($module_id);
    }

    if (!$module) {
        $ret = empty($category_name) ? [] : false;

        return $ret;
    }

    $not_config = &$module->getInfo('notification');
    if (empty($category_name)) {
        return $not_config['category'];
    }
    foreach ($not_config['category'] as $category) {
        if ($category['name'] == $category_name) {
            return $category;
        }
    }
    $ret = false;

    return $ret;
}

/**
 * Get associative array of info for the category to which comment events
 * belong.
 *
 * @todo This could be more efficient... maybe specify in
 *        $modversion['comments'] the notification category.
 *       This would also serve as a way to enable notification
 *        of comments, and also remove the restriction that
 *        all notification categories must have unique item_name. (TODO)
 *
 * @param  int $module_id ID of the module (default current module)
 * @return mixed            Associative array of category info
 */
function &notificationCommentCategoryInfo($module_id = null)
{
    $ret            = false;
    $all_categories = & notificationCategoryInfo('', $module_id);
    if (empty($all_categories)) {
        return $ret;
    }
    foreach ($all_categories as $category) {
        $all_events = & notificationEvents($category['name'], false, $module_id);
        if (empty($all_events)) {
            continue;
        }
        foreach ($all_events as $event) {
            if ($event['name'] === 'comment') {
                return $category;
            }
        }
    }

    return $ret;
}

// TODO: some way to include or exclude admin-only events...

/**
 * Get an array of info for all events (each event has associative array)
 * in the selected category of the selected module.
 *
 * @param  string $category_name Category name
 * @param  bool   $enabled_only  If true, return only enabled events
 * @param  int    $module_id     ID of the module (default current module)
 * @return mixed
 */
function &notificationEvents($category_name, $enabled_only, $module_id = null)
{
    if (!isset($module_id)) {
        global $xoopsModule;
        $module_id = !empty($xoopsModule) ? $xoopsModule->getVar('mid') : 0;
        $module    = & $xoopsModule;
    } else {
        /** @var XoopsModuleHandler $module_handler */
        $module_handler = xoops_getHandler('module');
        $module         = $module_handler->get($module_id);
    }
    $not_config     = $module->getInfo('notification');
    /** @var XoopsConfigHandler $config_handler */
    $config_handler = xoops_getHandler('config');
    $mod_config     = $config_handler->getConfigsByCat(0, $module_id);

    $category = & notificationCategoryInfo($category_name, $module_id);

    global $xoopsConfig;
    $event_array = [];

    $override_comment       = false;
    $override_commentsubmit = false;
    $override_bookmark      = false;

    foreach ($not_config['event'] as $event) {
        if ($event['category'] == $category_name) {
            $event = notificationPrepareMailEvent($event, (string) $module->getVar('dirname', 'n'));
            if (!$enabled_only || notificationEventEnabled($category, $event, $module)) {
                $event_array[] = $event;
            }
            if ($event['name'] === 'comment') {
                $override_comment = true;
            }
            if ($event['name'] === 'comment_submit') {
                $override_commentsubmit = true;
            }
            if ($event['name'] === 'bookmark') {
                $override_bookmark = true;
            }
        }
    }

    xoops_loadLanguage('notification');
    // Insert comment info if applicable

    if ($module->getVar('hascomments')) {
        $com_config = $module->getInfo('comments');
        if (!empty($category['item_name']) && $category['item_name'] == $com_config['itemName']) {
            $mail_template_dir = '';

            include_once $GLOBALS['xoops']->path('include/comment_constants.php');
            /** @var \XoopsConfigHandler $config_handler */
            $config_handler = xoops_getHandler('config');
            $com_config     = $config_handler->getConfigsByCat(0, $module_id);
            if (!$enabled_only) {
                $insert_comment = true;
                $insert_submit  = true;
            } else {
                $insert_comment = false;
                $insert_submit  = false;
                switch ($com_config['com_rule']) {
                    case XOOPS_COMMENT_APPROVENONE:
                        // comments disabled, no comment events
                        break;
                    case XOOPS_COMMENT_APPROVEALL:
                        // all comments are automatically approved, no 'submit'
                        if (!$override_comment) {
                            $insert_comment = true;
                        }
                        break;
                    case XOOPS_COMMENT_APPROVEUSER:
                    case XOOPS_COMMENT_APPROVEADMIN:
                        // comments first submitted, require later approval
                        if (!$override_comment) {
                            $insert_comment = true;
                        }
                        if (!$override_commentsubmit) {
                            $insert_submit = true;
                        }
                        break;
                }
            }
            if ($insert_comment) {
                $event = [
                    'name'              => 'comment',
                    'category'          => $category['name'],
                    'title'             => _NOT_COMMENT_NOTIFY,
                    'caption'           => _NOT_COMMENT_NOTIFYCAP,
                    'description'       => _NOT_COMMENT_NOTIFYDSC,
                    'mail_template_dir' => $mail_template_dir,
                    'mail_template'     => 'comment_notify',
                    'mail_subject'      => _NOT_COMMENT_NOTIFYSBJ,
                    'mail_subject_key'  => '_NOT_COMMENT_NOTIFYSBJ',
                ];
                if (!$enabled_only || notificationEventEnabled($category, $event, $module)) {
                    $event_array[] = $event;
                }
            }
            if ($insert_submit) {
                $event = [
                    'name'              => 'comment_submit',
                    'category'          => $category['name'],
                    'title'             => _NOT_COMMENTSUBMIT_NOTIFY,
                    'caption'           => _NOT_COMMENTSUBMIT_NOTIFYCAP,
                    'description'       => _NOT_COMMENTSUBMIT_NOTIFYDSC,
                    'mail_template_dir' => $mail_template_dir,
                    'mail_template'     => 'commentsubmit_notify',
                    'mail_subject'      => _NOT_COMMENTSUBMIT_NOTIFYSBJ,
                    'mail_subject_key'  => '_NOT_COMMENTSUBMIT_NOTIFYSBJ',
                    'admin_only'        => 1,
                ];
                if (!$enabled_only || notificationEventEnabled($category, $event, $module)) {
                    $event_array[] = $event;
                }
            }
        }
    }

    // Insert bookmark info if appropriate

    if (!empty($category['allow_bookmark'])) {
        if (!$override_bookmark) {
            $event = [
                'name'        => 'bookmark',
                'category'    => $category['name'],
                'title'       => _NOT_BOOKMARK_NOTIFY,
                'title_key'   => '_NOT_BOOKMARK_NOTIFY',
                'option_key'  => (string) ($category['bookmark_option_key'] ?? ''),
                'caption'     => _NOT_BOOKMARK_NOTIFYCAP,
                'description' => _NOT_BOOKMARK_NOTIFYDSC,
            ];
            if (!$enabled_only || notificationEventEnabled($category, $event, $module)) {
                $event_array[] = $event;
            }
        }
    }

    return $event_array;
}

/**
 * Determine whether a particular notification event is enabled.
 * Depends on module config options.
 *
 * @todo  Check that this works correctly for comment and other
 *   events which depend on additional config options...
 *
 * @param  array  $category Category info array
 * @param  array  $event    Event info array
 * @param  object $module   Module
 * @return bool
 **/
function notificationEventEnabled($category, $event, $module)
{
    /** @var XoopsConfigHandler $config_handler */
    $config_handler = xoops_getHandler('config');
    $mod_config     = $config_handler->getConfigsByCat(0, $module->getVar('mid'));

    if (is_array($mod_config['notification_events']) && $mod_config['notification_events'] != []) {
        $option_name = notificationGenerateConfig($category, $event, 'option_name');
        if (in_array($option_name, $mod_config['notification_events'])) {
            return true;
        }
        $notification_handler = xoops_getHandler('notification');
    }

    return false;
}

/**
 * Get associative array of info for the selected event in the selected
 * category (for the selected module).
 *
 * @param  string $category_name Notification category
 * @param  string $event_name    Notification event
 * @param  int    $module_id     ID of the module (default current module)
 * @return mixed
 */
function &notificationEventInfo($category_name, $event_name, $module_id = null)
{
    $all_events = & notificationEvents($category_name, false, $module_id);
    foreach ($all_events as $event) {
        if ($event['name'] == $event_name) {
            return $event;
        }
    }
    $ret = false;

    return $ret;
}

/**
 * Get an array of associative info arrays for subscribable categories
 * for the selected module.
 *
 * @param  int|null $module_id ID of the module
 * @return mixed
 */

function &notificationSubscribableCategoryInfo(?int $module_id = null)
{
    $all_categories = & notificationCategoryInfo('', $module_id);

    // FIXME: better or more standardized way to do this?
    $script_url  = explode('/', $_SERVER['PHP_SELF']);
    $script_name = $script_url[count($script_url) - 1];

    $sub_categories = [];
    if (null != $all_categories) {
        foreach ($all_categories as $category) {
            // Check the script name
            $subscribe_from = $category['subscribe_from'];
            if (!is_array($subscribe_from)) {
                if ($subscribe_from === '*') {
                    $subscribe_from = [
                        $script_name,
                    ];
                    // FIXME: this is just a hack: force a match
                } else {
                    $subscribe_from = [
                        $subscribe_from,
                    ];
                }
            }
            if (!in_array($script_name, $subscribe_from)) {
                continue;
            }
            // If 'item_name' is missing, automatic match.  Otherwise,
            // check if that argument exists...
            if (empty($category['item_name'])) {
                $category['item_name'] = '';
                $category['item_id']   = 0;
                $sub_categories[]      = $category;
            } else {
                $item_name = $category['item_name'];
                $id        = ($item_name != '' && Request::hasVar($item_name, 'GET')) ? Request::getInt($item_name, 0, 'GET') : 0;
                if ($id > 0) {
                    $category['item_id'] = $id;
                    $sub_categories[]    = $category;
                }
            }
        }
    }
    return $sub_categories;
}

/**
 * Generate module config info for a particular category, event pair.
 * The selectable config options are given names depending on the
 * category and event names, and the text depends on the category
 * and event titles.  These are pieced together in this function in
 * case we wish to alter the syntax.
 *
 * @param  array  $category Array of category info
 * @param  array  $event    Array of event info
 * @param  string $type     The particular name to generate
 *                          return string
 *                          *
 *
 * @return bool|string
 */
function notificationGenerateConfig($category, $event, $type)
{
    switch ($type) {
        case 'option_value':
        case 'name':
            return 'notify:' . $category['name'] . '-' . $event['name'];
            break;
        case 'option_name':
            return $category['name'] . '-' . $event['name'];
            break;
        default:
            return false;
            break;
    }
}

if (!function_exists('xoops_notification_selection')) {
    /**
     * Reduce a posted notification selection to positive integer ids.
     *
     * The notification list posts del_not[<module id>][] = <notification id>.
     * A module key or notification id is kept only when it is a positive int
     * or a canonical positive-integer string (digits only, no sign, leading
     * zero, padding, decimal point or exponent, at most 18 digits). Anything
     * else is dropped rather than cast: (int) would turn "12junk" into 12,
     * "1.9" into 1 and "1e3" into 1000.
     *
     * @param mixed $raw posted del_not value
     * @return array<int, array<int, int>> notification ids grouped by module id
     */
    function xoops_notification_selection($raw): array
    {
        $positiveId = static function ($value): int {
            if (is_int($value)) {
                return $value > 0 ? $value : 0;
            }
            if (is_string($value) && 1 === preg_match('/^[1-9][0-9]{0,17}\z/', $value)) {
                return (int) $value;
            }

            return 0;
        };

        $selection = [];
        if (!is_array($raw)) {
            return $selection;
        }
        foreach ($raw as $moduleId => $list) {
            $moduleId = $positiveId($moduleId);
            if (0 === $moduleId || !is_array($list)) {
                continue;
            }
            foreach ($list as $notificationId) {
                $notificationId = $positiveId($notificationId);
                if (0 !== $notificationId) {
                    $selection[$moduleId][] = $notificationId;
                }
            }
        }

        return $selection;
    }
}

if (!function_exists('xoops_notification_confirm_fields')) {
    /**
     * Flatten a notification selection into confirmation-form hidden fields.
     *
     * Each id becomes a del_not[<module id>][<n>] field, so the posted form
     * decodes back into the same selection for xoops_notification_selection().
     *
     * @param array<int, array<int, int>> $selection output of xoops_notification_selection()
     * @return array<string, int> hidden field name => notification id
     */
    function xoops_notification_confirm_fields(array $selection): array
    {
        $fields = [];
        foreach ($selection as $moduleId => $notificationIds) {
            foreach (array_values($notificationIds) as $n => $notificationId) {
                $fields['del_not[' . (int) $moduleId . '][' . $n . ']'] = (int) $notificationId;
            }
        }

        return $fields;
    }
}
