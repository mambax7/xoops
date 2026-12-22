<?php

declare(strict_types=1);

use XoopsModules\Pttnews\ContentLocaleContext;
use XoopsModules\Pttnews\ContentPresenter;
use XoopsModules\Pttnews\Permission;
use XoopsModules\Pttnews\Repository\NewsRepository;

require dirname(__DIR__, 2) . '/mainfile.php';

$xoopsOption['template_main'] = 'pttnews_index.tpl';
include_once XOOPS_ROOT_PATH . '/header.php';
$xoTheme->addStylesheet(XOOPS_URL . '/modules/pttnews/assets/css/style.css');

$context   = ContentLocaleContext::fromRequest();
$repository = new NewsRepository();
$presenter = new ContentPresenter(XOOPS_URL . '/modules/pttnews');
$articles  = $presenter->articles(
    Permission::filterRows($repository->findPublished($context->tag, $context->moduleDefault, $context->siteDefault)),
    $context->tag,
);
$languageLinks = $context->links(XOOPS_URL . '/modules/pttnews/index.php');

$xoopsTpl->assign('articles', $articles);
$xoopsTpl->assign('language_links', $languageLinks);

include_once XOOPS_ROOT_PATH . '/footer.php';
