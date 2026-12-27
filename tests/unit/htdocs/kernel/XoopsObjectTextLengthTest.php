<?php

declare(strict_types=1);

namespace kernel;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * VARCHAR(n) holds n characters, whatever the number of their bytes.
 *
 * @category    Tests
 * @package     core
 * @author      XOOPS Development Team
 * @copyright   (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link        https://xoops.org
 */
#[CoversNothing]
final class XoopsObjectTextLengthTest extends TestCase
{
    #[Test]
    #[DataProvider('characters')]
    public function theLengthOfATextIsCountedInCharacters(int $type, string $character): void
    {
        self::assertTrue($this->object($type, str_repeat($character, 125))->cleanVars());
        self::assertFalse($this->object($type, str_repeat($character, 126))->cleanVars());
    }

    #[Test]
    #[DataProvider('characters')]
    public function theHandlerThatWritesCountsTheSameWay(int $type, string $character): void
    {
        $database = $this->createStub(\XoopsMySQLDatabase::class);
        $database->method('quote')->willReturnCallback(static fn(string $text): string => "'" . $text . "'");
        $handler = $this->createStub(\XoopsPersistableObjectHandler::class);
        $handler->db = $database;
        require_once XOOPS_ROOT_PATH . '/class/model/xoopsmodel.php';
        require_once XOOPS_ROOT_PATH . '/class/model/write.php';
        $writer = new \XoopsModelWrite();
        $writer->setHandler($handler);

        foreach ([125 => true, 126 => false] as $length => $fits) {
            $object = $this->object($type, str_repeat($character, $length));
            self::assertSame($fits, $writer->cleanVars($object), (string) $length);
        }
    }

    /** @return iterable<string, array{int, string}> */
    public static function characters(): iterable
    {
        foreach (['one byte' => 'a', 'two bytes' => 'ä', 'three bytes' => '漢', 'four bytes' => '😀'] as $name => $character) {
            yield $name => [XOBJ_DTYPE_TXTBOX, $character];
        }
    }

    private function object(int $type, string $text): \XoopsObject
    {
        $object = new class extends \XoopsObject {};
        $object->initVar('title', $type, null, false, 125);
        $object->setVar('title', $text);

        return $object;
    }
}
