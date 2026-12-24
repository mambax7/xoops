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

namespace language;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xmf\I18n\Parser\LegacyDefineParser;

/**
 * The core has its English texts in two formats: language/english defines constants,
 * locale/en_US returns arrays. Both must contain the same texts.
 *
 * @category  Xoops
 * @package   Language
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class EnglishArrayFilesTest extends TestCase
{
    /** @return iterable<string, array{string, string}> array file and language file */
    public static function files(): iterable
    {
        foreach (glob(XOOPS_ROOT_PATH . '/locale/en_US/*.php') ?: [] as $file) {
            $name = basename($file);
            if ('index.php' !== $name) {
                yield $name => [$file, XOOPS_ROOT_PATH . '/language/english/' . $name];
            }
        }
    }

    #[Test]
    #[DataProvider('files')]
    public function bothFormatsHaveTheSameTexts(string $array, string $define): void
    {
        $expected = [];
        foreach ((new LegacyDefineParser())->parseFile($define) as $entry) {
            $expected[$entry->key] ??= $entry->value;
        }
        $texts = require $array;

        self::assertNotSame([], $expected);
        self::assertSame($expected, array_intersect_key(array_replace($expected, $texts), $expected), 'different text');
        self::assertSame([], array_keys(array_diff_key($expected, $texts)), 'missing in locale/en_US');
    }
}
