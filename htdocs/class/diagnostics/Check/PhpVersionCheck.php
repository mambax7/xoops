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

final class PhpVersionCheck implements Check
{
    public function __construct(private readonly string $minimum)
    {
    }

    public function id(): string
    {
        return 'php.minimum_recommended';
    }

    public function run(Context $context): array
    {
        $evidence = ['running' => $context->php->version(), 'minimum' => $this->minimum];
        if (version_compare($context->php->version(), $this->minimum) < 0) {
            return [new Finding(
                $this->id(),
                Severity::Warning,
                null,
                $evidence,
                [],
                new Recommendation(null, '_AD_WARNING_OLD_PHP', $this->minimum),
            )];
        }

        return [new Finding($this->id(), Severity::Passed, null, $evidence)];
    }
}
