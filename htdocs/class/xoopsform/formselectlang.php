<?php
/**
 * XOOPS form element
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
 * @package             kernel
 * @subpackage          form
 * @since               2.0.0
 * @author              Kazumi Ono (AKA onokazu) http://www.myweb.ne.jp/, http://jp.xoops.org/
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

xoops_load('XoopsLists');
xoops_load('XoopsFormSelect');

/**
 * A select field with available languages
 */
class XoopsFormSelectLang extends XoopsFormSelect
{
    /**
     * Constructor
     *
     * @param string $caption
     * @param string $name
     * @param mixed  $value   Pre-selected value (or array of them).
     *                        Legal is any name of a XOOPS_ROOT_PATH."/language/" subdirectory.
     * @param int    $size    Number of rows. "1" makes a drop-down-list.
     * @param array|null $options Explicit value => label choices; null uses installed languages.
     */
    public function __construct($caption, $name, $value = null, $size = 1, ?array $options = null)
    {
        parent::__construct($caption, $name, $value, $size);
        if (null === $options) {
            // Values stay folder names; labels use the registry's native names when it knows them.
            $locales = XoopsLists::getLocaleList(false);
            $options = [];
            foreach (XoopsLists::getLangList() as $folder) {
                $native = (string) ($locales[$folder]['native'] ?? '');
                $options[$folder] = '' !== $native ? $native : $folder;
            }
        }
        $this->addOptionArray($options);
    }

    /**
     * Enhance the theme-rendered select without changing its submitted values.
     * Pass an explicit options array to the constructor for content locale tags.
     */
    public function render(): string
    {
        require_once XOOPS_ROOT_PATH . '/class/language/LanguageFlags.php';
        $flags = LanguageFlags::available(XOOPS_ROOT_PATH);
        $images = [];
        foreach (XoopsLists::getLocaleList(false) as $folder => $locale) {
            $tag = (string) $locale['tag'];
            $flag = LanguageFlags::resolve($tag, (string) $folder, (string) $locale['flag_image'], $flags);
            $url = $flag !== '' ? XOOPS_URL . '/images/flags/' . rawurlencode($flag) : '';
            foreach ([$folder, $tag, str_replace('_', '-', $tag)] as $key) {
                $images[$key] = $url;
            }
        }
        $element = clone $this;
        // Select labels are text, not HTML. Escape on the render-only copy.
        $element->_options = array_map(
            static fn ($label): string => htmlspecialchars((string) $label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $this->getOptions(),
        );
        $json = json_encode((object) $images, JSON_INVALID_UTF8_SUBSTITUTE);
        $element->setExtra('data-xoops-language-select data-language-flags="'
            . htmlspecialchars($json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"');
        $base = htmlspecialchars(XOOPS_URL . '/include/', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Version the assets by mtime so a changed stylesheet or script is not served from cache.
        $version = static fn (string $file): string => '?v=' . (int) @filemtime(XOOPS_ROOT_PATH . '/include/' . $file);
        return '<link rel="stylesheet" href="' . $base . 'language-select.css' . $version('language-select.css') . '">'
            . XoopsFormRenderer::getInstance()->get()->renderFormSelect($element)
            . '<script src="' . $base . 'language-select.js' . $version('language-select.js') . '" defer></script>';
    }
}
