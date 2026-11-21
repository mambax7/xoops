<?php

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

namespace Xmf\I18n\Catalog;

use Xmf\I18n\Translator;

/**
 * Legacy constant lookup tier, delegating to the single existing constant
 * resolver ({@see Translator::t()}) so there is exactly one place that
 * decides which constants are eligible for disclosure via translation.
 *
 * @category  Xmf\I18n\Catalog\ConstantTier
 * @package   Xmf
 * @author    MAMBA <mambax7@gmail.com>
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class ConstantTier
{
    public const KEY_PATTERN = '/^_[A-Z][A-Z0-9_]*\z/';

    public static function isEligible(string $key): bool
    {
        return 1 === preg_match(self::KEY_PATTERN, $key);
    }

    /** Resolve a legacy constant, or null when ineligible/undefined/unresolved. */
    public static function lookup(string $key): ?string
    {
        if (!self::isEligible($key)) {
            return null;
        }

        $value = Translator::t($key);

        return ($value === $key) ? null : $value;
    }
}
