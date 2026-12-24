<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Check;

use Xoops\Diagnostics\Check;
use Xoops\Diagnostics\Context;
use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Recommendation;
use Xoops\Diagnostics\Severity;

/** Reports the transport and whether a From address is set. Never the address, host or credentials. */
final class MailFromCheck implements Check
{
    public function id(): string
    {
        return 'mail.from_address';
    }

    public function run(Context $context): array
    {
        if (!$context->hasConfig('mail_from_set')) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'config_unavailable'])];
        }
        $evidence = ['method' => (string) $context->config('mail_method'), 'from_set' => (bool) $context->config('mail_from_set')];
        if (!$context->config('mail_from_set')) {
            return [new Finding(
                $this->id(),
                Severity::Warning,
                null,
                $evidence,
                [],
                new Recommendation('/modules/system/admin.php?fct=preferences&op=show&confcat_id=6'),
            )];
        }

        return [new Finding($this->id(), Severity::Passed, null, $evidence)];
    }
}
