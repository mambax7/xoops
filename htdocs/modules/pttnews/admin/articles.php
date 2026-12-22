<?php

declare(strict_types=1);

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LegacyCodes;
use Xmf\Request;
use XoopsModules\Pttnews\Form\ArticleForm;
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
$articleId  = Request::getInt('article_id', 0, $source);
$addingLanguage = Request::getMethod() === 'POST' && Request::hasVar('add_language', 'POST');
$activeLocales = [];
$newLocale = '';
$focusLocale = Request::getString('locale', '', 'GET');
$error      = '';
$article    = null;

if (Request::getMethod() === 'POST' && ($addingLanguage || in_array($op, ['save', 'delete'], true))) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header('articles.php', 3, implode(', ', $GLOBALS['xoopsSecurity']->getErrors()));
    }
}

if ($addingLanguage) {
    $publishInput = Request::getArray('publish_at', [], 'POST');
    $activeLocales = array_values(array_filter(
        Request::getArray('active_locales', [], 'POST'),
        static fn (mixed $locale): bool => is_string($locale),
    ));
    $newLocale = Request::getString('new_locale', '', 'POST');
    $article = [
        'article_id'   => $articleId,
        'category_id'  => Request::getInt('category_id', 0, 'POST'),
        'slug'         => Request::getString('slug', '', 'POST'),
        'is_published' => Request::getBool('is_published', false, 'POST'),
        'publish_at'   => time(),
        'draft_publish_at' => $publishInput,
        'translations' => Request::getArray('translations', [], 'POST'),
    ];
    $op = 'edit';
} elseif (Request::getMethod() === 'POST' && in_array($op, ['save', 'delete'], true)) {

    try {
        if ($op === 'delete') {
            $repository->deleteArticle($articleId);
            redirect_header('articles.php', 2, _AM_PTTNEWS_DELETED);
        }

        $publishInput = Request::getArray('publish_at', [], 'POST');
        $date = DateTimeImmutable::createFromFormat(
            _SHORTDATESTRING,
            (string) ($publishInput['date'] ?? ''),
        );
        if (false === $date) {
            throw new RuntimeException(_AM_PTTNEWS_INVALID_DATE);
        }
        $publishAt = $date->setTime(0, 0)->getTimestamp() + (int) ($publishInput['time'] ?? 0);

        $translations = Request::getArray('translations', [], 'POST');
        $repository->saveArticle(
            [
                'article_id'   => $articleId,
                'category_id'  => Request::getInt('category_id', 0, 'POST'),
                'slug'         => Request::getString('slug', '', 'POST'),
                'is_published' => Request::getBool('is_published', false, 'POST'),
                'publish_at'   => $publishAt,
                'uid'          => $xoopsUser instanceof \XoopsUser ? (int) $xoopsUser->getVar('uid') : 0,
            ],
            $translations,
        );
        redirect_header('articles.php', 2, _AM_PTTNEWS_SAVED);
    } catch (Throwable $exception) {
        $error   = $exception->getMessage();
        $article = [
            'article_id'   => $articleId,
            'category_id'  => Request::getInt('category_id', 0, 'POST'),
            'slug'         => Request::getString('slug', '', 'POST'),
            'is_published' => Request::getBool('is_published', false, 'POST'),
            'publish_at'   => $publishAt ?? time(),
            'draft_publish_at' => $publishInput ?? [],
            'translations' => Request::getArray('translations', [], 'POST'),
        ];
        $activeLocales = array_values(array_filter(
            Request::getArray('active_locales', [], 'POST'),
            static fn (mixed $locale): bool => is_string($locale),
        ));
        $op = 'edit';
    }
}

if ($op === 'toggle' && Request::getMethod() === 'POST') {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header('articles.php', 3, implode(', ', $GLOBALS['xoopsSecurity']->getErrors()));
    }
    $article = $repository->getArticle($articleId);
    if (null === $article) {
        redirect_header('articles.php', 2, _AM_PTTNEWS_NONE);
    }
    $repository->setArticlePublished($articleId, empty($article['is_published']));
    redirect_header('articles.php', 1, _AM_PTTNEWS_SAVED);
}

if ($op === 'delete' && Request::getMethod() === 'GET') {
    $article = $repository->getArticle($articleId);
    if (null === $article) {
        redirect_header('articles.php', 2, _AM_PTTNEWS_NONE);
    }

    xoops_cp_header();
    xoops_confirm(
        ['op' => 'delete', 'article_id' => $articleId],
        'articles.php',
        sprintf(_AM_PTTNEWS_CONFIRM_DELETE, htmlspecialchars((string) $article['slug'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
    );
    xoops_cp_footer();
    exit;
}

if ($op === 'edit' && null === $article) {
    $article = $repository->getArticle($articleId);
    if (null === $article) {
        redirect_header('articles.php', 2, _AM_PTTNEWS_NONE);
    }
}
if ($op === 'clone') {
    // Prefill the editor with a copy; nothing is stored until the admin saves it.
    $article = $repository->getArticle($articleId);
    if (null === $article) {
        redirect_header('articles.php', 2, _AM_PTTNEWS_NONE);
    }
    $article['article_id']   = 0;
    $article['slug']         = $repository->copySlug('article', (string) $article['slug']);
    $article['is_published'] = 0;
}
if ($op === 'new') {
    $article = [];
}

xoops_cp_header();

$xoopsTpl->assign('navigation', $adminObject->displayNavigation('articles.php'));
$adminObject->addItemButton(_AM_PTTNEWS_ARTICLE_ADD, 'articles.php?op=new', 'add');
$adminObject->addItemButton(_AM_PTTNEWS_CATEGORIES, 'categories.php', 'list');
$xoopsTpl->assign('buttons', $adminObject->renderButton('left'));
$assignAdminCommon();

$categories    = $repository->findCategories($siteDefault, $moduleDefault, $siteDefault);
$articles      = $repository->findAllArticles($siteDefault, $moduleDefault, $siteDefault);
foreach ($articles as &$row) {
    $row['author_link']      = \XoopsUser::getUnameFromId((int) ($row['uid'] ?? 0), false, true);
    $row['publish_at_label'] = formatTimestamp((int) $row['publish_at'], 'm');
    $row['direction']        = Direction::dir((string) ($row['locale'] ?? $siteDefault));
}
unset($row);

$xoopsTpl->assign('articles', $articles);
$xoopsTpl->assign('locale_count', count(array_filter($locales, static fn (array $locale): bool => !empty($locale['is_enabled']))));
$xoopsTpl->assign('error', $error);
if (is_array($article) && $categories !== []) {
    $xoopsTpl->assign('form', (new ArticleForm(
        $article,
        $categories,
        $locales,
        'articles.php',
        '' !== $focusLocale ? $focusLocale : $moduleDefault,
        $activeLocales,
        $newLocale,
        $adminEditor,
    ))->render());
} else {
    $xoopsTpl->assign('form', '');
    if (is_array($article) && $categories === [] && $error === '') {
        $xoopsTpl->assign('error', _AM_PTTNEWS_CATEGORY_REQUIRED);
    }
}

$xoopsTpl->display('db:pttnews_admin_articles.tpl');
xoops_cp_footer();
