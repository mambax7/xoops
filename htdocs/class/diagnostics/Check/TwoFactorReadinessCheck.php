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
use Xoops\Diagnostics\Rules;
use Xoops\Diagnostics\Severity;

/** Two-factor enrollment and code verification need the sodium extension. */
final class TwoFactorReadinessCheck implements Check
{
    public function id(): string
    {
        return 'security.two_factor_ready';
    }

    public function run(Context $context): array
    {
        if ($context->isCli()) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'web_extensions_not_visible_on_cli'])];
        }
        $sodium  = $context->php->extensionLoaded('sodium');
        $missing = [];
        foreach (Rules::TWO_FACTOR_SYMBOLS as $symbol) {
            if (!$context->php->symbolAvailable($symbol)) {
                $missing[] = $symbol;
            }
        }
        $ready = $sodium && $missing === [];

        return [new Finding($this->id(), $ready ? Severity::Passed : Severity::Warning, null, ['sodium' => $sodium, 'functions_missing' => count($missing)])];
    }
}
