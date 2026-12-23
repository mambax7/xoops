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

final class DebugModeCheck implements Check
{
    public function id(): string
    {
        return 'security.debug_mode';
    }

    public function run(Context $context): array
    {
        if (!$context->hasConfig('debug_mode')) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'config_unavailable'])];
        }
        $mode = (int) $context->config('debug_mode');
        if ($mode !== 0 && $context->isDevelopment()) {
            return [new Finding($this->id(), Severity::NotApplicable, null, ['debug_mode' => $mode, 'reason' => 'development_site'])];
        }
        if ($mode !== 0) {
            return [new Finding(
                $this->id(),
                Severity::Warning,
                null,
                ['debug_mode' => $mode],
                [],
                new Recommendation('/modules/system/admin.php?fct=preferences&op=show&confcat_id=1'),
            )];
        }

        return [new Finding($this->id(), Severity::Passed, null, ['debug_mode' => 0])];
    }
}
