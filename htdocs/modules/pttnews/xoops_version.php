<?php

$moduleDirName = basename(__DIR__);

$modversion['name']        = _MI_PTTNEWS_NAME;
$modversion['version']     = '1.4.1';
$modversion['description'] = _MI_PTTNEWS_DESC;
$modversion['author']      = 'XOOPS Core Team';
$modversion['dirname']     = $moduleDirName;
$modversion['credits']     = 'XMF PTT Framework';
$modversion['license']     = 'GPL 2.0 or later';
$modversion['license_url'] = 'https://www.gnu.org/licenses/gpl-2.0.html';
$modversion['release_date']        = '2026/10/20';
$modversion['module_website_url']  = 'www.xoops.org';
$modversion['module_website_name'] = 'XOOPS';
$modversion['website']             = 'xoops.org';
$modversion['image']       = 'assets/images/logoBlank.png';
$modversion['min_php']     = '8.4';
$modversion['min_xoops']   = '2.7.0';
$modversion['min_db']      = ['mysql' => '8.0'];
$modversion['hasAdmin']    = 1;
$modversion['system_menu'] = 1;
$modversion['hasMain']     = 1;
$modversion['adminindex']  = 'admin/index.php';
$modversion['adminmenu']   = 'admin/menu.php';
$modversion['onInstall']   = 'include/oninstall.php';
$modversion['onUpdate']    = 'include/onupdate.php';

$modversion['sqlfile'] = ['mysql' => 'sql/mysql.sql'];
$modversion['tables']  = [
    'pttnews_category',
    'pttnews_locale',
    'pttnews_category_tr',
    'pttnews_article',
    'pttnews_article_tr',
];

$modversion['hasSearch']       = 0;
$modversion['hasComments']     = 0;
$modversion['hasNotification'] = 0;

$modversion['config'][] = [
    'name'        => 'default_lang',
    'title'       => '_MI_PTTNEWS_LANG',
    'description' => '_MI_PTTNEWS_LANG_DESC',
    'formtype'    => 'language', // flag dropdown of installed languages; stores the folder name
    'valuetype'   => 'text',
    'default'     => 'english',
];

xoops_load('XoopsEditorHandler');
$editorList = array_flip(\XoopsEditorHandler::getInstance()->getList());
$modversion['config'][] = [
    'name'        => 'editor_admin',
    'title'       => '_MI_PTTNEWS_EDITOR_ADMIN',
    'description' => '_MI_PTTNEWS_EDITOR_ADMIN_DESC',
    'formtype'    => 'select',
    'valuetype'   => 'text',
    'options'     => $editorList,
    'default'     => 'dhtmltextarea',
];
$modversion['config'][] = [
    'name'        => 'editor_user',
    'title'       => '_MI_PTTNEWS_EDITOR_USER',
    'description' => '_MI_PTTNEWS_EDITOR_USER_DESC',
    'formtype'    => 'select',
    'valuetype'   => 'text',
    'options'     => $editorList,
    'default'     => 'dhtmltextarea',
];

$modversion['config'][] = [
    'name'        => 'admin_action_style',
    'title'       => '_MI_PTTNEWS_ACTION_STYLE',
    'description' => '_MI_PTTNEWS_ACTION_STYLE_DESC',
    'formtype'    => 'select',
    'valuetype'   => 'text',
    'default'     => 'icons',
    'options'     => ['_MI_PTTNEWS_ACTION_STYLE_ICONS' => 'icons', '_MI_PTTNEWS_ACTION_STYLE_TEXT' => 'text'],
];

$modversion['config'][] = [
    'name'        => 'displaySampleButton',
    'title'       => '_MI_PTTNEWS_SAMPLE_BUTTONS',
    'description' => '_MI_PTTNEWS_SAMPLE_BUTTONS_DESC',
    'formtype'    => 'yesno',
    'valuetype'   => 'int',
    'default'     => 1,
];

$modversion['sub'][] = [
    'name' => _MI_PTTNEWS_MENU_NEWS,
    'url'  => 'index.php',
];

$modversion['templates'] = [
    ['file' => 'pttnews_admin_index.tpl', 'description' => _MI_PTTNEWS_TPL_ADMIN_INDEX],
    ['file' => 'pttnews_admin_categories.tpl', 'description' => _MI_PTTNEWS_TPL_ADMIN_CATEGORIES],
    ['file' => 'pttnews_admin_articles.tpl', 'description' => _MI_PTTNEWS_TPL_ADMIN_ARTICLES],
    ['file' => 'pttnews_admin_locales.tpl', 'description' => _MI_PTTNEWS_TPL_ADMIN_LOCALES],
    ['file' => 'pttnews_admin_actions.tpl', 'description' => _MI_PTTNEWS_TPL_ADMIN_ACTIONS],
    ['file' => 'pttnews_admin_toggle.tpl', 'description' => _MI_PTTNEWS_TPL_ADMIN_TOGGLE],
    ['file' => 'pttnews_index.tpl', 'description' => _MI_PTTNEWS_TPL_INDEX],
    ['file' => 'pttnews_article.tpl', 'description' => _MI_PTTNEWS_TPL_ARTICLE],
    ['file' => 'pttnews_category.tpl', 'description' => _MI_PTTNEWS_TPL_CATEGORY],
];

$modversion['blocks'] = [
    [
        'file' => 'recent.php',
        'name' => _MI_PTTNEWS_BLOCK_RECENT,
        'description' => _MI_PTTNEWS_BLOCK_RECENT_DESC,
        'show_func' => 'b_pttnews_recent_show',
        'edit_func' => 'b_pttnews_recent_edit',
        'options' => '5',
        'template' => 'pttnews_block_recent.tpl',
    ],
    [
        'file' => 'languages.php',
        'name' => _MI_PTTNEWS_BLOCK_LANGUAGES,
        'description' => _MI_PTTNEWS_BLOCK_LANGUAGES_DESC,
        'show_func' => 'b_pttnews_languages_show',
        'template' => 'pttnews_block_languages.tpl',
    ],
];
