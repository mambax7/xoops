<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

/**
 * The one version normalizer of Bootstrap and Module\Dependency.
 *
 * @internal
 */
final class VersionString
{
    /**
     * '' is 0.0.0; an integer XOOPS version of 100 or more is read as hundredths ("272" is
     * "2.72"); a pre-release suffix (-alpha2, -beta, -RC1) that ends the string is dropped for
     * version_compare() ("1.0-rc1-hotfix" stays as it is).
     */
    public static function normalize(string $version): string
    {
        $version = trim($version);
        if ('' === $version) {
            return '0.0.0';
        }
        if (1 === preg_match('/^\d+$/', $version) && (int) $version >= 100) {
            return number_format(((int) $version) / 100, 2, '.', '');
        }

        return preg_replace('/-(alpha|beta|rc)\d*\z/i', '', $version) ?? $version;
    }
}
