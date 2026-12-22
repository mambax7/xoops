<?php

declare(strict_types=1);

namespace XoopsModules\Pttnews\Form;

use XoopsForm;
use XoopsFormButton;
use XoopsFormEditor;
use XoopsFormHidden;
use XoopsFormSelectLang;
use XoopsFormText;
use XoopsFormTextArea;
use XoopsModules\Pttnews\ContentLocaleService;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

final class LocaleFieldset
{
    /**
     * @param list<array<string, mixed>> $locales
     * @param array<string, array<string, string>> $translations
     * @param array<string, array{string, string, int}> $fields
     * @param list<string> $activeTags
     */
    public static function add(
        XoopsForm $form,
        array $locales,
        array $translations,
        array $fields,
        array $activeTags = [],
        string $addTag = '',
        string $preferredTag = '',
        string $editor = 'dhtmltextarea',
    ): void {
        $state = (new ContentLocaleService($locales))->editorState(
            $translations,
            $activeTags,
            $addTag,
            $preferredTag,
        );
        $rows = $state['rows'];
        require_once XOOPS_ROOT_PATH . '/class/language/LanguageFlags.php';
        $flags = \LanguageFlags::available(XOOPS_ROOT_PATH);
        // One style block per form: each language starts with a coloured header row.
        $style = '<style>.pttnews-locale-head{background:#2a5f8f!important;color:#fff!important;font-size:1.05em;padding:6px 8px!important}'
            . '.pttnews-locale-head img{inline-size:24px;block-size:18px;object-fit:contain;vertical-align:middle;margin-inline-end:8px}'
            . '.pttnews-locale-head small{color:#dfe9f3}</style>';
        foreach ($rows as $tag => $locale) {
            $bcp47  = str_replace('_', '-', $tag);
            $dir    = (string) $locale['direction'];
            $status = !empty($locale['is_removed'])
                ? _AM_PTTNEWS_LANGUAGE_REMOVED
                : (empty($locale['is_enabled']) ? _AM_PTTNEWS_LANGUAGE_DISABLED : '');
            $label = htmlspecialchars((string) $locale['native_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ('' !== $status) {
                $label .= ' <small>(' . htmlspecialchars($status, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ')</small>';
            }
            $flag = \LanguageFlags::resolve($tag, '', '', $flags);
            if ('' !== $flag) {
                $label = '<img src="' . htmlspecialchars(XOOPS_URL . '/images/flags/' . rawurlencode($flag), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="">' . $label;
            }
            $anchor = 'pttnews-locale-' . str_replace('_', '-', $tag);
            $form->insertBreak($style . '<strong id="' . $anchor . '" lang="' . $bcp47 . '" dir="' . $dir . '">' . $label . '</strong>', 'head pttnews-locale-head');
            $style = '';
            $form->addElement(new XoopsFormHidden('active_locales[]', $tag));

            $translation = is_array($locale['translation'] ?? null) ? $locale['translation'] : [];
            foreach ($fields as $field => [$caption, $type, $height]) {
                $name    = "translations[{$tag}][{$field}]";
                $value   = htmlspecialchars(
                    (string) ($translation[$field] ?? ''),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                );
                if ('editor' === $type) {
                    // The admin's preferred editor (module Preferences); it renders its own markup.
                    $form->addElement(new XoopsFormEditor($caption, $name, [
                        'editor' => $editor,
                        'value'  => $value,
                        'rows'   => $height,
                        'cols'   => 60,
                        'width'  => '100%',
                        'height' => ($height * 40) . 'px',
                    ]));
                    continue;
                }
                $element = 'textarea' === $type
                    ? new XoopsFormTextArea($caption, $name, $value, $height, 60)
                    : new XoopsFormText($caption, $name, 60, 255, $value);
                $element->setExtra('lang="' . $bcp47 . '" dir="' . $dir . '"');
                $form->addElement($element);
            }
        }

        if ([] !== $state['available']) {
            $select = new XoopsFormSelectLang(_AM_PTTNEWS_LANGUAGE_ADD, 'new_locale', null, 1, []);
            foreach ($state['available'] as $tag => $locale) {
                $select->addOption($tag, (string) $locale['native_name'] . ' (' . str_replace('_', '-', $tag) . ')');
            }
            $form->addElement($select);
            $addButton = new XoopsFormButton('', 'add_language', _AM_PTTNEWS_LANGUAGE_ADD, 'submit');
            $addButton->setExtra('formnovalidate onclick="this.form.onsubmit=null;"');
            $form->addElement($addButton);
        }
    }
}
