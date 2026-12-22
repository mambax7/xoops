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

/**
 * lists of values
 */

xoops_load('XoopsLists');
xoops_load('XoopsFormSelect');

/**
 * A select box with timezones
 */
class XoopsFormSelectTimezone extends XoopsFormSelect
{
    /**
     * Constructor
     *
     * @param string $caption
     * @param string $name
     * @param mixed  $value   Pre-selected value (or array of them).
     *                        Legal values are "-12" to "12" with some ".5"s strewn in ;-)
     * @param int    $size    Number of rows. "1" makes a drop-down-box.
     */
    public function __construct($caption, $name, $value = null, $size = 1)
    {
        parent::__construct($caption, $name, $value, $size);
        $this->addOptionArray(XoopsLists::getTimeZoneList());
    }

    /**
     * Add pre-selected offsets, normalizing numeric values to their option keys.
     * Passing null adds no values.
     *
     * @param int|float|string|array<int|float|string>|null $value Offset or offsets to select.
     * @return void
     * @throws void
     */
    public function setValue($value)
    {
        parent::setValue(array_map(
            static fn ($offset) => is_numeric($offset) ? (string) (0 + $offset) : $offset,
            (array) $value
        ));
    }
}
