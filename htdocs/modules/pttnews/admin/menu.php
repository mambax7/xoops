<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

$pathIcon32 = \Xmf\Module\Admin::menuIconPath('');

$adminmenu = [
    [
        'title' => _MI_PTTNEWS_MENU_HOME,
        'link'  => 'admin/index.php',
        'icon'  => $pathIcon32 . '/home.png',
    ],
    [
        'title' => _MI_PTTNEWS_MENU_CATEGORIES,
        'link'  => 'admin/categories.php',
        'icon'  => $pathIcon32 . '/category.png',
    ],
    [
        'title' => _MI_PTTNEWS_MENU_ARTICLES,
        'link'  => 'admin/articles.php',
        'icon'  => $pathIcon32 . '/content.png',
    ],
    [
        'title' => _MI_PTTNEWS_MENU_LANGUAGES,
        'link'  => 'admin/locales.php',
        'icon'  => $pathIcon32 . '/languages.png',
    ],
    [
        'title' => _MI_PTTNEWS_MENU_PERMISSIONS,
        'link'  => 'admin/permissions.php',
        'icon'  => $pathIcon32 . '/permissions.png',
    ],
    [
        'title' => _MI_PTTNEWS_MENU_ABOUT,
        'link'  => 'admin/about.php',
        'icon'  => $pathIcon32 . '/about.png',
    ],
];
