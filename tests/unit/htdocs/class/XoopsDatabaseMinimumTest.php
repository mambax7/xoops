<?php

/**
 * Tests of the database server minimum
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

namespace xoopsclass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/XoopsDatabaseMinimum.php';

/**
 * The oldest database servers for the installer and the upgrade.
 *
 * @category  Tests
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(\XoopsDatabaseMinimum::class)]
final class XoopsDatabaseMinimumTest extends TestCase
{
    /** @return array<string, array{string, string|null}> */
    public static function servers(): array
    {
        return [
            'MySQL 5.7'                    => ['5.7.44-log', 'MySQL 5.7.44'],
            'MySQL 8.0'                    => ['8.0.46-0ubuntu0.24.04.1', 'MySQL 8.0.46'],
            'MySQL 8.3'                    => ['8.3.0', 'MySQL 8.3.0'],
            'MySQL 8.4'                    => ['8.4.0', null],
            'MySQL 8.4 of Percona'         => ['8.4.3-3', null],
            'MySQL 9'                      => ['9.7.2', null],
            'MySQL by year'                => ['26.10.0', null],
            'MariaDB 10.6'                 => ['10.6.22-MariaDB', 'MariaDB 10.6.22'],
            'MariaDB 10.6 with the prefix' => ['5.5.5-10.6.22-MariaDB-log', 'MariaDB 10.6.22'],
            'MariaDB 10.11'                => ['10.11.18-MariaDB', null],
            'MariaDB 10.11 with the prefix' => ['5.5.5-10.11.6-MariaDB-0+deb12u1', null],
            'MariaDB 11'                   => ['11.4.5-MariaDB-ubu2404', null],
            'MariaDB without a version'    => ['MariaDB', null],
            'unknown'                      => ['', null],
        ];
    }

    #[Test]
    #[DataProvider('servers')]
    public function serversBelowTheMinimumAreNamed(string $serverInfo, ?string $expected): void
    {
        self::assertSame($expected, \XoopsDatabaseMinimum::tooOld($serverInfo));
    }
}
