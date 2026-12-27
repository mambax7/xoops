<?php
/**
 * PHP functions that templates may use as modifiers.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Xoops\Core
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Xoops\Core\Smarty;

use Smarty\Extension\Base;

/**
 * Smarty 5 stops with "unknown modifier" at every PHP function that is not registered.
 * Templates of older modules write <{$name|ucwords}> or <{if floor($x) > 1}>, which
 * worked until Smarty 4. Here are the functions that only turn a value into another one.
 *
 * Functions that move the pointer of an array (reset, end), print (print_r), or read
 * constants are left out: they cannot work here, or do not belong into a template.
 */
final class XoopsPhpFunctionsExtension extends Base
{
    /** @var list<string> */
    public const FUNCTIONS = [
        'abs', 'addslashes', 'array_key_exists', 'array_keys', 'array_merge', 'array_reverse', 'array_slice',
        'array_sum', 'array_unique', 'array_values', 'basename', 'ceil', 'date', 'dirname', 'floatval', 'floor',
        'html_entity_decode', 'htmlentities', 'htmlspecialchars', 'htmlspecialchars_decode', 'is_int', 'is_numeric',
        'is_object', 'is_string', 'lcfirst', 'ltrim', 'max', 'mb_strlen', 'mb_strpos', 'mb_strtolower',
        'mb_strtoupper', 'mb_substr', 'md5', 'min', 'preg_match', 'rawurlencode', 'rtrim', 'sizeof',
        'str_contains', 'str_ends_with', 'str_pad', 'str_replace', 'str_starts_with', 'stripos', 'stripslashes',
        'strpos', 'strrev', 'strtolower', 'strtotime', 'strtoupper', 'strval', 'time', 'ucfirst', 'ucwords',
        'urldecode', 'urlencode',
    ];

    /**
     * @param string $modifierName the name in the template
     *
     * @return callable-string|null the function, or null when it is none of these
     */
    public function getModifierCallback(string $modifierName)
    {
        return in_array($modifierName, self::FUNCTIONS, true) ? $modifierName : null;
    }
}
