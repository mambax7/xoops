<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews\Form;

use XoopsFormButton;
use XoopsFormDateTime;
use XoopsFormHidden;
use XoopsFormRadioYN;
use XoopsFormSelect;
use XoopsFormText;
use XoopsThemeForm;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class ArticleForm extends XoopsThemeForm
{
    /**
     * Build the article editor with shared fields and progressive translations.
     *
     * @param array<string, mixed> $article
     * @param list<array<string, mixed>> $categories
     * @param list<array<string, mixed>> $locales
     * @param list<string> $activeLocales
     */
    public function __construct(
        array $article,
        array $categories,
        array $locales,
        string $action,
        string $preferredLocale = '',
        array $activeLocales = [],
        string $newLocale = '',
        string $editor = 'dhtmltextarea',
    ) {
        $articleId   = (int) ($article['article_id'] ?? 0);
        $translations = is_array($article['translations'] ?? null) ? $article['translations'] : [];

        parent::__construct(
            $articleId > 0 ? _AM_PTTNEWS_ARTICLE_EDIT : _AM_PTTNEWS_ARTICLE_ADD,
            'pttnews_article_form',
            $action,
            'post',
            true,
        );

        $this->addElement(new XoopsFormHidden('op', 'save'));
        $this->addElement(new XoopsFormHidden('article_id', $articleId));

        $categorySelect = new XoopsFormSelect(
            _AM_PTTNEWS_CATEGORY,
            'category_id',
            (int) ($article['category_id'] ?? 0),
        );
        foreach ($categories as $category) {
            $categorySelect->addOption((int) $category['category_id'], (string) ($category['title'] ?? $category['slug']));
        }
        $this->addElement($categorySelect, true);

        $this->addElement(
            new XoopsFormText(_AM_PTTNEWS_SLUG, 'slug', 50, 191, (string) ($article['slug'] ?? '')),
            true,
        );
        $this->addElement(
            new XoopsFormRadioYN(
                _AM_PTTNEWS_PUBLISHED,
                'is_published',
                (int) ($article['is_published'] ?? 1),
                _YES,
                _NO,
            ),
        );
        $publishAt = new XoopsFormDateTime(
            _AM_PTTNEWS_PUBLISH_AT,
            'publish_at',
            15,
            (int) ($article['publish_at'] ?? time()),
        );
        $draftPublishAt = is_array($article['draft_publish_at'] ?? null) ? $article['draft_publish_at'] : [];
        if ([] !== $draftPublishAt) {
            $dateTimeElements = &$publishAt->getElements();
            if (isset($dateTimeElements[0]) && is_scalar($draftPublishAt['date'] ?? null)) {
                $dateTimeElements[0]->setValue(htmlspecialchars(
                    (string) $draftPublishAt['date'],
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                ));
            }
            if (isset($dateTimeElements[1]) && is_scalar($draftPublishAt['time'] ?? null)) {
                $dateTimeElements[1]->_value = [];
                $dateTimeElements[1]->setValue((string) $draftPublishAt['time']);
            }
            unset($dateTimeElements);
        }
        $this->addElement($publishAt);

        LocaleFieldset::add($this, $locales, $translations, [
            'title' => [_AM_PTTNEWS_TITLE, 'text', 1],
            'summary' => [_AM_PTTNEWS_SUMMARY, 'textarea', 4],
            'body' => [_AM_PTTNEWS_BODY, 'editor', 8],
            'meta_title' => [_AM_PTTNEWS_META_TITLE, 'text', 1],
            'meta_description' => [_AM_PTTNEWS_META_DESCRIPTION, 'text', 1],
        ], $activeLocales, $newLocale, $preferredLocale, $editor);

        $this->addElement(new XoopsFormButton('', 'submit', _AM_PTTNEWS_SAVE, 'submit'));
    }
}
