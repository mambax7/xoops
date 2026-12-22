<?php
/**
 * System module: language labels taken from configuration rows
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Xoops
 * @package   system
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 * @since     2.7.5
 */

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

/**
 * Resolve a label only when it names a language constant (_UPPER_CASE) holding a string.
 * Any other name, including another constant's, is not resolved. Callers keep their own
 * fallback and output escaping.
 *
 * @param mixed $name label read from a database row
 *
 * @return string|null the translation, or null when $name is not a language constant
 */
function system_language_label($name): ?string
{
    if (!is_string($name) || !preg_match('/^_[A-Z][A-Z0-9_]*\z/', $name) || !defined($name)) {
        return null;
    }
    $value = constant($name);

    return is_string($value) ? $value : null;
}
