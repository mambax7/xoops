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

xoops_load('XoopsFormRadio');
require_once __DIR__ . '/renderer/XoopsFormSwitchRendererInterface.php';

/**
 * Yes/No radio buttons.
 *
 * A yes/no question with the values 1 and 0
 *
 * A renderer with support for switches draws one switch, all others draw two radio buttons.
 */
class XoopsFormRadioYN extends XoopsFormRadio
{
    /**
     * Constructor
     *
     * @param string $caption
     * @param string $name
     * @param string $value Pre-selected value, can be "0" (No) or "1" (Yes)
     * @param string $yes   String for "Yes"
     * @param string $no    String for "No"
     */
    public function __construct($caption, $name, $value = null, $yes = _YES, $no = _NO)
    {
        parent::__construct($caption, $name, $value);
        $this->addOption(1, $yes);
        $this->addOption(0, $no);
    }

    /**
     * @var bool true: always two radio buttons
     */
    private $keepRadios = false;

    /**
     * Always draw two radio buttons, for example when a script of the page works with them
     *
     * @return void
     */
    public function keepRadios(): void
    {
        $this->keepRadios = true;
    }

    /**
     * The value as a switch knows it
     *
     * @return string "1", "0", or an empty string when nothing is chosen yet
     */
    public function getSwitchValue(): string
    {
        $value = $this->getValue();
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) && in_array((string) $value, ['0', '1'], true) ? (string) $value : '';
    }

    /**
     * Is this question drawn as a switch?
     *
     * A switch is always on or off and sends its name twice. So the radio buttons stay when nothing is chosen yet,
     * when a script or other attributes are attached, and when the name collects a list.
     *
     * @return bool
     */
    public function isSwitch(): bool
    {
        return !$this->keepRadios
            && '' !== $this->getSwitchValue()
            && '' === trim((string) $this->getExtra())
            && !str_ends_with((string) $this->getName(), '[]')
            && [1, 0] === array_keys($this->getOptions())
            && XoopsFormRenderer::getInstance()->get() instanceof XoopsFormSwitchRendererInterface;
    }

    /**
     * Prepare HTML for output
     *
     * @return string HTML
     */
    public function render()
    {
        $renderer = XoopsFormRenderer::getInstance()->get();

        return $this->isSwitch() && $renderer instanceof XoopsFormSwitchRendererInterface
            ? $renderer->renderFormSwitch($this)
            : parent::render();
    }

    /**
     * A switch always has an answer, so there is nothing to check
     *
     * @return string|false
     */
    public function renderValidationJS()
    {
        return $this->isSwitch() && empty($this->customValidationCode) ? false : parent::renderValidationJS();
    }
}
