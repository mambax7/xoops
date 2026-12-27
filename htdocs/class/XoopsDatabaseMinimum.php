<?php

/**
 * XOOPS database server minimum
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright       (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license         GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package         core
 * @since           2.8.0
 */

/**
 * The oldest database servers that XOOPS supports: the long-term releases that still get fixes.
 *
 * The installer and the upgrade ask here. A site that runs already is never stopped.
 *
 * @category  Core
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class XoopsDatabaseMinimum
{
    public const MYSQL = '8.4';

    public const MARIADB = '10.11';

    /**
     * @param string $serverInfo version as the server reports it, for example "8.4.10" or "5.5.5-10.11.6-MariaDB-log"
     *
     * @return string|null name and version of a server that is too old, null when it can be used.
     *                     A version that cannot be read is no reason to refuse a server.
     */
    public static function tooOld(string $serverInfo): ?string
    {
        // Old MariaDB servers put "5.5.5-" before their own version.
        if (stripos($serverInfo, 'mariadb') !== false) {
            $known = preg_match('/(\d+(?:\.\d+)+)-MariaDB/i', $serverInfo, $found) === 1;

            return $known && version_compare($found[1], self::MARIADB, '<') ? 'MariaDB ' . $found[1] : null;
        }

        return preg_match('/^(\d+(?:\.\d+)+)/', $serverInfo, $found) === 1 && version_compare($found[1], self::MYSQL, '<') ? 'MySQL ' . $found[1] : null;
    }
}
