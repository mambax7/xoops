<?php
/**
 * Password visibility control for plain login fields.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

function smarty_function_xoPasswordToggle($params, $smarty): string
{
    xoops_load('XoopsFormElement');
    xoops_load('XoopsFormPassword');

    return XoopsFormPassword::visibilityButton();
}
