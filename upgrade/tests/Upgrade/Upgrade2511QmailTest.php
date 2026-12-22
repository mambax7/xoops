<?php

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Upgrade;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * XOOPS 2.8 stores the label of the qmail option as a language key. The 2.5.11 patch must still
 * recognize the option, or it adds a second one and the two patches undo each other forever.
 */
final class Upgrade2511QmailTest extends TestCase
{
    #[Test]
    public function theOptionIsFoundByItsValueNotItsLabel(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/upd_2.5.10-to-2.5.11/index.php');
        self::assertSame(1, preg_match('/function check_qmail\(\).*?function apply_qmail\(\)/s', $source, $match));

        self::assertStringContainsString("`confop_value` = 'qmail'", $match[0]);
        self::assertStringNotContainsString('confop_name', $match[0]);
    }
}
