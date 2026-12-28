<?php
/**
 * XOOPS Form Renderer: the legacy renderer with a switch for yes/no questions.
 *
 * A theme that styles .xo-switch selects it:
 *   xoops_load('XoopsFormRendererLegacySwitch');
 *   XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacySwitch());
 *
 * @category  XoopsForm
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

require_once __DIR__ . '/XoopsFormSwitchRendererInterface.php';

require_once __DIR__ . '/XoopsFormRendererLegacy.php';

/**
 * The legacy renderer with a switch for yes/no questions
 *
 * @category  XoopsForm
 * @package   XoopsFormRenderer
 * @author    XOOPS Project
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class XoopsFormRendererLegacySwitch extends XoopsFormRendererLegacy implements XoopsFormSwitchRendererInterface
{
    /**
     * @param XoopsFormRadioYN $element form element
     *
     * @return string rendered form element
     */
    public function renderFormSwitch(XoopsFormRadioYN $element): string
    {
        $escape  = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
        $name    = $escape((string) $element->getName());
        $options = $element->getOptions();
        $caption = trim(strip_tags((string) $element->getCaption())) ?: trim(strip_tags((string) $options[1]));

        // a switch that is off sends nothing: the hidden field sends the 0
        return '<label class="xo-switch">'
            . '<input type="hidden" name="' . $name . '" value="0">'
            . '<input type="checkbox" role="switch" name="' . $name . '" id="' . $name . '1" value="1" aria-label="' . $escape($caption) . '" title="' . $escape((string) $element->getTitle()) . '"'
            . ('1' === $element->getSwitchValue() ? ' checked' : '') . '>'
            . '<span class="xo-switch-on" aria-hidden="true">' . $options[1] . '</span>'
            . '<span class="xo-switch-off" aria-hidden="true">' . $options[0] . '</span>'
            . '</label>';
    }
}
