<?php
/**
 * @copyright   2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author      XOOPS Project
 */

declare(strict_types=1);

namespace modulessystem;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use XoopsFormRenderer;
use XoopsFormRendererInterface;
use XoopsFormRendererLegacy;
use XoopsFormRendererLegacySwitch;

/**
 * The yes/no questions of the System blocks send the same options as before, as radio buttons and as a switch.
 */
final class SystemBlockYesNoTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once XOOPS_ROOT_PATH . '/class/xoopsformloader.php';
        require_once XOOPS_ROOT_PATH . '/class/xoopsform/renderer/XoopsFormRendererLegacySwitch.php';
        require_once XOOPS_ROOT_PATH . '/modules/system/blocks/system_blocks.php';
        foreach (['DISPLAY' => 'Show %s', 'DISPLAYA' => 'Show avatars?', 'PWWIDTH' => 'Width', 'PWHEIGHT' => 'Height', 'LOGO' => 'Logo %s', 'SADMIN' => 'Show admins?', 'THSHOW' => 'Show a picture?', 'THWIDTH' => 'Width', 'BLOCK_HEIGHT' => 'Height'] as $name => $text) {
            defined('_MB_SYSTEM_' . $name) || define('_MB_SYSTEM_' . $name, $text);
        }
        defined('_YES') || define('_YES', 'Yes');
        defined('_NO') || define('_NO', 'No');
    }

    protected function tearDown(): void
    {
        XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacy());
    }

    /** @return iterable<string, array{string, list<string>, bool}> */
    public static function blocks(): iterable
    {
        foreach ([true, false] as $switch) {
            $kind = $switch ? ' (switch)' : ' (radio buttons)';
            foreach (['1', '0'] as $answer) {
                yield "new members $answer$kind" => ['b_system_newmembers_edit', ['10', $answer], $switch];
                yield "site info $answer$kind" => ['b_system_info_edit', ['320', '190', 's_poweredby.png', $answer], $switch];
                yield "themes $answer$kind" => ['b_system_themes_edit', [$answer, '80', '6'], $switch];
            }
        }
    }

    /**
     * @param list<string> $options
     */
    #[Test]
    #[DataProvider('blocks')]
    public function anUnchangedFormSendsTheSameOptions(string $function, array $options, bool $switch): void
    {
        $renderer = $switch ? new XoopsFormRendererLegacySwitch() : new XoopsFormRendererLegacy();
        self::assertInstanceOf(XoopsFormRendererInterface::class, $renderer);
        XoopsFormRenderer::getInstance()->set($renderer);
        $html = $function($options);

        self::assertSame($switch ? 1 : 0, substr_count($html, 'role="switch"'));
        self::assertSame($switch ? 0 : 2, preg_match_all('/type=["\']radio["\']/', $html));
        self::assertSame($options, self::submit($html));
    }

    #[Test]
    public function valuesAfterASwitchKeepTheirPosition(): void
    {
        XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacySwitch());
        // the block with the top posters: number, yes/no, then a list of ranks
        $html = "<input type='text' name='options[]' value='10' />" . b_system_edit_yesno('Show avatars?', 1, '1')
            . "<input type='hidden' name='options[]' value='5' /><input type='hidden' name='options[]' value='7' />";

        self::assertSame(['10', '1', '5', '7'], self::submit($html));
    }

    /**
     * What a browser sends and PHP receives.
     *
     * @return list<string>
     */
    private static function submit(string $html): array
    {
        $page = new \DOMDocument();
        $page->loadHTML('<?xml encoding="UTF-8"><form>' . $html . '</form>', LIBXML_NOERROR);
        $pairs = [];
        foreach ($page->getElementsByTagName('input') as $input) {
            if (!in_array($input->getAttribute('type'), ['radio', 'checkbox'], true) || $input->hasAttribute('checked')) {
                $pairs[] = urlencode($input->getAttribute('name')) . '=' . urlencode($input->getAttribute('value'));
            }
        }
        parse_str(implode('&', $pairs), $sent);
        ksort($sent['options']);

        return array_values($sent['options']);
    }
}
