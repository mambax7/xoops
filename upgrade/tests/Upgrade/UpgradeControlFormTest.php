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

    #[Test]
    public function finishNamesBothMissingAndThrowingPatchFoldersUntilTheyAreFixed(): void
    {
        $control = $this->getMockBuilder(UpgradeControl::class)
            ->setConstructorArgs([$this->createMock(XoopsMySQLDatabase::class)])
            ->onlyMethods(['getDirList'])
            ->getMock();
        $control->loadLanguage('finish');
        $relative = 'tests/tmp/upd_old-to-' . bin2hex(random_bytes(6));
        $folder = dirname(__DIR__, 2) . '/' . $relative;
        mkdir($folder, 0700, true);
        $valid = $folder . '-valid';
        mkdir($valid, 0700);
        file_put_contents($valid . '/index.php', '<?php return ' . var_export(CompletedPatch::class, true) . ';');
        $control->method('getDirList')->willReturn([$relative, $relative . '-valid']);
        try {
            foreach (['missing', 'throwing'] as $case) {
                if ($case === 'throwing') {
                    file_put_contents($folder . '/index.php', '<?php throw new RuntimeException("fixture failure");');
                }
                set_error_handler(static fn (): bool => true, E_USER_WARNING);
                try {
                    $control->buildUpgradeQueue();
                } finally {
                    restore_error_handler();
                }
                self::assertCount(1, $control->upgradeQueue);
                self::assertSame(0, $control->countUpgradeQueue());
                $message = $control->incompleteMessage();
                self::assertStringContainsString(basename($folder), $message);
                self::assertStringContainsString('reload', $message);
                self::assertStringNotContainsString('fixture failure', $message);
                self::assertStringNotContainsString('tests/tmp', $message);
                self::assertFalse($control->canFinish());
            }

            file_put_contents($folder . '/index.php', '<?php return ' . var_export(CompletedPatch::class, true) . ';');
            $control->buildUpgradeQueue();
            self::assertTrue($control->canFinish());
            self::assertSame(_XOOPS_UPGRADE_INCOMPLETE, $control->incompleteMessage());
        } finally {
            if (is_file($folder . '/index.php')) {
                unlink($folder . '/index.php');
            }
            rmdir($folder);
            unlink($valid . '/index.php');
            rmdir($valid);
        }
    }

    private function control(): UpgradeControl
    {
        return new UpgradeControl($this->createMock(XoopsMySQLDatabase::class));
    }
}

final class CompletedPatch extends \Xoops\Upgrade\XoopsUpgrade
{
}
