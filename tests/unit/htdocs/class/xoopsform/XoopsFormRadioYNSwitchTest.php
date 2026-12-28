<?php
/**
 * @copyright   2000-2026 XOOPS Project (https://xoops.org)
 * @license     GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author      XOOPS Project
 */

declare(strict_types=1);

namespace xoopsform;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use XoopsFormRadioYN;
use XoopsFormRenderer;
use XoopsFormRendererLegacy;
use XoopsFormRendererLegacySwitch;

require_once XOOPS_ROOT_PATH . '/class/xoopsform/formelement.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsform/formradio.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsform/formradioyn.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsform/renderer/XoopsFormRendererInterface.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsform/renderer/XoopsFormRenderer.php';
require_once XOOPS_ROOT_PATH . '/class/xoopsform/renderer/XoopsFormRendererLegacySwitch.php';

/**
 * A yes/no question is a switch only where a switch sends the same as the two radio buttons.
 */
final class XoopsFormRadioYNSwitchTest extends TestCase
{
    protected function setUp(): void
    {
        XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacySwitch());
    }

    protected function tearDown(): void
    {
        XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacy());
    }

    private function question(string $name = 'allow', mixed $value = 1): XoopsFormRadioYN
    {
        return new XoopsFormRadioYN('Allow?', $name, $value, 'Yes', 'No');
    }

    /** @return array<string, array{mixed, bool}> */
    public static function answers(): array
    {
        return ['1' => [1, true], '"1"' => ['1', true], 'true' => [true, true], '0' => [0, false], '"0"' => ['0', false], 'false' => [false, false]];
    }

    #[Test]
    #[DataProvider('answers')]
    public function drawsOneSwitchThatAlwaysSendsAnAnswer(mixed $value, bool $on): void
    {
        $html = $this->question('allow', $value)->render();

        self::assertStringNotContainsString('type="radio"', $html);
        self::assertSame(1, substr_count($html, 'role="switch"'));
        self::assertSame($on, str_contains($html, ' checked'));
        // PHP keeps the last value of a name: the hidden 0 has to come before the switch
        self::assertMatchesRegularExpression('/<input type="hidden" name="allow" value="0"><input type="checkbox"[^>]* name="allow"[^>]* value="1"/', $html);
    }

    #[Test]
    public function keepsRadioButtonsWhereASwitchDoesNotFit(): void
    {
        $script = $this->question();
        $script->setExtra('onclick="show()"');
        $kept = $this->question();
        $kept->keepRadios();
        $more = $this->question();
        $more->addOption(2, 'Maybe');

        foreach (['no answer yet' => $this->question('allow', null), 'empty' => $this->question('allow', ''), 'list' => $this->question('options[]'), 'list of rows' => $this->question('rows[][enabled]'), 'script' => $script, 'asked for' => $kept, 'three answers' => $more] as $case => $question) {
            self::assertStringNotContainsString('role="switch"', $question->render(), $case);
            self::assertGreaterThanOrEqual(2, substr_count($question->render(), 'type="radio"'), $case);
        }
    }

    #[Test]
    public function otherRenderersKeepTheRadioButtons(): void
    {
        XoopsFormRenderer::getInstance()->set(new XoopsFormRendererLegacy());

        self::assertSame(2, substr_count($this->question()->render(), 'type="radio"'));
    }

    #[Test]
    public function descriptionIsTheTitleAsWithRadioButtons(): void
    {
        $question = $this->question();
        $question->setDescription('Only for <b>members</b>');

        self::assertStringContainsString('title="Allow? - Only for members"', $question->render());
    }

    #[Test]
    public function captionCannotLeaveItsAttribute(): void
    {
        $question = new XoopsFormRadioYN('A "quoted" <b>caption</b>', 'allow', 1, 'Yes', 'No');

        self::assertStringContainsString('aria-label="A &quot;quoted&quot; caption"', $question->render());
    }
}
