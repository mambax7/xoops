<?php
/**
 * XOOPS feed creator
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license             GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @since               2.0.0
 */

include __DIR__ . '/mainfile.php';

$GLOBALS['xoopsLogger']->activated = false;
if (function_exists('mb_http_output')) {
    mb_http_output('pass');
}
header('Content-Type:text/xml; charset=utf-8');
header('Vary: Accept-Language, Cookie');

include_once $GLOBALS['xoops']->path('class/template.php');
$tpl                 = new XoopsTpl();
$tpl->caching        = 2;
$tpl->cache_lifetime = 3600;
$rssRawLang = (string) ($xoopsConfig['language'] ?? 'english');
if (\Xmf\I18n\Translation::isInitialized()) {
    $rssRawLang = \Xmf\I18n\Translation::getInstance()->context()->tag;
}
// The modules return what the reader may see, so readers with other groups get another copy.
$rssUser   = $GLOBALS['xoopsUser'] ?? null;
$rssGroups = is_object($rssUser) ? array_map('intval', $rssUser->getGroups()) : [XOOPS_GROUP_ANONYMOUS];
sort($rssGroups);
// A copy must not outlive a module that is switched off.
$rssModules = array_filter(['news', 'publisher'], 'xoops_isActiveModule');
// Hashed as a whole: the id is part of a file name, and a member can have many groups.
$rssCacheId = 'rss-' . hash('sha256', implode('|', [$rssRawLang, implode(',', $rssGroups), implode(',', $rssModules)]));

/** @var Closure(int): list<array{title: string, link: string, published: int, description: string}> $newsItems */
$newsItems = static function (int $limit): array {
    $file = $GLOBALS['xoops']->path('modules/news/class/class.newsstory.php');
    if (!xoops_isActiveModule('news') || !file_exists($file)) {
        return [];
    }
    include_once $file;
    $items = [];
    foreach (NewsStory::getAllPublished($limit, 0, true) ?: [] as $story) {
        $items[] = [
            'title'       => (string) $story->title(),
            'link'        => XOOPS_URL . '/modules/news/article.php?storyid=' . $story->storyid(),
            'published'   => (int) $story->published(),
            'description' => (string) $story->hometext(),
        ];
    }

    return $items;
};

/** @var Closure(int): list<array{title: string, link: string, published: int, description: string}> $publisherItems */
$publisherItems = static function (int $limit): array {
    $file = $GLOBALS['xoops']->path('modules/publisher/include/common.php');
    if (!xoops_isActiveModule('publisher') || !file_exists($file)) {
        return [];
    }
    include_once $file;
    if (!class_exists(\XoopsModules\Publisher\Helper::class)) {
        return []; // Publisher before 1.08
    }
    $items = [];
    $published = \XoopsModules\Publisher\Helper::getInstance()->getHandler('Item')->getAllPublished($limit);
    foreach ($published ?: [] as $article) {
        $items[] = [
            'title'       => (string) $article->getVar('title', 'n'),
            'link'        => (string) $article->getItemUrl(),
            'published'   => (int) $article->getVar('datesub', 'n'),
            'description' => (string) $article->getBlockSummary(300, true),
        ];
    }

    return $items;
};
if (!$tpl->isCached('db:system_rss.tpl', $rssCacheId)) {
    xoops_load('XoopsLocal');
    $tpl->assign('channel_title', XoopsLocal::convert_encoding(htmlspecialchars($xoopsConfig['sitename'], ENT_QUOTES | ENT_HTML5)));
    $tpl->assign('channel_link', XOOPS_URL . '/');
    $tpl->assign('channel_desc', XoopsLocal::convert_encoding(htmlspecialchars($xoopsConfig['slogan'], ENT_QUOTES | ENT_HTML5)));
    $tpl->assign('channel_lastbuild', formatTimestamp(time(), 'rss'));
    $tpl->assign('channel_webmaster', checkEmail($xoopsConfig['adminmail'], true));
    $tpl->assign('channel_editor', checkEmail($xoopsConfig['adminmail'], true));
    $tpl->assign('channel_category', 'News');
    $tpl->assign('channel_generator', 'XOOPS');
    $tpl->assign('channel_language', _LANGCODE);
    $tpl->assign('image_url', XOOPS_URL . '/images/logo.png');
    $dimension = getimagesize(XOOPS_ROOT_PATH . '/images/logo.png');
    if (empty($dimension[0])) {
        $width = 88;
    } else {
        $width = ($dimension[0] > 144) ? 144 : $dimension[0];
    }
    if (empty($dimension[1])) {
        $height = 31;
    } else {
        $height = ($dimension[1] > 400) ? 400 : $dimension[1];
    }
    $tpl->assign('image_width', $width);
    $tpl->assign('image_height', $height);
    $feedItems = array_merge($newsItems(10), $publisherItems(10));
    usort($feedItems, static fn(array $a, array $b): int => $b['published'] <=> $a['published']);
    foreach (array_slice($feedItems, 0, 10) as $item) {
        $link = htmlspecialchars($item['link'], ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
        $tpl->append(
            'items',
            [
                'title'       => XoopsLocal::convert_encoding(htmlspecialchars($item['title'], ENT_QUOTES | ENT_HTML5)),
                'link'        => $link,
                'guid'        => $link,
                'pubdate'     => formatTimestamp($item['published'], 'rss'),
                'description' => XoopsLocal::convert_encoding(htmlspecialchars($item['description'], ENT_QUOTES | ENT_HTML5)),
            ],
        );
    }
}
$tpl->display('db:system_rss.tpl', $rssCacheId);
