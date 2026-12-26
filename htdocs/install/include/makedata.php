<?php
/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
*/
/**
 * Installer data generation file
 *
 * See the enclosed file license.txt for licensing information.
 * If you did not receive this file, get it at https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package             installer
 * @since               2.3.0
 * @author              Haruki Setoyama <haruki@planewave.org>
 * @author              Kazumi Ono <webmaster@myweb.ne.jp>
 * @author              Skalpa Keo <skalpa@xoops.org>
 * @author              Taiwen Jiang <phppp@users.sourceforge.net>
 * @author              DuGris (aka L. JEN) <dugris@frxoops.org>
 * @param $dbm
 * @return bool
 */
// RMV
// TODO: Shouldn't we insert specific field names??  That way we can use
// the defaults specified in the database...!!!! (and don't have problem
// of missing fields in install file, when add new fields to database)

require_once XOOPS_ROOT_PATH . '/modules/system/include/menu_seed.php';

// The installer skips include/functions.php, but System metadata and its
// editor dependencies still need the class-loader wrapper.
if (!function_exists('xoops_load')) {
    function xoops_load($name, $type = 'core')
    {
        return XoopsLoad::load($name, $type);
    }
}

function make_groups($dbm)
{
    $grpCols = ' (groupid, name, description, group_type)';
    $groups['XOOPS_GROUP_ADMIN']     = $dbm->insert('groups', $grpCols . " VALUES (1, '_DEFAULT_GROUP_WEBMASTERS', '_DEFAULT_GROUP_WEBMASTERS_DESC', 'Admin')");
    $groups['XOOPS_GROUP_USERS']     = $dbm->insert('groups', $grpCols . " VALUES (2, '_DEFAULT_GROUP_USERS', '_DEFAULT_GROUP_USERS_DESC', 'User')");
    $groups['XOOPS_GROUP_ANONYMOUS'] = $dbm->insert('groups', $grpCols . " VALUES (3, '_DEFAULT_GROUP_ANONYMOUS', '_DEFAULT_GROUP_ANONYMOUS_DESC', 'Anonymous')");
    if (!$groups['XOOPS_GROUP_ADMIN'] || !$groups['XOOPS_GROUP_USERS'] || !$groups['XOOPS_GROUP_ANONYMOUS']) {
        return false;
    }

    return $groups;
}

/**
 * Seed protected front-end menus for a fresh install.
 *
 * @param Db_manager         $dbm
 * @param array<string, int> $groups
 * @param int                $moduleId
 *
 * @return bool
 */
function system_menu_install_seed_defaults($dbm, array $groups, int $moduleId): bool
{
    $seed = system_menu_get_seed_definitions();
    $groupMap = [
        'admin'     => (int) $groups['XOOPS_GROUP_ADMIN'],
        'users'     => (int) $groups['XOOPS_GROUP_USERS'],
        'anonymous' => (int) $groups['XOOPS_GROUP_ANONYMOUS'],
    ];
    $categoryIds = [];

    foreach ($seed['categories'] as $key => $definition) {
        $categoryId = $dbm->insert(
            'menuscategory',
            ' (`category_title`, `category_prefix`, `category_suffix`, `category_url`, `category_target`, `category_position`, `category_protected`, `category_active`) VALUES ('
            . "'" . addslashes($definition['title']) . "', "
            . "'" . addslashes($definition['prefix']) . "', "
            . "'" . addslashes($definition['suffix']) . "', "
            . "'" . addslashes($definition['url']) . "', "
            . (int) $definition['target'] . ', '
            . (int) $definition['position'] . ', '
            . (int) $definition['protected'] . ', '
            . (int) $definition['active']
            . ')'
        );
        if (false === $categoryId) {
            trigger_error(
                sprintf('Failed to seed menu category "%s" during install.', $definition['title']),
                E_USER_WARNING
            );
            return false;
        }
        $categoryIds[$key] = (int) $categoryId;

        foreach (system_menu_map_group_keys($definition['group_keys'], $groupMap) as $groupId) {
            if (false === $dbm->insert(
                'group_permission',
                ' (gperm_id, gperm_groupid, gperm_itemid, gperm_modid, gperm_name) VALUES (0, ' . $groupId . ', ' . (int) $categoryId . ', ' . $moduleId . ", 'menus_category_view')"
            )) {
                trigger_error(
                    sprintf('Failed to seed menu category permissions for "%s" during install.', $definition['title']),
                    E_USER_WARNING
                );
                return false;
            }
        }
    }

    foreach ($seed['items'] as $definition) {
        $itemId = $dbm->insert(
            'menusitems',
            ' (`items_pid`, `items_cid`, `items_title`, `items_prefix`, `items_suffix`, `items_url`, `items_target`, `items_position`, `items_protected`, `items_active`) VALUES ('
            . (int) $definition['pid'] . ', '
            . $categoryIds['account'] . ', '
            . "'" . addslashes($definition['title']) . "', "
            . "'" . addslashes($definition['prefix']) . "', "
            . "'" . addslashes($definition['suffix']) . "', "
            . "'" . addslashes($definition['url']) . "', "
            . (int) $definition['target'] . ', '
            . (int) $definition['position'] . ', '
            . (int) $definition['protected'] . ', '
            . (int) $definition['active']
            . ')'
        );
        if (false === $itemId) {
            trigger_error(
                sprintf('Failed to seed menu item "%s" during install.', $definition['title']),
                E_USER_WARNING
            );
            return false;
        }

        foreach (system_menu_map_group_keys($definition['group_keys'], $groupMap) as $groupId) {
            if (false === $dbm->insert(
                'group_permission',
                ' (gperm_id, gperm_groupid, gperm_itemid, gperm_modid, gperm_name) VALUES (0, ' . $groupId . ', ' . (int) $itemId . ', ' . $moduleId . ", 'menus_items_view')"
            )) {
                trigger_error(
                    sprintf('Failed to seed menu item permissions for "%s" during install.', $definition['title']),
                    E_USER_WARNING
                );
                return false;
            }
        }
    }

    return true;
}

/**
 * Add the menusitems -> menuscategory foreign key during fresh install.
 *
 * The install SQL in sql/mysql.structure.sql cannot carry this FK inline
 * because SqlUtility::prefixQuery() only rewrites the leading table name
 * and does not rewrite REFERENCES targets inside CREATE TABLE bodies.
 * Running a prefixed ALTER TABLE ADD CONSTRAINT after the menu tables are
 * created and seeded keeps fresh-install schema in parity with the runtime
 * system-module upgrade path in modules/system/include/update.php
 * (see system_menu_create_tables()).
 *
 * Idempotent: returns true early if the FK already exists. Non-fatal on
 * failure — the caller continues and the next system module upgrade
 * retries the add via the same constraint name.
 *
 * @param Db_manager $dbm
 *
 * @return bool true on success or already-present, false if the ALTER failed
 */
function system_menu_install_add_category_fk($dbm): bool
{
    $db        = $dbm->db;
    $itemTable = $db->prefix('menusitems');
    $catTable  = $db->prefix('menuscategory');
    $fkName    = $db->prefix('fk_items_category');

    $result = $db->query(
        'SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS'
        . ' WHERE CONSTRAINT_NAME = ' . $db->quote($fkName)
        . ' AND TABLE_NAME = ' . $db->quote($itemTable)
        . ' AND TABLE_SCHEMA = DATABASE()'
    );
    if ($db->isResultSet($result) && ($result instanceof \mysqli_result) && $db->getRowsNum($result) > 0) {
        return true;
    }

    $sql = 'ALTER TABLE `' . $itemTable . '` ADD CONSTRAINT `' . $fkName . '`'
         . ' FOREIGN KEY (`items_cid`) REFERENCES `' . $catTable . '` (`category_id`)'
         . ' ON DELETE CASCADE';
    if (false === $db->exec($sql)) {
        trigger_error(
            'Failed to add menusitems foreign key during install; next system module upgrade will retry.',
            E_USER_WARNING
        );
        return false;
    }

    return true;
}

/**
 * Seed the locale registry from the legacy language directories.
 *
 * @param Db_manager $dbm
 */
function make_i18n_locales($dbm, string $language): bool
{
    $languageRoot = XOOPS_ROOT_PATH . '/language/';
    if (!is_dir($languageRoot)) {
        return false;
    }

    require_once XOOPS_ROOT_PATH . '/class/xoopslists.php';

    if (!class_exists(\Xmf\I18n\Locale\LegacyCodes::class)
        || !class_exists(\Xmf\I18n\Direction::class)) {
        return false;
    }

    $folders = XoopsLists::getDirListAsArray($languageRoot);
    sort($folders, SORT_STRING);
    foreach ($folders as $weight => $folder) {
        $folder = (string) $folder;
        $tag = \Xmf\I18n\Locale\LegacyCodes::toTag($folder)
            ?? \Xmf\I18n\Locale\LegacyCodes::syntheticTag($folder);
        $direction = \Xmf\I18n\Direction::isRtl($tag) ? 'rtl' : 'ltr';
        $isDefault = $folder === $language ? 1 : 0;
        $englishName = ucwords(str_replace(['-', '_'], ' ', $folder));
        $db = $dbm->db;

        $query = ' (tag, legacy_folder, native_name, english_name, direction, is_default, weight)'
            . ' VALUES ('
            . $db->quote($tag) . ', '
            . $db->quote($folder) . ', '
            . $db->quote($englishName) . ', '
            . $db->quote($englishName) . ', '
            . $db->quote($direction) . ', '
            . $isDefault . ', '
            . (int) $weight
            . ')';
        if (false === $dbm->insert('i18n_locales', $query)) {
            return false;
        }
    }

    return true;
}

/**
 * @param $dbm
 * @param $adminname
 * @param $hashedAdminPass
 * @param $adminmail
 * @param $language
 * @param $groups
 *
 * @return mixed
 */
function make_data($dbm, $adminname, $hashedAdminPass, $adminmail, $language, $groups)
{
    $defaultTheme = 'xbootstrap5';
    // $xoopsDB = Database::getInstance();
    // $dbm = new Db_manager;
    $tables = [];
    // data for table 'groups_users_link' — explicit columns to prevent positional drift
    /** @var  Db_manager $dbm */
    $dbm->insert('groups_users_link', ' (linkid, groupid, uid) VALUES (0, ' . $groups['XOOPS_GROUP_ADMIN'] . ', 1)');
    $dbm->insert('groups_users_link', ' (linkid, groupid, uid) VALUES (0, ' . $groups['XOOPS_GROUP_USERS'] . ', 1)');
    // data for table 'group_permission' — explicit columns to prevent positional drift
    $gpCols = ' (gperm_id, gperm_groupid, gperm_itemid, gperm_modid, gperm_name)';
    $dbm->insert('group_permission', $gpCols . ' VALUES (0,' . $groups['XOOPS_GROUP_ADMIN'] . ",1,1,'module_admin')");
    $dbm->insert('group_permission', $gpCols . ' VALUES (0,' . $groups['XOOPS_GROUP_ADMIN'] . ",1,1,'module_read')");
    $dbm->insert('group_permission', $gpCols . ' VALUES (0,' . $groups['XOOPS_GROUP_USERS'] . ",1,1,'module_read')");
    $dbm->insert('group_permission', $gpCols . ' VALUES (0,' . $groups['XOOPS_GROUP_ANONYMOUS'] . ",1,1,'module_read')");

    // One row per System section: the XOOPS_SYSTEM_* numbers in modules/system/constants.php.
    // 21 is the Support Snapshot. A new section needs its number here, or webmasters of a
    // new site see it unchecked in the group permissions.
    for ($sysAdminItem = 1; $sysAdminItem <= 21; $sysAdminItem++) {
        $dbm->insert('group_permission', $gpCols . ' VALUES(0,' . $groups['XOOPS_GROUP_ADMIN'] . ',' . $sysAdminItem . ",1,'system_admin')");
    }
    // data for table 'banner'
    $dbm->insert('banner', ' (bid, cid, imptotal, impmade, clicks, imageurl, clickurl, date, htmlbanner, htmlcode) VALUES (0, 1, 0, 1, 0, ' . $dbm->db->quote(XOOPS_URL . '/images/banners/xoops_banner_2.gif') . ", 'http://xoops.org/', 1008813250, 0, '')");
    $dbm->insert('banner', ' (bid, cid, imptotal, impmade, clicks, imageurl, clickurl, date, htmlbanner, htmlcode) VALUES (0, 1, 0, 1, 0, ' . $dbm->db->quote(XOOPS_URL . '/images/banners/xoopsifyIt.gif') . ", 'http://xoops.org/', 1008813250, 1, '')");
    // default theme
    $time = time();
    $dbm->insert('tplset', " (tplset_id, tplset_name, tplset_desc, tplset_credits, tplset_created) VALUES (1, 'default', 'XOOPS Default Template Set', '', " . $time . ')');
    if (!make_i18n_locales($dbm, (string) $language)) {
        return false;
    }
    // system modules
    require_once XOOPS_ROOT_PATH . '/class/language/LanguageCatalogs.php';
    if (!XoopsLanguageCatalogs::load(XOOPS_ROOT_PATH . '/modules/system/language', 'modinfo', (string) $language)) {
        $language = 'english';
    }

    $modversion = [];
    require_once XOOPS_ROOT_PATH . '/modules/system/xoops_version.php';
    $time = time();
    // System module — use explicit column names to prevent positional drift
    // when new columns are added to the modules table (e.g. show_in_menu).
    $dbm->insert(
        'modules',
        ' (mid, name, version, last_update, weight, show_in_menu, isactive, dirname, hasmain, hasadmin, hassearch, hasconfig, hascomments, hasnotification)'
        . " VALUES (1, '_MI_SYSTEM_NAME', '" . addslashes($modversion['version']) . "', " . $time . ", 0, 1, 1, 'system', 0, 1, 0, 0, 0, 0)"
    );
    if (!system_menu_install_seed_defaults($dbm, $groups, 1)) {
        return false;
    }
    // Best-effort: add the menusitems FK after seeding completes. Non-fatal on
    // failure — install continues and the next system module upgrade retries.
    system_menu_install_add_category_fk($dbm);

    foreach ($modversion['templates'] as $tplfile) {
        $templateType = isset($tplfile['type']) && 'admin' === $tplfile['type'] ? 'admin' : 'module';
        $templatePath = 'admin' === $templateType
            ? XOOPS_ROOT_PATH . '/modules/system/templates/admin/' . $tplfile['file']
            : XOOPS_ROOT_PATH . '/modules/system/templates/' . $tplfile['file'];

        if ($fp = fopen($templatePath, 'r')) {
            $newtplid = $dbm->insert('tplfile', " (tpl_id, tpl_refid, tpl_module, tpl_tplset, tpl_file, tpl_desc, tpl_lastmodified, tpl_lastimported, tpl_type) VALUES (0, 1, 'system', 'default', '" . addslashes($tplfile['file']) . "', '" . addslashes($tplfile['description']) . "', " . $time . ', ' . $time . ", '" . addslashes($templateType) . "')");
            $tplsource = fread($fp, filesize($templatePath));
            fclose($fp);
            $dbm->insert('tplsource', ' (tpl_id, tpl_source) VALUES (' . $newtplid . ", '" . addslashes($tplsource) . "')");
        }
    }

    foreach ($modversion['blocks'] as $func_num => $newblock) {
        if ($fp = fopen(XOOPS_ROOT_PATH . '/modules/system/templates/blocks/' . $newblock['template'], 'r')) {
            $visible = 0;
            if (in_array($newblock['template'], ['system_block_language.tpl', 'system_block_user.tpl', 'system_block_login.tpl', 'system_block_mainmenu.tpl'])) {
                $visible = 1;
            }
            // Language Switcher sorts first in the left column; weight is unsigned, so the rest move down
            $weight = 'system_block_language.tpl' === $newblock['template'] ? 0 : 10;
            $options   = !isset($newblock['options']) ? '' : trim($newblock['options']);
            $edit_func = !isset($newblock['edit_func']) ? '' : trim($newblock['edit_func']);
            $blockLabel = class_exists(\Xmf\I18n\Translator::class)
                ? \Xmf\I18n\Translator::keyFor((string) $newblock['name'], 'system')
                : (string) $newblock['name'];
            $newbid = $dbm->insert(
                'newblocks',
                ' (bid, mid, func_num, options, name, title, content, side, weight, visible,'
                . ' block_type, c_type, isactive, dirname, func_file, show_func, edit_func, template, bcachetime, last_modified)'
                . ' VALUES (0, 1, ' . $func_num . ", '" . addslashes($options) . "', '" . addslashes($blockLabel) . "', '" . addslashes($blockLabel) . "', '', 0, " . $weight . ', ' . $visible . ", 'S', 'H', 1, 'system', '" . addslashes($newblock['file']) . "', '" . addslashes($newblock['show_func']) . "', '" . addslashes($edit_func) . "', '" . addslashes($newblock['template']) . "', 0, " . $time . ')'
            );
            $newtplid = $dbm->insert('tplfile', ' (tpl_id, tpl_refid, tpl_module, tpl_tplset, tpl_file, tpl_desc, tpl_lastmodified, tpl_lastimported, tpl_type) VALUES (0, ' . $newbid . ", 'system', 'default', '" . addslashes($newblock['template']) . "', '" . addslashes($newblock['description']) . "', " . $time . ', ' . $time . ", 'block')");
            $tplsource = fread($fp, filesize(XOOPS_ROOT_PATH . '/modules/system/templates/blocks/' . $newblock['template']));
            fclose($fp);
            $dbm->insert('tplsource', ' (tpl_id, tpl_source) VALUES (' . $newtplid . ", '" . addslashes($tplsource) . "')");
            $dbm->insert('group_permission', $gpCols . ' VALUES (0, ' . $groups['XOOPS_GROUP_ADMIN'] . ', ' . $newbid . ", 1, 'block_read')");
            $dbm->insert('group_permission', $gpCols . ' VALUES (0, ' . $groups['XOOPS_GROUP_USERS'] . ', ' . $newbid . ", 1, 'block_read')");
            $dbm->insert('group_permission', $gpCols . ' VALUES (0, ' . $groups['XOOPS_GROUP_ANONYMOUS'] . ', ' . $newbid . ", 1, 'block_read')");
        }
    }
    // data for table 'users'
    $temp    = $hashedAdminPass;
    $regdate = time();
    // $dbadminname= addslashes($adminname);
    // Admin user — explicit columns to prevent positional drift
    $dbm->insert(
        'users',
        ' (uid, name, uname, email, url, user_avatar, user_regdate,'
        . ' user_icq, user_from, user_sig, user_viewemail, actkey,'
        . ' user_aim, user_yim, user_msnm, pass, posts, attachsig,'
        . ' `rank`, level, theme, user_language, timezone_offset, last_login, umode,'
        . ' uorder, notify_method, notify_mode, user_occ, bio, user_intrest, user_mailok)'
        . " VALUES (1, '', " . $dbm->db->quote($adminname) . ', ' . $dbm->db->quote($adminmail)
        . ', ' . $dbm->db->quote(XOOPS_URL . '/') . ", 'avatars/blank.gif', " . $regdate
        . ", '', '', '', 1, '', '', '', '', '" . $temp
        . "', 0, 0, 7, 5, 'default', '" . addslashes($language) . "', '0.0', " . time()
        . ", 'flat', 0, 1, 0, '', '', '', 0)"
    );
    // data for table 'block_module_link'
    $sql    = 'SELECT bid, side FROM ' . $dbm->prefix('newblocks');
    $result = $dbm->query($sql);
    if (!$dbm->db->isResultSet($result)) {
        return false;
    }
    while (false !== ($myrow = $dbm->fetchArray($result))) {
        $moduleId = (0 == $myrow['side']) ? 0 : -1;
        $dbm->insert('block_module_link', ' (block_id, module_id) VALUES (' . $myrow['bid'] . ', ' . $moduleId . ')');
    }
    // data for table 'config' — explicit columns to prevent positional drift
    $cfgCols = ' (conf_id, conf_modid, conf_catid, conf_name, conf_title, conf_value, conf_desc, conf_formtype, conf_valuetype, conf_order)';
    $dbm->insert('config', $cfgCols . " VALUES (1, 0, 1, 'sitename', '_MD_AM_SITENAME', '_DEFAULT_SITENAME', '_MD_AM_SITENAMEDSC', 'textbox', 'text', 0)");
    $dbm->insert('config', $cfgCols . " VALUES (2, 0, 1, 'slogan', '_MD_AM_SLOGAN', '_DEFAULT_SLOGAN', '_MD_AM_SLOGANDSC', 'textbox', 'text', 2)");
    $dbm->insert('config', $cfgCols . " VALUES (3, 0, 1, 'language', '_MD_AM_LANGUAGE', '" . addslashes($language) . "', '_MD_AM_LANGUAGEDSC', 'language', 'other', 4)");
    $dbm->insert('config', $cfgCols . " VALUES (4, 0, 1, 'startpage', '_MD_AM_STARTPAGE', '--', '_MD_AM_STARTPAGEDSC', 'startpage', 'other', 6)");
    $dbm->insert('config', $cfgCols . " VALUES (5, 0, 1, 'server_TZ', '_MD_AM_SERVERTZ', '0', '_MD_AM_SERVERTZDSC', 'timezone', 'float', 8)");
    $dbm->insert('config', $cfgCols . " VALUES (6, 0, 1, 'default_TZ', '_MD_AM_DEFAULTTZ', '0', '_MD_AM_DEFAULTTZDSC', 'timezone', 'float', 10)");
    $dbm->insert('config', $cfgCols . " VALUES (7, 0, 1, 'theme_set', '_MD_AM_DTHEME', '" . $defaultTheme . "', '_MD_AM_DTHEMEDSC', 'theme', 'other', 12)");
    $dbm->insert('config', $cfgCols . " VALUES (8, 0, 1, 'anonymous', '_MD_AM_ANONNAME', '_DEFAULT_ANONYMOUS', '_MD_AM_ANONNAMEDSC', 'textbox', 'text', 15)");
    $dbm->insert('config', $cfgCols . " VALUES (9, 0, 1, 'gzip_compression', '_MD_AM_USEGZIP', '0', '_MD_AM_USEGZIPDSC', 'yesno', 'int', 16)");
    $dbm->insert('config', $cfgCols . " VALUES (10, 0, 1, 'usercookie', '_MD_AM_USERCOOKIE', 'xoops_user_" . dechex(time()) . "', '_MD_AM_USERCOOKIEDSC', 'textbox', 'text', 18)");
    $dbm->insert('config', $cfgCols . " VALUES (11, 0, 1, 'session_expire', '_MD_AM_SESSEXPIRE', '15', '_MD_AM_SESSEXPIREDSC', 'textbox', 'int', 22)");
    $dbm->insert('config', $cfgCols . " VALUES (12, 0, 1, 'banners', '_MD_AM_BANNERS', '1', '_MD_AM_BANNERSDSC', 'yesno', 'int', 26)");
    $dbm->insert('config', $cfgCols . " VALUES (13, 0, 1, 'debug_mode', '_MD_AM_DEBUGMODE', '0', '_MD_AM_DEBUGMODEDSC', 'select', 'int', 24)");
    $dbm->insert('config', $cfgCols . " VALUES (14, 0, 1, 'my_ip', '_MD_AM_MYIP', '127.0.0.1', '_MD_AM_MYIPDSC', 'textbox', 'text', 29)");
    $dbm->insert('config', $cfgCols . " VALUES (15, 0, 1, 'use_ssl', '_MD_AM_USESSL', '0', '_MD_AM_USESSLDSC', 'yesno', 'int', 30)");
    $dbm->insert('config', $cfgCols . " VALUES (16, 0, 1, 'session_name', '_MD_AM_SESSNAME', 'xoops_session_" . dechex(time()) . "', '_MD_AM_SESSNAMEDSC', 'textbox', 'text', 20)");
    $dbm->insert('config', $cfgCols . " VALUES (17, 0, 2, 'minpass', '_MD_AM_MINPASS', '5', '_MD_AM_MINPASSDSC', 'textbox', 'int', 1)");
    $dbm->insert('config', $cfgCols . " VALUES (18, 0, 2, 'minuname', '_MD_AM_MINUNAME', '3', '_MD_AM_MINUNAMEDSC', 'textbox', 'int', 2)");
    $dbm->insert('config', $cfgCols . " VALUES (19, 0, 2, 'new_user_notify', '_MD_AM_NEWUNOTIFY', '1', '_MD_AM_NEWUNOTIFYDSC', 'yesno', 'int', 4)");
    $dbm->insert('config', $cfgCols . " VALUES (20, 0, 2, 'new_user_notify_group', '_MD_AM_NOTIFYTO', " . $groups['XOOPS_GROUP_ADMIN'] . ", '_MD_AM_NOTIFYTODSC', 'group', 'int', 6)");
    $dbm->insert('config', $cfgCols . " VALUES (21, 0, 2, 'activation_type', '_MD_AM_ACTVTYPE', '0', '_MD_AM_ACTVTYPEDSC', 'select', 'int', 8)");
    $dbm->insert('config', $cfgCols . " VALUES (22, 0, 2, 'activation_group', '_MD_AM_ACTVGROUP', " . $groups['XOOPS_GROUP_ADMIN'] . ", '_MD_AM_ACTVGROUPDSC', 'group', 'int', 10)");
    $dbm->insert('config', $cfgCols . " VALUES (23, 0, 2, 'uname_test_level', '_MD_AM_UNAMELVL', '0', '_MD_AM_UNAMELVLDSC', 'select', 'int', 12)");
    $dbm->insert('config', $cfgCols . " VALUES (24, 0, 2, 'avatar_allow_upload', '_MD_AM_AVATARALLOW', '0', '_MD_AM_AVATARALWDSC', 'yesno', 'int', 14)");
    $dbm->insert('config', $cfgCols . " VALUES (27, 0, 2, 'avatar_width', '_MD_AM_AVATARW', '128', '_MD_AM_AVATARWDSC', 'textbox', 'int', 16)");
    $dbm->insert('config', $cfgCols . " VALUES (28, 0, 2, 'avatar_height', '_MD_AM_AVATARH', '128', '_MD_AM_AVATARHDSC', 'textbox', 'int', 18)");
    $dbm->insert('config', $cfgCols . " VALUES (29, 0, 2, 'avatar_maxsize', '_MD_AM_AVATARMAX', '35000', '_MD_AM_AVATARMAXDSC', 'textbox', 'int', 20)");
    $dbm->insert('config', $cfgCols . " VALUES (30, 0, 1, 'adminmail', '_MD_AM_ADMINML', '" . addslashes($adminmail) . "', '_MD_AM_ADMINMLDSC', 'textbox', 'text', 3)");
    $dbm->insert('config', $cfgCols . " VALUES (31, 0, 2, 'self_delete', '_MD_AM_SELFDELETE', '0', '_MD_AM_SELFDELETEDSC', 'yesno', 'int', 22)");
    $dbm->insert('config', $cfgCols . " VALUES (32, 0, 1, 'com_mode', '_MD_AM_COMMODE', 'flat', '_MD_AM_COMMODEDSC', 'select', 'text', 34)");
    $dbm->insert('config', $cfgCols . " VALUES (33, 0, 1, 'com_order', '_MD_AM_COMORDER', '0', '_MD_AM_COMORDERDSC', 'select', 'int', 36)");
    $dbm->insert('config', $cfgCols . " VALUES (34, 0, 2, 'bad_unames', '_MD_AM_BADUNAMES', '" . addslashes(serialize(
        [
            'webmaster',
            '^xoops',
            '^admin',
        ],
    )) . "', '_MD_AM_BADUNAMESDSC', 'textarea', 'array', 24)");
    $dbm->insert('config', $cfgCols . " VALUES (35, 0, 2, 'bad_emails', '_MD_AM_BADEMAILS', '" . addslashes(serialize(['xoops.org$'])) . "', '_MD_AM_BADEMAILSDSC', 'textarea', 'array', 26)");
    $dbm->insert('config', $cfgCols . " VALUES (36, 0, 2, 'maxuname', '_MD_AM_MAXUNAME', '10', '_MD_AM_MAXUNAMEDSC', 'textbox', 'int', 3)");
    $dbm->insert('config', $cfgCols . " VALUES (37, 0, 1, 'bad_ips', '_MD_AM_BADIPS', '" . addslashes(serialize(['127\.0\.0\.1'])) . "', '_MD_AM_BADIPSDSC', 'textarea', 'array', 42)");
    $dbm->insert('config', $cfgCols . " VALUES (38, 0, 3, 'meta_keywords', '_MD_AM_METAKEY', '_DEFAULT_META_KEYWORDS', '_MD_AM_METAKEYDSC', 'textarea', 'text', 0)");
    $dbm->insert('config', $cfgCols . " VALUES (39, 0, 3, 'footer', '_MD_AM_FOOTER', '_DEFAULT_FOOTER', '_MD_AM_FOOTERDSC', 'textarea', 'text', 20)");
    $dbm->insert('config', $cfgCols . " VALUES (40, 0, 4, 'censor_enable', '_MD_AM_DOCENSOR', '0', '_MD_AM_DOCENSORDSC', 'yesno', 'int', 0)");
    $dbm->insert('config', $cfgCols . " VALUES (41, 0, 4, 'censor_words', '_MD_AM_CENSORWRD', '" . addslashes(serialize(
        [
            'fuck',
            'shit',
        ],
    )) . "', '_MD_AM_CENSORWRDDSC', 'textarea', 'array', 1)");
    $dbm->insert('config', $cfgCols . " VALUES (42, 0, 4, 'censor_replace', '_MD_AM_CENSORRPLC', '_DEFAULT_CENSOR_REPLACE', '_MD_AM_CENSORRPLCDSC', 'textbox', 'text', 2)");
    $dbm->insert('config', $cfgCols . " VALUES (43, 0, 3, 'meta_robots', '_MD_AM_METAROBOTS', 'index,follow', '_MD_AM_METAROBOTSDSC', 'textbox', 'text', 2)");
    $dbm->insert('config', $cfgCols . " VALUES (44, 0, 5, 'enable_search', '_MD_AM_DOSEARCH', '1', '_MD_AM_DOSEARCHDSC', 'yesno', 'int', 0)");
    $dbm->insert('config', $cfgCols . " VALUES (45, 0, 5, 'keyword_min', '_MD_AM_MINSEARCH', '5', '_MD_AM_MINSEARCHDSC', 'textbox', 'int', 1)");
    $dbm->insert('config', $cfgCols . " VALUES (46, 0, 2, 'avatar_minposts', '_MD_AM_AVATARMP', '0', '_MD_AM_AVATARMPDSC', 'textbox', 'int', 15)");
    $dbm->insert('config', $cfgCols . " VALUES (47, 0, 1, 'enable_badips', '_MD_AM_DOBADIPS', '0', '_MD_AM_DOBADIPSDSC', 'yesno', 'int', 40)");
    $dbm->insert('config', $cfgCols . " VALUES (48, 0, 3, 'meta_rating', '_MD_AM_METARATING', 'general', '_MD_AM_METARATINGDSC', 'select', 'text', 4)");
    $dbm->insert('config', $cfgCols . " VALUES (49, 0, 3, 'meta_author', '_MD_AM_METAAUTHOR', 'XOOPS', '_MD_AM_METAAUTHORDSC', 'textbox', 'text', 6)");
    $dbm->insert('config', $cfgCols . " VALUES (50, 0, 3, 'meta_copyright', '_MD_AM_METACOPYR', '_DEFAULT_META_COPYRIGHT', '_MD_AM_METACOPYRDSC', 'textbox', 'text', 8)");
    $dbm->insert('config', $cfgCols . " VALUES (51, 0, 3, 'meta_description', '_MD_AM_METADESC', '_DEFAULT_META_DESCRIPTION', '_MD_AM_METADESCDSC', 'textarea', 'text', 1)");
    $dbm->insert('config', $cfgCols . " VALUES (52, 0, 2, 'allow_chgmail', '_MD_AM_ALLWCHGMAIL', '0', '_MD_AM_ALLWCHGMAILDSC', 'yesno', 'int', 3)");
    $dbm->insert('config', $cfgCols . " VALUES (53, 0, 1, 'use_mysession', '_MD_AM_USEMYSESS', '1', '_MD_AM_USEMYSESSDSC', 'yesno', 'int', 19)");
    $dbm->insert('config', $cfgCols . " VALUES (54, 0, 2, 'reg_dispdsclmr', '_MD_AM_DSPDSCLMR', 1, '_MD_AM_DSPDSCLMRDSC', 'yesno', 'int', 30)");
    $dbm->insert('config', $cfgCols . " VALUES (55, 0, 2, 'reg_disclaimer', '_MD_AM_REGDSCLMR', '_DEFAULT_REG_DISCLAIMER', '_MD_AM_REGDSCLMRDSC', 'textarea', 'text', 32)");
    $dbm->insert('config', $cfgCols . " VALUES (56, 0, 2, 'allow_register', '_MD_AM_ALLOWREG', 1, '_MD_AM_ALLOWREGDSC', 'yesno', 'int', 0)");
    $dbm->insert('config', $cfgCols . " VALUES (57, 0, 1, 'theme_fromfile', '_MD_AM_THEMEFILE', '0', '_MD_AM_THEMEFILEDSC', 'yesno', 'int', 13)");
    $dbm->insert('config', $cfgCols . " VALUES (58, 0, 1, 'closesite', '_MD_AM_CLOSESITE', '0', '_MD_AM_CLOSESITEDSC', 'yesno', 'int', 26)");
    $dbm->insert('config', $cfgCols . " VALUES (59, 0, 1, 'closesite_okgrp', '_MD_AM_CLOSESITEOK', '" . addslashes(serialize(['1'])) . "', '_MD_AM_CLOSESITEOKDSC', 'group_multi', 'array', 27)");
    $dbm->insert('config', $cfgCols . " VALUES (60, 0, 1, 'closesite_text', '_MD_AM_CLOSESITETXT', '_DEFAULT_CLOSESITE_TEXT', '_MD_AM_CLOSESITETXTDSC', 'textarea', 'text', 28)");
    $dbm->insert('config', $cfgCols . " VALUES (61, 0, 1, 'sslpost_name', '_MD_AM_SSLPOST', 'xoops_ssl', '_MD_AM_SSLPOSTDSC', 'textbox', 'text', 31)");
    $dbm->insert('config', $cfgCols . " VALUES (62, 0, 1, 'module_cache', '_MD_AM_MODCACHE', '', '_MD_AM_MODCACHEDSC', 'module_cache', 'array', 50)");
    $dbm->insert('config', $cfgCols . " VALUES (63, 0, 1, 'template_set', '_MD_AM_DTPLSET', 'default', '_MD_AM_DTPLSETDSC', 'tplset', 'other', 14)");

    $dbm->insert('config', $cfgCols . " VALUES (64,0,6,'mailmethod','_MD_AM_MAILERMETHOD','mail','_MD_AM_MAILERMETHODDESC','select','text',4)");
    $dbm->insert('config', $cfgCols . " VALUES (65,0,6,'smtphost','_MD_AM_SMTPHOST','a:1:{i:0;s:0:\"\";}', '_MD_AM_SMTPHOSTDESC','textarea','array',6)");
    $dbm->insert('config', $cfgCols . " VALUES (66,0,6,'smtpuser','_MD_AM_SMTPUSER','','_MD_AM_SMTPUSERDESC','textbox','text',7)");
    $dbm->insert('config', $cfgCols . " VALUES (67,0,6,'smtppass','_MD_AM_SMTPPASS','','_MD_AM_SMTPPASSDESC','password','text',8)");
    $dbm->insert('config', $cfgCols . " VALUES (68,0,6,'sendmailpath','_MD_AM_SENDMAILPATH','/usr/sbin/sendmail','_MD_AM_SENDMAILPATHDESC','textbox','text',5)");
    $dbm->insert('config', $cfgCols . " VALUES (69,0,6,'from','_MD_AM_MAILFROM','','_MD_AM_MAILFROMDESC','textbox','text', 1)");
    $dbm->insert('config', $cfgCols . " VALUES (70,0,6,'fromname','_MD_AM_MAILFROMNAME','','_MD_AM_MAILFROMNAMEDESC','textbox','text',2)");
    $dbm->insert('config', $cfgCols . " VALUES (71, 0, 1, 'sslloginlink', '_MD_AM_SSLLINK', 'https://', '_MD_AM_SSLLINKDSC', 'textbox', 'text', 33)");
    $dbm->insert('config', $cfgCols . " VALUES (72, 0, 1, 'theme_set_allowed', '_MD_AM_THEMEOK', '" . serialize([$defaultTheme]) . "', '_MD_AM_THEMEOKDSC', 'theme_multi', 'array', 13)");
    // RMV-NOTIFY... Need to specify which user is sender of notification PM
    $dbm->insert('config', $cfgCols . " VALUES (73,0,6,'fromuid','_MD_AM_MAILFROMUID','1','_MD_AM_MAILFROMUIDDESC','user','int',3)");

    $dbm->insert('config', $cfgCols . " VALUES (74,0,7,'auth_method','_MD_AM_AUTHMETHOD','xoops','_MD_AM_AUTHMETHODDESC','select','text',1)");
    $dbm->insert('config', $cfgCols . " VALUES (75,0,7,'ldap_port','_MD_AM_LDAP_PORT','389','_MD_AM_LDAP_PORT','textbox','int',2)");
    $dbm->insert('config', $cfgCols . " VALUES (76,0,7,'ldap_server','_MD_AM_LDAP_SERVER','your directory server','_MD_AM_LDAP_SERVER_DESC','textbox','text',3)");
    $dbm->insert('config', $cfgCols . " VALUES (77,0,7,'ldap_base_dn','_MD_AM_LDAP_BASE_DN','dc=xoops,dc=org','_MD_AM_LDAP_BASE_DN_DESC','textbox','text',4)");
    $dbm->insert('config', $cfgCols . " VALUES (78,0,7,'ldap_manager_dn','_MD_AM_LDAP_MANAGER_DN','manager_dn','_MD_AM_LDAP_MANAGER_DN_DESC','textbox','text',5)");
    $dbm->insert('config', $cfgCols . " VALUES (79,0,7,'ldap_manager_pass','_MD_AM_LDAP_MANAGER_PASS','manager_pass','_MD_AM_LDAP_MANAGER_PASS_DESC','password','text',6)");
    $dbm->insert('config', $cfgCols . " VALUES (80,0,7,'ldap_version','_MD_AM_LDAP_VERSION','3','_MD_AM_LDAP_VERSION_DESC','textbox','text', 7)");
    $dbm->insert('config', $cfgCols . " VALUES (81,0,7,'ldap_users_bypass','_MD_AM_LDAP_USERS_BYPASS','" . serialize(['admin']) . "','_MD_AM_LDAP_USERS_BYPASS_DESC','textarea','array',8)");
    $dbm->insert('config', $cfgCols . " VALUES (82,0,7,'ldap_loginname_asdn','_MD_AM_LDAP_LOGINNAME_ASDN','uid_asdn','_MD_AM_LDAP_LOGINNAME_ASDN_D','yesno','int',9)");
    $dbm->insert('config', $cfgCols . " VALUES (83,0,7,'ldap_loginldap_attr', '_MD_AM_LDAP_LOGINLDAP_ATTR', 'uid', '_MD_AM_LDAP_LOGINLDAP_ATTR_D', 'textbox', 'text', 10)");
    $dbm->insert('config', $cfgCols . " VALUES (84,0,7,'ldap_filter_person','_MD_AM_LDAP_FILTER_PERSON','','_MD_AM_LDAP_FILTER_PERSON_DESC','textbox','text',11)");
    $dbm->insert('config', $cfgCols . " VALUES (85,0,7,'ldap_domain_name','_MD_AM_LDAP_DOMAIN_NAME','mydomain','_MD_AM_LDAP_DOMAIN_NAME_DESC','textbox','text',12)");
    $dbm->insert('config', $cfgCols . " VALUES (86,0,7,'ldap_provisionning','_MD_AM_LDAP_PROVIS','0','_MD_AM_LDAP_PROVIS_DESC','yesno','int',13)");
    $dbm->insert('config', $cfgCols . " VALUES (87,0,7,'ldap_provisionning_group','_MD_AM_LDAP_PROVIS_GROUP','a:1:{i:0;s:1:\"2\";}','_MD_AM_LDAP_PROVIS_GROUP_DSC','group_multi','array',14)");

    $dbm->insert('config', $cfgCols . " VALUES (88,0,7,'ldap_mail_attr','_MD_AM_LDAP_MAIL_ATTR','mail','_MD_AM_LDAP_MAIL_ATTR_DESC','textbox','text',15)");
    $dbm->insert('config', $cfgCols . " VALUES (89,0,7,'ldap_givenname_attr','_MD_AM_LDAP_GIVENNAME_ATTR','givenname','_MD_AM_LDAP_GIVENNAME_ATTR_DSC','textbox','text',16)");
    $dbm->insert('config', $cfgCols . " VALUES (90,0,7,'ldap_surname_attr','_MD_AM_LDAP_SURNAME_ATTR','sn','_MD_AM_LDAP_SURNAME_ATTR_DESC','textbox','text',17)");
    $dbm->insert('config', $cfgCols . " VALUES (91,0,7,'ldap_field_mapping','_MD_AM_LDAP_FIELD_MAPPING_ATTR','email=mail|name=displayname','_MD_AM_LDAP_FIELD_MAPPING_DESC','textarea','text',18)");
    $dbm->insert('config', $cfgCols . " VALUES (92,0,7,'ldap_provisionning_upd', '_MD_AM_LDAP_PROVIS_UPD', '1', '_MD_AM_LDAP_PROVIS_UPD_DESC', 'yesno', 'int', 19)");
    $dbm->insert('config', $cfgCols . " VALUES (93,0,7,'ldap_use_TLS','_MD_AM_LDAP_USETLS','0','_MD_AM_LDAP_USETLS_DESC','yesno','int', 20)");

    $dbm->insert('config', $cfgCols . " VALUES (94, 0, 1, 'cpanel', '_MD_AM_CPANEL', 'modern', '_MD_AM_CPANELDSC', 'cpanel', 'other', 11)");
    $dbm->insert('config', $cfgCols . " VALUES (95, 0, 2, 'welcome_type', '_MD_AM_WELCOMETYPE', '1', '_MD_AM_WELCOMETYPE_DESC', 'select', 'int', 3)");

    // Module System
    $dbm->insert('config', $cfgCols . " VALUES (96, 1, 0, 'break1', '_MI_SYSTEM_PREFERENCE_BREAK_GENERAL', 'head', '', 'line_break', 'textbox', 0)");
    $dbm->insert('config', $cfgCols . " VALUES (97, 1, 0, 'usetips', '_MI_SYSTEM_PREFERENCE_TIPS', '1', '_MI_SYSTEM_PREFERENCE_TIPS_DSC', 'yesno', 'int', 10)");
    $dbm->insert('config', $cfgCols . " VALUES (98, 1, 0, 'typeicons', '_MI_SYSTEM_PREFERENCE_ICONS', 'transition', '', 'select', 'text', 20)");
    $dbm->insert('config', $cfgCols . " VALUES (99, 1, 0, 'typebreadcrumb', '_MI_SYSTEM_PREFERENCE_BREADCRUMB', 'default', '', 'select', 'text', 30)");
    $dbm->insert('config', $cfgCols . " VALUES (100, 1, 0, 'break2', '_MI_SYSTEM_PREFERENCE_BREAK_ACTIVE', 'head', '', 'line_break', 'textbox', 40)");
    $dbm->insert('config', $cfgCols . " VALUES (101, 1, 0, 'active_avatars', '_MI_SYSTEM_PREFERENCE_ACTIVE_AVATARS', '1', '', 'yesno', 'int', 50)");
    $dbm->insert('config', $cfgCols . " VALUES (102, 1, 0, 'active_banners', '_MI_SYSTEM_PREFERENCE_ACTIVE_BANNERS', '1', '', 'yesno', 'int', 60)");
    $dbm->insert('config', $cfgCols . " VALUES (103, 1, 0, 'active_blocksadmin', '_MI_SYSTEM_PREFERENCE_ACTIVE_BLOCKSADMIN', '1', '', 'hidden', 'int', 70)");
    $dbm->insert('config', $cfgCols . " VALUES (104, 1, 0, 'active_comments', '_MI_SYSTEM_PREFERENCE_ACTIVE_COMMENTS', '1', '', 'yesno', 'int', 80)");
    $dbm->insert('config', $cfgCols . " VALUES (105, 1, 0, 'active_filemanager', '_MI_SYSTEM_PREFERENCE_ACTIVE_FILEMANAGER', '1', '', 'yesno', 'int', 90)");
    $dbm->insert('config', $cfgCols . " VALUES (106, 1, 0, 'active_groups', '_MI_SYSTEM_PREFERENCE_ACTIVE_GROUPS', '1', '', 'hidden', 'int', 100)");
    $dbm->insert('config', $cfgCols . " VALUES (107, 1, 0, 'active_images', '_MI_SYSTEM_PREFERENCE_ACTIVE_IMAGES', '1', '', 'yesno', 'int', 110)");
    $dbm->insert('config', $cfgCols . " VALUES (108, 1, 0, 'active_mailusers', '_MI_SYSTEM_PREFERENCE_ACTIVE_MAILUSERS', '1', '', 'yesno', 'int', 120)");
    $dbm->insert('config', $cfgCols . " VALUES (109, 1, 0, 'active_modulesadmin', '_MI_SYSTEM_PREFERENCE_ACTIVE_MODULESADMIN', '1', '', 'hidden', 'int', 130)");
    $dbm->insert('config', $cfgCols . " VALUES (110, 1, 0, 'active_maintenance', '_MI_SYSTEM_PREFERENCE_ACTIVE_MAINTENANCE', '1', '', 'yesno', 'int', 140)");
    $dbm->insert('config', $cfgCols . " VALUES (111, 1, 0, 'active_preferences', '_MI_SYSTEM_PREFERENCE_ACTIVE_PREFERENCES', '1', '', 'hidden', 'int', 150)");
    $dbm->insert('config', $cfgCols . " VALUES (112, 1, 0, 'active_smilies', '_MI_SYSTEM_PREFERENCE_ACTIVE_SMILIES', '1', '', 'yesno', 'int', 160)");
    $dbm->insert('config', $cfgCols . " VALUES (113, 1, 0, 'active_tplsets', '_MI_SYSTEM_PREFERENCE_ACTIVE_TPLSETS', '1', '', 'hidden', 'int', 170)");
    $dbm->insert('config', $cfgCols . " VALUES (114, 1, 0, 'active_userrank', '_MI_SYSTEM_PREFERENCE_ACTIVE_USERRANK', '1', '', 'yesno', 'int', 180)");
    $dbm->insert('config', $cfgCols . " VALUES (115, 1, 0, 'active_users', '_MI_SYSTEM_PREFERENCE_ACTIVE_USERS', '1', '', 'yesno', 'int', 190)");
    $dbm->insert('config', $cfgCols . " VALUES (116, 1, 0, 'break3', '_MI_SYSTEM_PREFERENCE_BREAK_PAGER', 'head', '', 'line_break', 'textbox', 200)");
    $dbm->insert('config', $cfgCols . " VALUES (117, 1, 0, 'avatars_pager', '_MI_SYSTEM_PREFERENCE_AVATARS_PAGER', '30', '', 'textbox', 'int', 210)");
    $dbm->insert('config', $cfgCols . " VALUES (118, 1, 0, 'banners_pager', '_MI_SYSTEM_PREFERENCE_BANNERS_PAGER', '30', '', 'textbox', 'int', 220)");
    $dbm->insert('config', $cfgCols . " VALUES (119, 1, 0, 'comments_pager', '_MI_SYSTEM_PREFERENCE_COMMENTS_PAGER', '30', '', 'textbox', 'int', 230)");
    $dbm->insert('config', $cfgCols . " VALUES (120, 1, 0, 'groups_pager', '_MI_SYSTEM_PREFERENCE_GROUPS_PAGER', '30', '', 'textbox', 'int', 240)");
    $dbm->insert('config', $cfgCols . " VALUES (121, 1, 0, 'images_pager', '_MI_SYSTEM_PREFERENCE_IMAGES_PAGER', '30', '', 'textbox', 'int', 250)");
    $dbm->insert('config', $cfgCols . " VALUES (122, 1, 0, 'smilies_pager', '_MI_SYSTEM_PREFERENCE_SMILIES_PAGER', '30', '', 'textbox', 'int', 260)");
    $dbm->insert('config', $cfgCols . " VALUES (123, 1, 0, 'userranks_pager', '_MI_SYSTEM_PREFERENCE_USERRANKS_PAGER', '30', '', 'textbox', 'int', 270)");
    $dbm->insert('config', $cfgCols . " VALUES (124, 1, 0, 'users_pager', '_MI_SYSTEM_PREFERENCE_USERS_PAGER', '30', '', 'textbox', 'int', 280)");
    $dbm->insert('config', $cfgCols . " VALUES (125, 1, 0, 'break4', '_MI_SYSTEM_PREFERENCE_BREAK_EDITOR', 'head', '', 'line_break', 'textbox', 290)");
    $dbm->insert('config', $cfgCols . " VALUES (126, 1, 0, 'blocks_editor', '_MI_SYSTEM_PREFERENCE_BLOCKS_EDITOR', 'sceditor', '_MI_SYSTEM_PREFERENCE_BLOCKS_EDITOR_DSC', 'select', 'text', 300)");
    $dbm->insert('config', $cfgCols . " VALUES (127, 1, 0, 'comments_editor', '_MI_SYSTEM_PREFERENCE_COMMENTS_EDITOR', 'sceditor', '_MI_SYSTEM_PREFERENCE_COMMENTS_EDITOR_DSC', 'select', 'text', 310)");
    $dbm->insert('config', $cfgCols . " VALUES (128, 1, 0, 'general_editor', '_MI_SYSTEM_PREFERENCE_GENERAL_EDITOR', 'sceditor', '_MI_SYSTEM_PREFERENCE_GENERAL_EDITOR_DSC', 'select', 'text', 320)");
    $dbm->insert('config', $cfgCols . " VALUES (129, 1, 0, 'redirect', '_MI_SYSTEM_PREFERENCE_REDIRECT', 'admin.php?fct=preferences', '', 'hidden', 'text', 330)");
    $dbm->insert('config', $cfgCols . " VALUES (130, 1, 0, 'com_anonpost', '_MI_SYSTEM_PREFERENCE_ANONPOST', '', '', 'hidden', 'text', 340)");
    $dbm->insert('config', $cfgCols . " VALUES (131, 1, 0, 'jquery_theme', '_MI_SYSTEM_PREFERENCE_JQUERY_THEME', 'base', '', 'select', 'text', 35)");

    $dbm->insert('config', $cfgCols . " VALUES (134, 0, 1, 'redirect_message_ajax', '_MD_AM_CUSTOM_REDIRECT', '1', '_MD_AM_CUSTOM_REDIRECT_DESC', 'yesno', 'int', 12)");
    //notification method
    $dbm->insert('config', $cfgCols . " VALUES (135, 0, 2, 'default_notification', '_MD_AM_DEFAULT_NOTIFICATION_METHOD', '1', '_MD_AM_DEFAULT_NOTIFICATION_METHOD_DESC', 'select', 'int', 3)");
    // Session cookie preferences (2.7.0)
    $dbm->insert('config', $cfgCols . " VALUES (136, 0, 1, 'session_cookie_samesite', '_MD_AM_SESSSAMESITE', 'Lax', '_MD_AM_SESSSAMESITE_DSC', 'select', 'text', 43)");
    $dbm->insert('config', $cfgCols . " VALUES (137, 0, 1, 'session_cookie_secure', '_MD_AM_SESSSECURE', '0', '_MD_AM_SESSSECURE_DSC', 'yesno', 'int', 44)");
    $dbm->insert('config', $cfgCols . " VALUES (138, 1, 0, 'active_menus', '_MI_SYSTEM_MENUS_ACTIVE', '1', '_MI_SYSTEM_MENUS_ACTIVE_DESC', 'yesno', 'int', 145)");
    $dbm->insert('config', $cfgCols . " VALUES (139, 0, 1, 'enable_online_tracking', '_MD_AM_ONLINETRACKING', '1', '_MD_AM_ONLINETRACKINGDSC', 'yesno', 'int', 45)");
    $dbm->insert('config', $cfgCols . " VALUES (140, 0, 1, 'twofactor_mode', '_MD_AM_TWOFACTORMODE', 'off', '_MD_AM_TWOFACTORMODEDSC', 'select', 'text', 46)");
    $dbm->insert('config', $cfgCols . " VALUES (141, 1, 0, 'active_languages', '_MI_SYSTEM_PREFERENCE_ACTIVE_LANGUAGES', '1', '_MI_SYSTEM_PREFERENCE_ACTIVE_LANGUAGES_DESC', 'yesno', 'int', 146)");
    $dbm->insert('config', $cfgCols . " VALUES (142, 1, 0, 'browser_language', '_MI_SYSTEM_PREFERENCE_BROWSER_LANGUAGE', '0', '', 'hidden', 'int', 147)");
    $dbm->insert('config', $cfgCols . " VALUES (143, 1, 0, 'translators_send', '_MI_SYSTEM_PREFERENCE_TRANSLATORS_SEND', '0', '', 'hidden', 'int', 148)");
    $dbm->insert('config', $cfgCols . " VALUES (144, 1, 0, 'active_snapshot', '_MI_SYSTEM_PREFERENCE_ACTIVE_SNAPSHOT', '1', '_MI_SYSTEM_PREFERENCE_ACTIVE_SNAPSHOT_DESC', 'yesno', 'int', 149)");
    $dbm->insert('config', $cfgCols . " VALUES (145, 0, 1, 'admin_session_expire', '_MD_AM_ADMINSESSEXPIRE', '240', '_MD_AM_ADMINSESSEXPIRE_DSC', 'select', 'int', 22)");

    require_once XOOPS_ROOT_PATH . '/class/xoopslists.php';
    // A language pack can bring a folder with nothing but texts for an editor that is not installed.
    $editors = array_filter(
        XoopsLists::getDirListAsArray(XOOPS_ROOT_PATH . '/class/xoopseditor'),
        static fn(string $dir): bool => is_file(XOOPS_ROOT_PATH . '/class/xoopseditor/' . $dir . '/editor_registry.php'),
    );
    $editorKeys = [
        'dhtmltextarea' => '_XOOPS_EDITOR_DHTMLTEXTAREA',
        'easymde'       => '_XOOPS_EDITOR_EASYMDE',
        'textarea'      => '_XOOPS_EDITOR_TEXTAREA',
        'tinymce7'      => '_XOOPS_EDITOR_TINYMCE7',
    ];
    $conf    = 36;
    foreach ($editors as $dir) {
        $label = $editorKeys[$dir] ?? $dir;
        $dbm->insert('configoption', ' (confop_id, confop_name, confop_value, conf_id) VALUES (' . $conf . ", '" . $label . "', '" . $dir . "', 126)");
        ++$conf;
    }
    foreach ($editors as $dir) {
        $label = $editorKeys[$dir] ?? $dir;
        $dbm->insert('configoption', ' (confop_id, confop_name, confop_value, conf_id) VALUES (' . $conf . ", '" . $label . "', '" . $dir . "', 127)");
        ++$conf;
    }
    foreach ($editors as $dir) {
        $label = $editorKeys[$dir] ?? $dir;
        $dbm->insert('configoption', ' (confop_id, confop_name, confop_value, conf_id) VALUES (' . $conf . ", '" . $label . "', '" . $dir . "', 128)");
        ++$conf;
    }
    $icons = XoopsLists::getDirListAsArray(XOOPS_ROOT_PATH . '/modules/system/images/icons');
    foreach ($icons as $dir) {
        $dbm->insert('configoption', ' (confop_id, confop_name, confop_value, conf_id) VALUES (' . $conf . ", '" . $dir . "', '" . $dir . "', 98)");
        ++$conf;
    }
    $breadcrumb = XoopsLists::getDirListAsArray(XOOPS_ROOT_PATH . '/modules/system/images/breadcrumb');
    foreach ($breadcrumb as $dir) {
        $dbm->insert('configoption', ' (confop_id, confop_name, confop_value, conf_id) VALUES (' . $conf . ", '" . $dir . "', '" . $dir . "', 99)");
        ++$conf;
    }
    $jqueryui = XoopsLists::getDirListAsArray(XOOPS_ROOT_PATH . '/modules/system/css/ui');
    foreach ($jqueryui as $dir) {
        $dbm->insert('configoption', ' (confop_id, confop_name, confop_value, conf_id) VALUES (' . $conf . ", '" . $dir . "', '" . $dir . "', 131)");
        ++$conf;
    }
    //notification method
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MI_DEFAULT_NOTIFICATION_METHOD_DISABLE', '0', 135)");
    ++$conf;
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MI_DEFAULT_NOTIFICATION_METHOD_PM', '1', 135)");
    ++$conf;
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MI_DEFAULT_NOTIFICATION_METHOD_EMAIL', '2', 135)");
    ++$conf;
    // Sign-in time of administrators in minutes (conf_id 145)
    foreach ([60, 120, 240, 480, 720] as $minutes) {
        $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MD_AM_ADMINSESS_$minutes', '$minutes', 145)");
        ++$conf;
    }
    // Session cookie SameSite options (conf_id 136)
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MD_AM_SAMESITE_LAX', 'Lax', 136)");
    ++$conf;
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MD_AM_SAMESITE_STRICT', 'Strict', 136)");
    ++$conf;
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MD_AM_SAMESITE_NONE', 'None', 136)");
    ++$conf;
    // Two-factor authentication policy (conf_id 140)
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MD_AM_TWOFACTORMODE_OFF', 'off', 140)");
    ++$conf;
    $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '_MD_AM_TWOFACTORMODE_OPTIONAL', 'optional', 140)");
    ++$conf;

    // Editors preferences (category 8, conf_id 146+; 141 to 145 belong to 2.8): SCEditorConfig is the single
    // definition, shared with the 2.7.4 upgrade and the editor itself.
    require_once XOOPS_ROOT_PATH . '/class/xoopseditor/sceditor/class/SCEditorConfig.php';
    $confId = 146;
    foreach (SCEditorConfig::items() as $name => $item) {
        if (false === $dbm->insert('config', $cfgCols . ' VALUES (' . $confId . ', 0, ' . SCEditorConfig::CATEGORY . ", '" . $name . "', '"
            . $item['title'] . "', '" . addslashes($item['value']) . "', '" . $item['desc'] . "', '"
            . $item['formtype'] . "', '" . $item['valuetype'] . "', " . $item['order'] . ')')) {
            trigger_error(sprintf('Failed to seed editor preference "%s" during install.', $name), E_USER_WARNING);
            return false;
        }
        foreach ($item['options'] as $option) {
            if (false === $dbm->insert('configoption', " (confop_id, confop_name, confop_value, conf_id) VALUES ($conf, '" . $option . "', '" . $option . "', $confId)")) {
                trigger_error(sprintf('Failed to seed editor preference option "%s" during install.', $option), E_USER_WARNING);
                return false;
            }
            ++$conf;
        }
        ++$confId;
    }

    // SCEditor's emoticons as regular smileys. Optional content: a failure (for
    // example an unwritable uploads/smilies) is reported but does not stop the install.
    require_once XOOPS_ROOT_PATH . '/class/xoopseditor/sceditor/class/SCEditorEmoticons.php';
    $emoticonLogs = [];
    if (!SCEditorEmoticons::install($dbm->db, $emoticonLogs)) {
        trigger_error('SCEditor emoticons: ' . implode('; ', $emoticonLogs), E_USER_WARNING);
    }

    return $groups;
}
