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

final class TemplateDirectionTest extends TestCase
{
    public static function directions(): array
    {
        return [
            'trim and normalize' => [" RTL\t", '1', 'rtl', true],
            'left to right' => ['Ltr', '0', 'ltr', false],
            'unrecognized direction' => ['auto', '0', 'ltr', false],
            'legacy flag independent' => ['rtl', '0', 'rtl', true],
            'missing language constants' => [null, null, 'ltr', false],
        ];
    }

    #[DataProvider('directions')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testThemeVariables(?string $raw, ?string $flag, string $direction, bool $rtl): void
    {
        if ($raw !== null) {
            define('_TEXT_DIRECTION', $raw);
            define('_RTL', $flag);
        }
        define('_LANGCODE', 'en');
        require_once XOOPS_ROOT_PATH . '/xoops_lib/vendor/autoload.php';
        require_once XOOPS_ROOT_PATH . '/class/logger/xoopslogger.php';
        require_once XOOPS_ROOT_PATH . '/class/template.php';
        $GLOBALS['xoopsConfig'] = ['debug_mode' => 0, 'theme_set' => 'default', 'template_set' => 'default'];
        $tpl = new XoopsTpl();
        self::assertSame($direction, $tpl->getTemplateVars('xoops_text_direction'));
        self::assertSame($rtl, $tpl->getTemplateVars('xoops_is_rtl'));
        self::assertSame($flag ?? '0', $tpl->getTemplateVars('xoops_rtl'));
    }
}
