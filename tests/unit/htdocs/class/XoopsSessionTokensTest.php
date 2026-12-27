<?php

/**
 * Tests of the form tokens of parallel requests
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

require_once XOOPS_ROOT_PATH . '/class/XoopsSessionTokens.php';

/**
 * Form tokens of parallel requests of one session.
 *
 * @category  Tests
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[CoversClass(\XoopsSessionTokens::class)]
final class XoopsSessionTokensTest extends TestCase
{
    private string $format = 'php';

    protected function setUp(): void
    {
        $this->format = (string) ini_get('session.serialize_handler');
        ini_set('session.serialize_handler', 'php');
    }

    protected function tearDown(): void
    {
        ini_set('session.serialize_handler', $this->format);
    }

    /** @param list<string> $tokens */
    private static function session(array $tokens, array $more = [], int $expire = 1000): string
    {
        $data = ['xoopsUserId' => 1, 'XOOPS_TOKEN_SESSION' => array_map(static fn (string $token): array => ['id' => 'x', 'token' => $token, 'expire' => $expire], $tokens)];
        $text = '';
        foreach ($more + $data as $name => $value) {
            $text .= $name . '|' . serialize($value);
        }

        return $text;
    }

    /** @return list<string> */
    private static function tokens(string $session): array
    {
        self::assertSame(1, preg_match('/XOOPS_TOKEN_SESSION\|(a:.*)$/s', $session, $found));
        $tokens = array_column(unserialize($found[1], ['allowed_classes' => false]), 'token');
        sort($tokens);

        return $tokens;
    }

    #[Test]
    public function tokensOfAnotherRequestStayAndUsedOnesDoNotReturn(): void
    {
        $merged = \XoopsSessionTokens::merge(self::session(['a', 'used']), self::session(['a', 'form']), self::session(['a', 'used', 'mine']));

        self::assertSame(['a', 'form', 'mine'], self::tokens($merged));
    }

    #[Test]
    public function aTokenThatThisRequestUsedStaysUsed(): void
    {
        $merged = \XoopsSessionTokens::merge(self::session(['a', 'b']), self::session(['a', 'b', 'c']), self::session(['b']));

        self::assertSame(['b', 'c'], self::tokens($merged));
    }

    #[Test]
    public function otherValuesAreThoseOfTheRequestThatEndsLast(): void
    {
        $merged = \XoopsSessionTokens::merge(self::session(['a'], ['page' => 1]), self::session(['b'], ['page' => 2, 'new' => 'x']), self::session(['a'], ['page' => 3]));

        self::assertStringStartsWith('page|i:3;xoopsUserId|i:1;', $merged);
        self::assertStringNotContainsString('new|', $merged);
        self::assertSame(['b'], self::tokens($merged));
    }

    #[Test]
    public function theLongerTimeOfAFormWins(): void
    {
        $merged = \XoopsSessionTokens::merge(self::session(['a']), self::session(['a'], [], 5000), self::session(['a'], [], 1000));

        self::assertStringContainsString('i:5000;', $merged);
    }

    /** @return array<string, array{string, string, string}> */
    public static function untouched(): array
    {
        $object = new \stdClass();

        return [
            'nothing else happened'   => [self::session(['a']), self::session(['a']), self::session(['b'])],
            'another account'         => [self::session(['a']), self::session(['a', 'b']), str_replace('xoopsUserId|i:1;', 'xoopsUserId|i:2;', self::session(['a']))],
            'signed out'              => [self::session(['a']), self::session(['a', 'b']), 'other|i:1;'],
            'signed in meanwhile'     => ['x|i:1;', self::session(['a']), 'x|i:2;'],
            'a session with references' => [self::session(['a']), self::session(['a', 'b']), self::session(['a'], ['x' => [$object, $object]])],
            'not a session'           => [self::session(['a']), 'broken', self::session(['b'])],
            'cut'                     => [self::session(['a']), substr(self::session(['a', 'b']), 0, -5), self::session(['b'])],
            'a list of something else' => ['L_SESSION|a:0:{}', 'L_SESSION|' . serialize(['x']), 'L_SESSION|' . serialize(['y'])],
        ];
    }

    #[Test]
    #[DataProvider('untouched')]
    public function theSessionStaysAsItIs(string $before, string $stored, string $mine): void
    {
        self::assertSame($mine, \XoopsSessionTokens::merge($before, $stored, $mine));
    }

    #[Test]
    public function aTextThatLooksLikeTokensAddsNone(): void
    {
        $trap   = 'x";XOOPS_TOKEN_SESSION|' . serialize([['id' => 'x', 'token' => 'trap', 'expire' => 9999]]);
        $merged = \XoopsSessionTokens::merge(self::session(['a']), self::session(['a', 'b'], ['text' => $trap]), self::session(['a']));

        self::assertSame(['a', 'b'], self::tokens($merged));
    }

    #[Test]
    public function allKindsOfValuesAreRead(): void
    {
        $more   = ['n' => null, 'b' => true, 'd' => 1.5E-7, 'm' => -INF, 's' => 'ä|";}', 'o' => new \ArrayObject([1, 'x' => ['y']]), 'e' => [], 'deep' => [[['z' => [null]]]]];
        $merged = \XoopsSessionTokens::merge(self::session(['a'], $more), self::session(['a', 'b'], $more), self::session(['a'], $more));

        self::assertSame(['a', 'b'], self::tokens($merged));
        self::assertStringStartsWith(substr(self::session([], $more), 0, -6), $merged);
    }

    #[Test]
    public function theNumberAndTheSizeStayLimited(): void
    {
        $many = array_map(static fn (int $i): string => 'token' . $i, range(1, 100));
        self::assertCount(150, self::tokens(\XoopsSessionTokens::merge(self::session([]), self::session($many), self::session(array_map(static fn (string $token): string => 'n' . $token, $many)))));

        $large  = ['large' => str_repeat('x', 59900)];
        $merged = \XoopsSessionTokens::merge(self::session(['a', 'used']), self::session(['a', 'b', 'c', 'd']), self::session(['a', 'used', 'mine'], $large));
        self::assertSame(['a', 'mine'], self::tokens($merged), 'no room for other forms, but a used token stays used');

        $mine = self::session(['a'], $large);
        self::assertSame($mine, \XoopsSessionTokens::merge(self::session(['a']), 'OTHER' . strstr(self::session(['b', 'c', 'd']), '_TOKEN_SESSION') . self::session(['a']), $mine), 'no empty list is added');
    }

    #[Test]
    public function theNewestFormsStayWhenTheListIsFull(): void
    {
        $many   = array_map(static fn (int $i): string => 'token' . $i, range(1, 149));
        $mine   = str_replace('s:5:"token";s:4:"mine";s:6:"expire";i:5000;', 's:5:"token";s:4:"mine";s:6:"expire";i:900;', self::session([...$many, 'mine'], [], 5000));
        $merged = self::tokens(\XoopsSessionTokens::merge(self::session($many, [], 5000), self::session([...$many, 'other'], [], 5000), $mine));

        self::assertCount(150, $merged);
        self::assertContains('mine', $merged, 'a form with a short time is still the newest');
        self::assertContains('other', $merged);
        self::assertNotContains('token1', $merged);
    }
}
