<?php

declare(strict_types=1);

use Xmf\Request;
use XoopsModules\Pttnews\ArticleMetadata;
use XoopsModules\Pttnews\ContentLocaleContext;
use XoopsModules\Pttnews\ContentPresenter;
use XoopsModules\Pttnews\Permission;
use XoopsModules\Pttnews\Repository\NewsRepository;

require dirname(__DIR__, 2) . '/mainfile.php';

$context    = ContentLocaleContext::fromRequest();
$repository = new NewsRepository();
$article = $repository->findPublishedArticle(
    Request::getInt('id', 0, 'GET'),
    Request::getString('slug', '', 'GET'),
    $context->tag,
    $context->moduleDefault,
    $context->siteDefault,
);
if (null === $article || !Permission::canView((int) $article['category_id'])) {
    $message = defined('_MD_PTTNEWS_NOT_FOUND') ? _MD_PTTNEWS_NOT_FOUND : 'The requested news content was not found.';
    redirect_header('index.php?locale=' . rawurlencode($context->tag), 2, $message);
}

$xoopsOption['template_main'] = 'pttnews_article.tpl';
include_once XOOPS_ROOT_PATH . '/header.php';
$xoTheme->addStylesheet(XOOPS_URL . '/modules/pttnews/assets/css/style.css');
$presenter = new ContentPresenter(XOOPS_URL . '/modules/pttnews');
$article   = $presenter->article($article, $context->tag);
ArticleMetadata::apply($article);
$xoopsTpl->assign('article', $article);
$xoopsTpl->assign('language_links', $context->links(XOOPS_URL . '/modules/pttnews/article.php', ['id' => (int) $article['article_id']]));
include_once XOOPS_ROOT_PATH . '/footer.php';
