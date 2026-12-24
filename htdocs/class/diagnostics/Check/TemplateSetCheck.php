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

/**
 * With any template set other than "default", templates are served from the
 * database copy, so an edited or updated .tpl file on disk has no effect.
 */
final class TemplateSetCheck implements Check
{
    public function id(): string
    {
        return 'theme.template_set';
    }

    public function run(Context $context): array
    {
        if (!$context->hasConfig('template_set')) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'config_unavailable'])];
        }
        $set = (string) $context->config('template_set');
        if ($set !== 'default') {
            return [new Finding(
                $this->id(),
                Severity::Warning,
                null,
                ['template_set' => $set],
                [],
                new Recommendation('/modules/system/admin.php?fct=tplsets'),
            )];
        }

        return [new Finding($this->id(), Severity::Passed, null, ['template_set' => 'default'])];
    }
}
