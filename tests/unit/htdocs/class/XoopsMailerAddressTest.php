<?php

declare(strict_types=1);

namespace htdocsclass;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once XOOPS_ROOT_PATH . '/class/xoopsmailer.php';

/**
 * Addresses of XoopsMailer: valid ones are not lost, and a wrong one does not stop the others.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */
#[CoversClass(\XoopsMailer::class)]
final class XoopsMailerAddressTest extends TestCase
{
    /** @return array{\XoopsMailer, object} the mailer, and the transport with the list "sent" */
    private function mailer(): array
    {
        $transport = new class (true) extends \PHPMailer\PHPMailer\PHPMailer {
            /** @var list<string> */
            public array $sent = [];

            public function send()
            {
                $this->sent = [...$this->sent, ...array_column($this->getToAddresses(), 0)];

                return true;
            }
        };
        $mailer = new class extends \XoopsMailer {
            public function __construct()
            {
            }
        };
        $mailer->multimailer = $transport;
        $mailer->reset();

        return [$mailer, $transport];
    }

    #[Test]
    public function anAddressWithAPlusSignIsKept(): void
    {
        [$mailer] = $this->mailer();
        $mailer->setToEmails(['anna+xoops@example.com', ' tom@example.com ', '']);

        $this->assertSame(['anna+xoops@example.com', 'tom@example.com'], $mailer->toEmails);
    }

    #[Test]
    public function aWrongAddressIsReportedAndTheNextOneStillGetsItsMail(): void
    {
        [$mailer, $transport] = $this->mailer();

        $this->assertFalse($mailer->sendMail('not an address', 'Hello', 'Text', ''));
        $this->assertFalse($mailer->sendMail('', 'Hello', 'Text', ''));
        $this->assertCount(2, $mailer->getErrors(false));

        $this->assertTrue($mailer->sendMail('anna+xoops@example.com', 'Hello', 'Text', ''));
        $this->assertSame(['anna+xoops@example.com'], $transport->sent);
    }
}
