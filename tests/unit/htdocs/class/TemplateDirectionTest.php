<?php
/**
 * Template direction and the legacy RTL flag.
 *
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 *
 * @category  Tests
 * @package   class
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** Check that both generations of theme variables describe the same direction. */
final class TemplateDirectionTest extends TestCase
{
    /**
     * @return array<string, array{?string, string|int|null, string, bool}>
     */
    public static function directions(): array
    {
        return [
            'trim and normalize' => [" RTL\t", '1', 'rtl', true],
            'left to right' => ['Ltr', '0', 'ltr', false],
            'unrecognized direction' => ['auto', '0', 'ltr', false],
            'invalid with legacy RTL' => ['auto', '1', 'rtl', true],
            'English flag fallback' => [' RTL ', '0', 'rtl', true],
            'LTR overrides RTL flag' => ['ltr', '1', 'ltr', false],
            'preserve integer flag' => ['rtl', 1, 'rtl', true],
            'legacy only' => [null, '1', 'rtl', true],
            'missing language constants' => [null, null, 'ltr', false],
        ];
    }

    /** Verify normalized direction, the boolean helper and the legacy flag value. */
    #[DataProvider('directions')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testThemeVariables(?string $raw, string|int|null $flag, string $direction, bool $rtl): void
    {
        if ($raw !== null) {
            define('_TEXT_DIRECTION', $raw);
        }
        if ($flag !== null) {
            define('_RTL', $flag);
        }
        define('_LANGCODE', 'en');
        require_once XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
        require_once XOOPS_ROOT_PATH . '/class/logger/xoopslogger.php';
        require_once XOOPS_ROOT_PATH . '/class/template.php';
        $GLOBALS['xoopsConfig'] = ['debug_mode' => 0, 'theme_set' => 'default', 'template_set' => 'default'];
        // XMF reports invalid declarations and deprecated legacy fallbacks.
        set_error_handler(static fn (int $level, string $message): bool => str_starts_with($message, 'Constant _'), E_USER_WARNING | E_USER_DEPRECATED);
        try {
            $tpl = new XoopsTpl();
        } finally {
            restore_error_handler();
        }
        self::assertSame($direction, $tpl->getTemplateVars('xoops_text_direction'));
        self::assertSame($rtl, $tpl->getTemplateVars('xoops_is_rtl'));
        self::assertSame(is_int($flag) ? $flag : ($rtl ? '1' : '0'), $tpl->getTemplateVars('xoops_rtl'));
    }
}
