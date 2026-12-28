<?php
/**
 * XOOPS Form Renderer: optional support for switches.
 *
 * A renderer that implements this interface draws XoopsFormRadioYN as a switch.
 * All other renderers keep the two radio buttons.
 *
 * @category  XoopsForm
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * A renderer that can draw a yes/no question as a switch
 *
 * @category  XoopsForm
 * @package   XoopsFormRenderer
 * @author    XOOPS Project
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
interface XoopsFormSwitchRendererInterface
{
    /**
     * Render a yes/no question as a switch
     *
     * The form has to send the same values as the radio buttons: 1 for yes, 0 for no.
     *
     * @param XoopsFormRadioYN $element form element
     *
     * @return string rendered form element
     */
    public function renderFormSwitch(XoopsFormRadioYN $element): string;
}
