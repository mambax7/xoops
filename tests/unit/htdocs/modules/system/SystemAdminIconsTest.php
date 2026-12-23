<?php

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every section of the System module needs its icon in each icon set that the
 * administration area can use. A missing file shows a broken image in the menu.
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
            if (1 !== preg_match('/[\'"]image[\'"]\s*\]?\s*=>?\s*[\'"]([^\'"]+)[\'"]/', $source, $match)) {
                continue;
            }
            foreach (['default', 'transition'] as $set) {
                yield basename(dirname($file)) . ' in ' . $set => [$set, $match[1]];
            }
        }
    }

    #[DataProvider('iconProvider')]
    public function testSectionHasAnIconInEachSet(string $set, string $image): void
    {
        self::assertFileExists(self::SYSTEM_PATH . '/images/icons/' . $set . '/' . $image);
    }
}
