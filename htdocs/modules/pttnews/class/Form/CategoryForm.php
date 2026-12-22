<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews\Form;

use XoopsFormButton;
use XoopsFormHidden;
use XoopsFormText;
use XoopsThemeForm;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class CategoryForm extends XoopsThemeForm
{
    /**
     * Build the category form with progressive translation fieldsets.
     *
     * @param array<string, mixed> $category
     */
    /**
     * @param list<array<string, mixed>> $locales
     * @param list<string> $activeLocales
     */
    public function __construct(
        array $category,
        array $locales,
        string $action,
        string $preferredLocale = '',
        array $activeLocales = [],
        string $newLocale = '',
        string $editor = 'dhtmltextarea',
    ) {
        $categoryId  = (int) ($category['category_id'] ?? 0);
        $translations = is_array($category['translations'] ?? null) ? $category['translations'] : [];

        parent::__construct(
            $categoryId > 0 ? _AM_PTTNEWS_CATEGORY_EDIT : _AM_PTTNEWS_CATEGORY_ADD,
            'pttnews_category_form',
            $action,
            'post',
            true,
        );

        $this->addElement(new XoopsFormHidden('op', 'save'));
        $this->addElement(new XoopsFormHidden('category_id', $categoryId));
        $this->addElement(
            new XoopsFormText(
                _AM_PTTNEWS_SLUG,
                'slug',
                50,
                191,
                (string) ($category['slug'] ?? ''),
            ),
            true,
        );

        LocaleFieldset::add($this, $locales, $translations, [
            'title' => [_AM_PTTNEWS_TITLE, 'text', 1],
            'description' => [_AM_PTTNEWS_DESCRIPTION, 'editor', 4],
        ], $activeLocales, $newLocale, $preferredLocale, $editor);

        $this->addElement(new XoopsFormButton('', 'submit', _AM_PTTNEWS_SAVE, 'submit'));
    }
}
