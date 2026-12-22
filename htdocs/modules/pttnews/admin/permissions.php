<?php

declare(strict_types=1);

use Xmf\I18n\Locale\LegacyCodes;
use Xmf\Permissions\PermissionPage;
use Xmf\Permissions\PermissionScope;
use Xmf\Permissions\PermissionSection;
use XoopsModules\Pttnews\ContentLocaleContext;
use XoopsModules\Pttnews\Permission;
use XoopsModules\Pttnews\Repository\NewsRepository;

require __DIR__ . '/admin_header.php';

// Every category on one page with one Save: group rights in a grid (a row
// without "own rights" uses the defaults), user exceptions for one category.
$siteDefault   = LegacyCodes::toTag((string) ($xoopsConfig['language'] ?? 'english')) ?? 'en_US';
$moduleDefault = ContentLocaleContext::configuredDefault((string) $helper->getConfig('default_lang'));
$categories    = [PermissionScope::DEFAULT_ITEM_ID => _AM_PTTNEWS_PERM_DEFAULTS];
foreach ((new NewsRepository())->findCategories($siteDefault, $moduleDefault, $siteDefault) as $category) {
    $categories[(int) $category['category_id']] = (string) ($category['title'] ?? $category['slug']);
}

$sections     = [new PermissionSection('categories', _AM_PTTNEWS_PERM_GROUPS, Permission::capabilities(), $categories, _AM_PTTNEWS_PERM_ADMIN_NOTE, [], Permission::scope())];
$page         = new PermissionPage(Permission::moduleId(), $sections, [
    'own'        => _AM_PTTNEWS_PERM_OWN,
    'save'       => _SUBMIT,
    'saved'      => _AM_PTTNEWS_SAVED,
    'failed'     => _AM_PTTNEWS_PERM_SAVE_FAILED,
    'users'      => _AM_PTTNEWS_PERM_USERS,
    'users_desc' => _AM_PTTNEWS_PERM_USERS_DESC,
    'users_item' => _AM_PTTNEWS_PERM_CATEGORY,
    'user'       => _AM_PTTNEWS_PERM_USER,
    'inherited'  => _AM_PTTNEWS_PERM_INHERITED,
    'uid'        => _AM_PTTNEWS_PERM_UID,
    'uname'      => _AM_PTTNEWS_PERM_UNAME,
    'grant'      => _AM_PTTNEWS_PERM_GRANT,
    'deny'       => _AM_PTTNEWS_PERM_DENY,
], 'categories');
$page->handle();

xoops_cp_header();
$adminObject->displayNavigation(basename(__FILE__));
echo $page->render();

require __DIR__ . '/admin_footer.php';
