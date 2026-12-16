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

/**
 * Regression tests for the positional and options-array cookie APIs.
 *
 * @category  Xoops
 * @package   core
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
declare(strict_types=1);

namespace Tests\Unit\CookieOptions;

use PHPUnit\Framework\TestCase;

const XOOPS_URL = 'https://www.example.org';

/** Capture the arguments at the PHP boundary without sending a cookie. */
function setcookie(string $name, string $value, array $options): bool
{
    XoopsSetcookieOptionsTest::$sent = [$name, $value, $options];

    return true;
}

function headers_sent(): bool
{
    return false;
}

final class XoopsSetcookieOptionsTest extends TestCase
{
    public static array $sent = [];

    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(XOOPS_ROOT_PATH . '/include/xoopssetcookie.php');
        self::assertIsString($source);
        eval('namespace ' . __NAMESPACE__ . ';' . substr($source, strlen('<?php')));
    }

    protected function tearDown(): void
    {
        self::$sent = [];
    }

    public function testOptionsMatchPositionalCallAndPreserveFalseFlags(): void
    {
        $options = [
            'expires' => 2000000000, 'path' => '/news', 'domain' => 'example.org',
            'secure' => false, 'httponly' => false, 'samesite' => 'Strict',
        ];
        self::assertTrue(xoops_setcookie('language', 'english', $options));
        self::assertEquals(['language', 'english', $options], self::$sent);
        $arrayCall = self::$sent;
        self::assertTrue(xoops_setcookie('language', 'english', 2000000000, '/news', 'example.org', false, false, 'Strict'));
        self::assertEquals($arrayCall, self::$sent);
    }

    public function testDefaultsAndHostOnlyFallbackApplyToArrays(): void
    {
        $server = $_SERVER;
        try {
            $_SERVER['HTTPS'] = 'on';
            self::assertTrue(xoops_setcookie('language', null, ['Domain' => 'other.example.net']));
            self::assertSame(['language', '', [
                'expires' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
            ]], self::$sent);
            self::assertTrue(xoops_setcookie('language', 'arabic', ['secure' => false]));
            self::assertFalse(self::$sent[2]['secure']);
        } finally {
            $_SERVER = $server;
        }
    }

    public function testCannotMixTheTwoSignatures(): void
    {
        $this->expectException(\ValueError::class);
        xoops_setcookie('language', 'english', [], '/');
    }
}
