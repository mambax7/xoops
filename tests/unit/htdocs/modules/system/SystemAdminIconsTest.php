<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every section of the System module needs its icon in each icon set that the
 * administration area can use. A missing file shows a broken image in the menu.
 *
 * @category  Xoops
 * @package   System
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversNothing]
final class SystemAdminIconsTest extends TestCase
{
    private const SYSTEM_PATH = __DIR__ . '/../../../../../htdocs/modules/system';

    /** @return iterable<string, array{string, string}> */
    public static function iconProvider(): iterable
    {
        foreach (glob(self::SYSTEM_PATH . '/admin/*/xoops_version.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            $image = 1 === preg_match('/[\'"]image[\'"]\s*\]?\s*=>?\s*[\'"]([^\'"]+)[\'"]/', $source, $match) ? $match[1] : '';
            foreach (['default', 'transition'] as $set) {
                yield basename(dirname($file)) . ' in ' . $set => [$set, $image];
            }
        }
    }

    #[Test]
    #[DataProvider('iconProvider')]
    public function testSectionHasAnIconInEachSet(string $set, string $image): void
    {
        self::assertNotSame('', $image, 'xoops_version.php of this section names no image.');
        self::assertFileExists(self::SYSTEM_PATH . '/images/icons/' . $set . '/' . $image);
    }
}
