<?php
/**
 * Regression checks for the bundled Smarty PHP 8.6 compatibility patch.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

declare(strict_types=1);

namespace Tests\Unit\Class\Smarty5;

use PHPUnit\Framework\TestCase;
use Smarty\Extension\DefaultExtension;
use Smarty\Smarty;

final class SmartyMultibyteReplaceTest extends TestCase
{
    public function testReplacementIsUnicodeSafeWithoutDeprecatedRegexCalls(): void
    {
        $charset = Smarty::$_CHARSET;
        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            Smarty::$_CHARSET = 'UTF-8';
            $cases = [
                ['_', '-', 'fr_CA', 'fr-CA', 1],
                ['日', '月', '日本日', '月本月', 2],
                ['ع', 'غ', 'عربي ع', 'غربي غ', 2],
                ['.', '$1\\', 'a.a', 'a$1\\a', 1],
                ['x', 'y', null, '', 0],
                ['', '-', 'é日', 'é日', 0],
                ['missing', 'y', 'unchanged', 'unchanged', 0],
                [['@', '.'], [' [AT] ', ' [DOT] '], 'a@b.test', 'a [AT] b [DOT] test', 2],
                ['日', '月', ['日本', '日'], ['月本', '月'], 2],
            ];
            foreach ($cases as [$search, $replace, $subject, $expected, $expectedCount]) {
                $count = 0;
                $this->assertSame($expected, smarty_mb_str_replace($search, $replace, $subject, $count));
                $this->assertSame($expectedCount, $count);
            }
            $extension = new DefaultExtension();
            $this->assertSame('fr-CA', $extension->smarty_modifier_replace('fr_CA', '_', '-'));
            $this->assertSame('a [AT] b [DOT] test', $extension->smarty_modifier_escape('a@b.test', 'mail'));

            // A bytewise replacement in Shift-JIS could corrupt a multibyte character containing 0x5c.
            Smarty::$_CHARSET = 'SJIS';
            $subject = mb_convert_encoding('ソ\\', 'SJIS', 'UTF-8');
            $count = 0;
            $result = smarty_mb_str_replace('\\', '/', $subject, $count);
            $this->assertSame('ソ/', mb_convert_encoding($result, 'UTF-8', 'SJIS'));
            $this->assertSame(1, $count);
        } finally {
            Smarty::$_CHARSET = $charset;
            restore_error_handler();
        }
    }
}
