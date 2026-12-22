<?php
/**
 * Tests for the two-factor management template rendered through real Smarty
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
 * @package   core
 * @since     2.7.4
 */

declare(strict_types=1);

namespace Tests\Unit\Include;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

/** Compile and render the shipped template through the vendored Smarty engine. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class Manage2faTemplateTest extends TestCase
{
    #[Test]
    public function realSmartyRendersEveryFormAndEscapesUntrustedValues(): void
    {
        $smartyClass = XOOPS_ROOT_PATH . '/xoops_lib/vendor/smarty/smarty/libs/Smarty.class.php';
        if (!is_file($smartyClass)) {
            self::markTestSkipped('Smarty is not installed in xoops_lib/vendor');
        }
        require_once $smartyClass;
        $directory = sys_get_temp_dir() . '/xoops-2fa-template-' . bin2hex(random_bytes(6));
        mkdir($directory);
        $GLOBALS['xoops'] = new class {
            public function url(string $url): string
            {
                return XOOPS_URL . '/' . $url;
            }
        };
        $smarty = new \Smarty\Smarty();
        $smarty->setLeftDelimiter('<{');
        $smarty->setRightDelimiter('}>');
        $smarty->setCompileDir($directory);
        $smarty->addPluginsDir(XOOPS_ROOT_PATH . '/class/smarty3_plugins');
        $smarty->caching = 0;
        $labels = [];
        foreach (['title', 'paused', 'codes', 'codes_help', 'reset_help', 'enabled', 'enabled_email', 'http', 'scan', 'manual', 'password', 'reset', 'regenerate', 'disable', 'confirm', 'confirm_email', 'enable', 'enable_email', 'choose', 'email_help', 'email_step', 'send', 'step_app', 'step_add', 'step_code', 'code_help', 'code_help_email', 'back'] as $name) {
            $labels[$name] = 'Label ' . $name;
        }
        $base = ['labels' => $labels, 'langcode' => 'en', 'charset' => 'UTF-8', 'account' => '<script>alert(1)</script>',
            'form' => '<form data-rendered="manage"><input name="password"></form>', 'send_form' => '',
            'message' => '', 'error' => '', 'paused' => false, 'codes' => [], 'installed' => true, 'admin_reset' => false,
            'enrolled' => false, 'http_warning' => true, 'secret' => '', 'qr' => '', 'action_url' => XOOPS_URL . '/user.php',
            'token_html' => '<input type="hidden" name="XOOPS_TOKEN" value="csrf">', 'uid' => 9, 'confirm_setup' => false,
            'lang_code' => 'Code', 'lang_recovery' => 'Recovery', 'back_url' => XOOPS_URL . '/userinfo.php?uid=9', 'by_email' => false];
        try {
            foreach ([
                'begin' => [],
                'confirm' => ['confirm_setup' => true, 'secret' => '<img src=x onerror=alert(1)>'],
                'regenerate' => ['enrolled' => true],
                'reset' => ['admin_reset' => true],
                'send' => ['enrolled' => true, 'by_email' => true, 'send_form' => '<form data-rendered="send"></form>'],
            ] as $case => $overrides) {
                $smarty->assign($overrides + $base);
                $html = $smarty->fetch('file:' . XOOPS_ROOT_PATH . '/modules/system/templates/system_user2fa_manage.tpl');
                self::assertStringContainsString('<h1>Label title</h1>', $html, $case);
                self::assertStringNotContainsString('<html', $html, 'the theme supplies the document');
                self::assertStringContainsString('Label http', $html, $case);
                self::assertStringNotContainsString('<script>', $html, $case);
                self::assertStringContainsString('&lt;script&gt;', $html, $case);
                self::assertStringContainsString('<form data-rendered="manage"><input name="password"></form>', $html, 'the rendered form passes through unescaped');
                self::assertStringNotContainsString('<img src=x', $html, 'the template itself prints no untrusted value');
                if ('send' === $case) {
                    self::assertStringContainsString('<form data-rendered="send"></form>', $html);
                } else {
                    self::assertStringNotContainsString('data-rendered="send"', $html, $case);
                }
            }
            $smarty->assign(['codes' => ['<unsafe>']] + $base);
            $html = $smarty->fetch('file:' . XOOPS_ROOT_PATH . '/modules/system/templates/system_user2fa_manage.tpl');
            self::assertStringContainsString('&lt;unsafe&gt;', $html);
            self::assertStringContainsString('Label http', $html);
            self::assertStringNotContainsString('<form', $html, 'the codes page shows the codes, not the form');
        } finally {
            foreach (glob($directory . '/*') as $compiled) { unlink($compiled); }
            rmdir($directory);
        }
    }
}
