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

declare(strict_types=1);

namespace Xoops\Upgrade\Tests\Upgrade;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Xoops\Upgrade\UpgradeControl;
use XoopsMySQLDatabase;

require_once dirname(__DIR__) . '/fixtures/XoopsMySQLDatabaseStub.php';

/**
 * The welcome form asks for a backup confirmation before the first patch runs.
 *
 * @category  Xoops\Upgrade\Tests
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class UpgradeControlFormTest extends TestCase
{
    protected function setUp(): void
    {
        // The form's button text; defined per process, so no other test sees it.
        if (!defined('_CONTINUE')) {
            define('_CONTINUE', 'Continue');
        }
    }

    #[Test]
    public function aConfirmationLabelAddsARequiredCheckboxWithAnEscapedLabel(): void
    {
        $form = $this->control()->oneButtonContinueForm('index.php', ['action' => 'next'], 'Backup of <db> & files');

        self::assertStringContainsString('type="checkbox" name="confirmed" value="1" required>', $form);
        self::assertStringContainsString('Backup of &lt;db&gt; &amp; files', $form);
        self::assertLessThan(strpos($form, '<button'), strpos($form, 'name="confirmed"'));
    }

    #[Test]
    public function withoutALabelTheFormHasNoCheckbox(): void
    {
        self::assertStringNotContainsString('checkbox', $this->control()->oneButtonContinueForm());
    }

    #[Test]
    public function finishRequiresTheSessionTokenInThePostBody(): void
    {
        require_once dirname(__DIR__, 3) . '/htdocs/xoops_lib/vendor/autoload.php';
        $control = $this->control();
        $token = bin2hex(random_bytes(32));
        $_GET = ['action' => 'finish', 'upgrade_token' => $token];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_POST = [];
        self::assertSame('', $control->requestedAction($token), 'GET must not finish the wizard');

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['action' => 'finish'];
        self::assertSame('', $control->requestedAction($token), 'Missing POST token');
        $_POST['upgrade_token'] = str_repeat('x', 64);
        self::assertSame('', $control->requestedAction($token), 'Wrong POST token');
        $_POST['upgrade_token'] = $token;
        self::assertSame('finish', $control->requestedAction($token));
        $control->needUpgrade = true;
        self::assertSame('', $control->requestedAction($token), 'Unapplied patches remain');
        $_POST['action'] = 'next';
        self::assertSame('next', $control->requestedAction($token));
    }

    private function control(): UpgradeControl
    {
        return new UpgradeControl($this->createMock(XoopsMySQLDatabase::class));
    }
}
