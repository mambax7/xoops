<?php

declare(strict_types=1);

use Xmf\I18n\Direction;
use Xmf\Request;
use XoopsModules\Pttnews\Repository\ContentLocaleRepository;
use XoopsModules\Pttnews\Repository\NewsRepository;

require __DIR__ . '/admin_header.php';

$repository = new ContentLocaleRepository();
$method     = Request::getMethod();
$source     = 'POST' === $method ? 'POST' : 'GET';
$op         = Request::getCmd('op', 'list', $source);
$localeId   = Request::getInt('locale_id', 0, $source);

if ('POST' === $method && in_array($op, ['save', 'delete'], true)) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header('locales.php', 3, implode(', ', $GLOBALS['xoopsSecurity']->getErrors()));
    }
    try {
        if ('delete' === $op) {
            $repository->delete($localeId);
            redirect_header('locales.php', 2, _AM_PTTNEWS_LANGUAGE_REMOVED_NOTICE);
        }
        $repository->save([
            'locale_id' => $localeId,
            'tag' => Request::getString('tag', '', 'POST'),
            'native_name' => Request::getString('native_name', '', 'POST'),
            'fallback_tag' => Request::getString('fallback_tag', '', 'POST'),
            'is_enabled' => Request::getBool('is_enabled', false, 'POST'),
            'weight' => Request::getInt('weight', 0, 'POST'),
        ]);
        redirect_header('locales.php', 2, _AM_PTTNEWS_SAVED);
    } catch (Throwable $exception) {
        redirect_header('locales.php', 3, $exception->getMessage());
    }
}

if ('toggle' === $op && 'POST' === $method) {
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header('locales.php', 3, implode(', ', $GLOBALS['xoopsSecurity']->getErrors()));
    }
    $row = $repository->find($localeId);
    if (null === $row) {
        redirect_header('locales.php', 2, _AM_PTTNEWS_NONE);
    }
    try {
        $repository->save(['is_enabled' => empty($row['is_enabled'])] + $row);
        redirect_header('locales.php', 1, _AM_PTTNEWS_SAVED);
    } catch (Throwable $exception) {
        redirect_header('locales.php', 3, $exception->getMessage());
    }
}

if ('delete' === $op && 'GET' === $method) {
    $row = $repository->find($localeId);
    if (null === $row) {
        redirect_header('locales.php', 2, _AM_PTTNEWS_NONE);
    }
    xoops_cp_header();
    xoops_confirm(
        ['op' => 'delete', 'locale_id' => $localeId],
        'locales.php',
        sprintf(_AM_PTTNEWS_CONFIRM_LANGUAGE_REMOVE, htmlspecialchars((string) $row['native_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
    );
    xoops_cp_footer();
    exit;
}

$editing = in_array($op, ['new', 'edit'], true)
    ? ($localeId > 0 ? $repository->find($localeId) : [
        'locale_id' => 0,
        'tag' => '',
        'native_name' => '',
        'fallback_tag' => '',
        'is_enabled' => true,
        'weight' => 0,
    ])
    : null;

xoops_cp_header();
$xoopsTpl->assign('navigation', $adminObject->displayNavigation('locales.php'));
$adminObject->addItemButton(_AM_PTTNEWS_LANGUAGE_ADD, 'locales.php?op=new', 'add');
$xoopsTpl->assign('buttons', $adminObject->renderButton('left'));
$assignAdminCommon();

$formHtml = '';
if (is_array($editing)) {
    $form = new XoopsThemeForm(_AM_PTTNEWS_CONTENT_LANGUAGES, 'pttnews_locale_form', 'locales.php', 'post', true);
    $form->addElement(new XoopsFormHidden('op', 'save'));
    $form->addElement(new XoopsFormHidden('locale_id', (int) $editing['locale_id']));
    $form->addElement(new XoopsFormText(_AM_PTTNEWS_LANGUAGE_TAG, 'tag', 20, 35, (string) $editing['tag']), true);
    $form->addElement(new XoopsFormText(_AM_PTTNEWS_NATIVE_NAME, 'native_name', 40, 100, (string) $editing['native_name']));
    $fallback = new XoopsFormSelectLang(_AM_PTTNEWS_FALLBACK, 'fallback_tag', (string) $editing['fallback_tag'], 1, []);
    $fallback->addOption('', _AM_PTTNEWS_FALLBACK_NONE);
    foreach ($repository->all() as $candidate) {
        if ((int) $candidate['locale_id'] !== (int) $editing['locale_id']) {
            $fallback->addOption((string) $candidate['tag'], (string) $candidate['native_name']);
        }
    }
    $form->addElement($fallback);
    $form->addElement(new XoopsFormText(_AM_PTTNEWS_WEIGHT, 'weight', 5, 5, (string) $editing['weight']));
    $form->addElement(new XoopsFormRadioYN(_AM_PTTNEWS_ENABLED, 'is_enabled', (int) $editing['is_enabled']));
    $form->addElement(new XoopsFormButton('', 'submit', _AM_PTTNEWS_SAVE, 'submit'));
    $formHtml = $form->render();
}

$coverage = (new NewsRepository())->translationCoverage();
$counts   = (new NewsRepository())->counts();
$rows     = [];
foreach ($repository->all() as $row) {
    $tag = (string) $row['tag'];
    $actual = $coverage[$tag] ?? ['articles' => 0, 'categories' => 0];
    $row['direction']          = Direction::dir($tag);
    $row['article_actual']     = $actual['articles'];
    $row['article_missing']    = max(0, $counts['articles'] - $actual['articles']);
    $row['category_actual']    = $actual['categories'];
    $row['category_missing']   = max(0, $counts['categories'] - $actual['categories']);
    $rows[] = $row;
    unset($coverage[$tag]);
}
foreach ($coverage as $tag => $actual) {
    $rows[] = [
        'locale_id' => 0,
        'tag' => $tag,
        'native_name' => $tag,
        'direction' => Direction::dir($tag),
        'fallback_tag' => '',
        'is_enabled' => false,
        'ui_pack_available' => false,
        'article_actual' => $actual['articles'],
        'article_missing' => max(0, $counts['articles'] - $actual['articles']),
        'category_actual' => $actual['categories'],
        'category_missing' => max(0, $counts['categories'] - $actual['categories']),
    ];
}

require_once XOOPS_ROOT_PATH . '/class/language/LanguageFlags.php';
$availableFlags = LanguageFlags::available(XOOPS_ROOT_PATH);
$localeFlags = [];
foreach (XoopsLists::getLocaleList(false) as $folder => $locale) {
    $flag = LanguageFlags::resolve($locale['tag'], (string) $folder, $locale['flag_image'], $availableFlags);
    if ($flag !== '') {
        $localeFlags[$locale['tag']] = XOOPS_URL . '/images/flags/' . rawurlencode($flag);
    }
}
$xoopsTpl->assign('locale_flags', $localeFlags);
$xoopsTpl->assign('form', $formHtml);
$xoopsTpl->assign('locales', $rows);
$xoopsTpl->display('db:pttnews_admin_locales.tpl');
xoops_cp_footer();
