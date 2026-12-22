<?php

declare(strict_types=1);

namespace Tests\Unit\Include;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\System\SourceFileTestTrait;

require_once dirname(__DIR__) . '/modules/system/SourceFileTestTrait.php';

/**
 * common.php binds every authenticated request to the account's factor row:
 * an enrolled row ends a session whose stored generation is not the row's,
 * and a required factor that was never presented ends the session.
 * common.php cannot be included in a unit test, so the shape is pinned from
 * source. The remember-me restore's own factor checks are executed in
 * LoginSessionBehaviourTest.
 *
 * @category  XoopsTest
 * @package   XoopsCore27
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
final class SessionFactorBindingTest extends TestCase
{
    use SourceFileTestTrait;

    private string $session = '';

    protected function setUp(): void
    {
        $this->loadSourceFile('htdocs/include/common.php');
        $b = strpos($this->sourceContent, 'Log user in and deal with Sessions and Cookies');
        $c = strpos($this->sourceContent, "triggerEvent('core.include.common.auth.success')");
        self::assertNotFalse($b);
        self::assertNotFalse($c);
        $this->session = substr($this->sourceContent, $b, $c - $b);
    }

    #[Test]
    public function anEstablishedSessionIsEndedOnAGenerationMismatchOrAnUnverifiedRequiredFactor(): void
    {
        self::assertStringContainsString("\$factorRow = xoops_getHandler('user2fa')->getRow((int) \$_SESSION['xoopsUserId']);", $this->session);
        // any present row but a disabled one is checked, with the handler's own state (never "none")
        self::assertStringContainsString("if (is_array(\$factorRow) && XoopsUser2faHandler::ROW_DISABLED !== \$factorRow['state']) {", $this->session);
        self::assertStringContainsString('$factorState = XoopsUser2faHandler::STATE_UNAVAILABLE;', $this->session);
        // the secret is never opened on session restore; the challenge page resolves the exact state
        self::assertStringNotContainsString('stateOfRow(', $this->session);
        self::assertStringContainsString("!is_string(\$stored) || !hash_equals((string) \$factorRow['generation'], \$stored)", $this->session);
        self::assertStringContainsString("\$_SESSION['xoops2faGeneration'] = is_array(\$factorRow) ? (string) \$factorRow['generation'] : '';", $this->session);
        self::assertStringContainsString("XoopsUser2faHandler::mustChallenge(XoopsUser2faHandler::policy(\$xoopsConfig), \$factorState) && true !== (\$_SESSION['xoops2faVerified'] ?? false)", $this->session);
        // a failed lookup logs and continues, and skips both checks
        self::assertStringContainsString('trigger_error(', $this->session);
        self::assertStringContainsString('$factorRow = false;', $this->session);
        self::assertStringContainsString('} elseif (false !== $factorRow) {', $this->session);
        self::assertStringContainsString('if (!$endSession && false !== $factorRow', $this->session);
        // one cleanup path serves the inactive account and the factor mismatch
        self::assertSame(1, substr_count($this->session, 'session_destroy();'));
        self::assertStringContainsString('if ($endSession) {', $this->session);
    }

    #[Test]
    public function commonNeverRenewsTheRememberMeCookie(): void
    {
        // The cookie expires 30 days after the password sign-in that issued it.
        self::assertStringNotContainsString('TokenFactory::build', $this->sourceContent);
        self::assertStringNotContainsString('rememberKey(', $this->sourceContent);
    }
}
