<?php
/**
 * The template check of the upgrade says what the shipped Smarty does.
 *
 * @category  Tests
 * @package   XOOPS
 * @author    XOOPS Development Team
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */

declare(strict_types=1);

namespace Tests\Unit\Class\Smarty5;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smarty\Exception;
use Smarty\Smarty;
use Xoops\Core\Smarty\XoopsPhpFunctionsExtension;
use Xoops\Upgrade\Smarty5TemplateChecks;

final class UpgradeRulesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        self::load();
    }

    private static function load(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/smarty5/XoopsPhpFunctionsExtension.php';
        require_once dirname(XOOPS_ROOT_PATH) . '/upgrade/class/Xoops/Upgrade/ScannerProcess.php';
        require_once dirname(XOOPS_ROOT_PATH) . '/upgrade/class/Xoops/Upgrade/Smarty5TemplateChecks.php';
    }

    private static function render(string $template): string
    {
        $smarty = new Smarty();
        $smarty->setLeftDelimiter('<{');
        $smarty->setRightDelimiter('}>');
        $smarty->setCompileDir(sys_get_temp_dir() . '/xoops-upgrade-rules');
        $smarty->addExtension(new XoopsPhpFunctionsExtension());
        $smarty->assign(['list' => [1, 2], 'ts' => 0]);

        return $smarty->fetch('string:' . $template);
    }

    /** A file that can be loaded, so only the scope can be refused. */
    private static function config(): string
    {
        $file = sys_get_temp_dir() . '/xoops-upgrade-rules.conf';
        file_put_contents($file, "x = 1\n");

        return str_replace('\\', '/', $file);
    }

    /** @return iterable<string, array{string, string}> a rule, and a template that it reports */
    public static function refused(): iterable
    {
        self::load();
        yield 'php' => ['php_tag', '<{php}>echo 1;<{/php}>'];
        yield 'include_php' => ['php_tag', '<{include_php file="x.php"}>'];
        yield 'block_parent' => ['block_parent', '<{block name="b"}><{block_parent}><{/block}>'];
        yield 'parent' => ['block_parent', '<{block name="b"}><{parent}><{/block}>'];
        yield 'block_child' => ['block_child', '<{block name="b"}><{block_child}><{/block}>'];
        yield 'child' => ['block_child', '<{block name="b"}><{child}><{/block}>'];
        yield 'token' => ['php_token', '<input type="hidden" name="XOOPS_TOKEN_REQUEST" value="<{php}>echo $GLOBALS[\'xoopsSecurity\']->createToken();<{/php}>"/>'];
        yield 'block of XOOPS' => ['xoops_block', '<{block id=80}>'];
        yield 'insert' => ['insert', '<{insert name="x"}>'];
        yield 'make_nocache' => ['make_nocache', '<{make_nocache $ts}>'];
        yield 'scope' => ['config_load_scope', '<{config_load file="' . self::config() . '" scope="global"}>'];
        yield 'space' => ['native_modifier', '<{if reset ($list)}><{/if}>'];
        foreach (explode('|', Smarty5TemplateChecks::REFUSED_FUNCTIONS) as $function) {
            yield $function => ['native_modifier', '<{$list|' . $function . '}>'];
            yield $function . '()' => ['native_modifier', '<{if ' . $function . '($list)}><{/if}>'];
        }
    }

    #[DataProvider('refused')]
    public function testWhatStopsIsReportedAndDoesStop(string $rule, string $template): void
    {
        $entry = Smarty5TemplateChecks::rules()[$rule];
        self::assertSame(Smarty5TemplateChecks::TIER_STOPS, $entry['tier']);
        self::assertSame(1, preg_match($entry['pattern'], $template));

        $this->expectException(Exception::class);
        self::render($template);
    }

    /** @return iterable<string, array{string, string}> a template that works, and its text */
    public static function accepted(): iterable
    {
        yield 'text' => ['<{"a b"|ucwords}>', 'A B'];
        yield 'arguments' => ['<{"a"|str_replace:"b":"cac"}>', 'cbc'];
        yield 'function' => ['<{if floor(1.6) == 1}>one<{/if}>', 'one'];
        yield 'pattern' => ['<{if preg_match("/b/", "abc")}>yes<{/if}>', 'yes'];
        yield 'list' => ['<{$list|array_values|sizeof}>', '2'];
        yield 'escaped' => ['<{"&lt;"|htmlspecialchars_decode}>', '<'];
        yield 'own block' => ['<{block name="b"}>x<{/block}>', 'x'];
        yield 'same name' => ['<{foreach from=$list item=list}><{$list}><{/foreach}>', '12'];
        yield 'quoted' => ['<{"use reset(x) or x|end"|default:"end (x)"}>', 'use reset(x) or x|end'];
        yield 'escaped quotes' => ['<{"say \\"reset(x)\\""}>', 'say "reset(x)"'];
        yield 'config' => ['<{config_load file="' . self::config() . '"}><{#x#}>', '1'];
        yield 'literal' => ['a <% b %>', 'a <% b %>'];
    }

    #[DataProvider('accepted')]
    public function testWhatWorksIsNotReported(string $template, string $expected): void
    {
        self::assertSame($expected, self::render($template));
        foreach (Smarty5TemplateChecks::rules() as $id => $rule) {
            self::assertSame(0, preg_match($rule['pattern'], $template), $id);
        }
    }

    public function testEveryOfferedFunctionExists(): void
    {
        foreach (XoopsPhpFunctionsExtension::FUNCTIONS as $function) {
            self::assertTrue(function_exists($function), $function);
        }
    }
}
