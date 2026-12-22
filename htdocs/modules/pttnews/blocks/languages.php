<?php

declare(strict_types=1);

use XoopsModules\Pttnews\ContentLocaleContext;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/** @param array<int, string> $options @return array<string, mixed> */
function b_pttnews_languages_show(array $options): array
{
    require_once dirname(__DIR__) . '/preloads/autoloader.php';
    $inModule = isset($GLOBALS['xoopsModule'])
        && is_object($GLOBALS['xoopsModule'])
        && method_exists($GLOBALS['xoopsModule'], 'getVar')
        && 'pttnews' === (string) $GLOBALS['xoopsModule']->getVar('dirname', 'n');
    try {
        $context = ContentLocaleContext::fromRequest($inModule);

        return [
            'current' => $context->tag,
            'links' => $context->links(XOOPS_URL . '/modules/pttnews/index.php'),
            'label' => defined('_MD_PTTNEWS_LANGUAGE') ? _MD_PTTNEWS_LANGUAGE : 'Language',
        ];
    } catch (Throwable) {
        return ['links' => []];
    }
}
