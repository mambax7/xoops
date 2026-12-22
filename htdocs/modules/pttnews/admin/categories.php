<?php

declare(strict_types=1);

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\Request;
use XoopsModules\Pttnews\Form\CategoryForm;
use XoopsModules\Pttnews\Permission;
use XoopsModules\Pttnews\Repository\NewsRepository;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;
use XoopsModules\Pttnews\ContentLocaleContext;

require __DIR__ . '/admin_header.php';

$repository = new NewsRepository();
$locales    = (new ContentLocaleRepository())->all();
$siteDefault   = LegacyCodes::toTag((string) ($xoopsConfig['language'] ?? 'english')) ?? 'en_US';
$moduleDefault = ContentLocaleContext::configuredDefault((string) $helper->getConfig('default_lang'));
$source     = Request::getMethod() === 'POST' ? 'POST' : 'GET';
$op         = Request::getCmd('op', 'list', $source);
$categoryId = Request::getInt('category_id', 0, $source);
$addingLanguage = Request::getMethod() === 'POST' && Request::hasVar('add_language', 'POST');
$activeLocales = [];
$newLocale = '';
$focusLocale = Request::getString('locale', '', 'GET');
$error      = '';
$category   = null;

if (Request::getMethod() === 'POST' && ($addingLanguage || in_array($op, ['save', 'delete'], true))) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header('categories.php', 3, implode(', ', $GLOBALS['xoopsSecurity']->getErrors()));
    }
}

if ($addingLanguage) {
    $activeLocales = array_values(array_filter(
        Request::getArray('active_locales', [], 'POST'),
        static fn (mixed $locale): bool => is_string($locale),
    ));
    $newLocale = Request::getString('new_locale', '', 'POST');
    $category = [
        'category_id'  => $categoryId,
        'slug'         => Request::getString('slug', '', 'POST'),
        'translations' => Request::getArray('translations', [], 'POST'),
    ];
    $op = 'edit';
} elseif (Request::getMethod() === 'POST' && in_array($op, ['save', 'delete'], true)) {

    try {
        if ($op === 'delete') {
            $repository->deleteCategory($categoryId);
            Permission::delete($categoryId);
            redirect_header('categories.php', 2, _AM_PTTNEWS_DELETED);
        }

        $translations = Request::getArray('translations', [], 'POST');
        // A new category uses the default permissions until it is given its own.
        $repository->saveCategory(
            [
                'category_id' => $categoryId,
                'slug'        => Request::getString('slug', '', 'POST'),
            ],
            $translations,
        );
        redirect_header('categories.php', 2, _AM_PTTNEWS_SAVED);
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
        $category = [
            'category_id'  => $categoryId,
            'slug'         => Request::getString('slug', '', 'POST'),
            'translations' => Request::getArray('translations', [], 'POST'),
        ];
        $activeLocales = array_values(array_filter(
            Request::getArray('active_locales', [], 'POST'),
            static fn (mixed $locale): bool => is_string($locale),
        ));
        $op = 'edit';
    }
}

if ($op === 'delete' && Request::getMethod() === 'GET') {
    $category = $repository->getCategory($categoryId);
    if (null === $category) {
        redirect_header('categories.php', 2, _AM_PTTNEWS_NONE);
    }

    xoops_cp_header();
    xoops_confirm(
        ['op' => 'delete', 'category_id' => $categoryId],
        'categories.php',
        sprintf(_AM_PTTNEWS_CONFIRM_DELETE, htmlspecialchars((string) $category['slug'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
    );
    xoops_cp_footer();
    exit;
}

if ($op === 'edit' && null === $category) {
    $category = $repository->getCategory($categoryId);
    if (null === $category) {
        redirect_header('categories.php', 2, _AM_PTTNEWS_NONE);
    }
}
if ($op === 'clone') {
    // Prefill the editor with a copy; nothing is stored until the admin saves it.
    $category = $repository->getCategory($categoryId);
    if (null === $category) {
        redirect_header('categories.php', 2, _AM_PTTNEWS_NONE);
    }
    $category['category_id'] = 0;
    $category['slug']        = $repository->copySlug('category', (string) $category['slug']);
}
if ($op === 'new') {
    $category = [];
}

xoops_cp_header();

$xoopsTpl->assign('navigation', $adminObject->displayNavigation('categories.php'));
$adminObject->addItemButton(_AM_PTTNEWS_CATEGORY_ADD, 'categories.php?op=new', 'add');
$adminObject->addItemButton(_AM_PTTNEWS_ARTICLES, 'articles.php', 'list');
$xoopsTpl->assign('buttons', $adminObject->renderButton('left'));
$assignAdminCommon();

$categories = $repository->findCategories($siteDefault, $moduleDefault, $siteDefault);
foreach ($categories as &$row) {
    $row['direction'] = Direction::dir((string) ($row['locale'] ?? $siteDefault));
}
unset($row);
$xoopsTpl->assign('categories', $categories);
$xoopsTpl->assign('locale_count', count(array_filter($locales, static fn (array $locale): bool => !empty($locale['is_enabled']))));
$xoopsTpl->assign('error', $error);
$xoopsTpl->assign('form', is_array($category) ? (new CategoryForm(
    $category,
    $locales,
    'categories.php',
    '' !== $focusLocale ? $focusLocale : $moduleDefault,
    $activeLocales,
    $newLocale,
    $adminEditor,
))->render() : '');

$xoopsTpl->display('db:pttnews_admin_categories.tpl');
xoops_cp_footer();
