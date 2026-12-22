<?php

declare(strict_types=1);

use XoopsModules\Pttnews\ContentLocaleContext;
use XoopsModules\Pttnews\ContentPresenter;
use XoopsModules\Pttnews\Permission;
use XoopsModules\Pttnews\Repository\NewsRepository;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/** @param array<int, string> $options @return array<string, mixed> */
function b_pttnews_recent_show(array $options): array
{
    require_once dirname(__DIR__) . '/preloads/autoloader.php';
    $inModule = isset($GLOBALS['xoopsModule'])
        && is_object($GLOBALS['xoopsModule'])
        && method_exists($GLOBALS['xoopsModule'], 'getVar')
        && 'pttnews' === (string) $GLOBALS['xoopsModule']->getVar('dirname', 'n');
    try {
        $context = ContentLocaleContext::fromRequest($inModule);
        $rows = Permission::filterRows((new NewsRepository())->findPublished($context->tag, $context->moduleDefault, $context->siteDefault));
        $limit = max(1, min(20, (int) ($options[0] ?? 5)));
        $items = (new ContentPresenter(XOOPS_URL . '/modules/pttnews'))->articles(array_slice($rows, 0, $limit), $context->tag);

        return ['articles' => $items, 'locale' => $context->tag];
    } catch (Throwable) {
        return ['articles' => []];
    }
}

/** @param array<int, string> $options */
function b_pttnews_recent_edit(array $options): string
{
    $limit = max(1, min(20, (int) ($options[0] ?? 5)));

    return _MI_PTTNEWS_BLOCK_RECENT_LIMIT . ' <input type="number" min="1" max="20" name="options[0]" value="' . $limit . '">';
}
