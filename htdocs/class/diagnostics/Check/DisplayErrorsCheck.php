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
use Xoops\Diagnostics\Severity;

final class DisplayErrorsCheck implements Check
{
    public function id(): string
    {
        return 'security.display_errors';
    }

    public function run(Context $context): array
    {
        if ($context->isCli()) {
            // The CLI has its own php.ini; its value says nothing about the web server.
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'web_setting_not_visible_on_cli'])];
        }
        $raw = $context->php->ini('display_errors');
        if ($raw === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'ini_unreadable'])];
        }
        // PHP's own reading: on/yes/true, any non-zero number, "stdout" and "stderr" all display errors.
        $on = PhpIniCheck::enabled($raw) || in_array(strtolower(trim($raw)), ['stdout', 'stderr'], true);

        if ($on && $context->isDevelopment()) {
            return [new Finding($this->id(), Severity::NotApplicable, null, ['display_errors' => true, 'reason' => 'development_site'])];
        }

        return [new Finding($this->id(), $on ? Severity::Warning : Severity::Passed, null, ['display_errors' => $on])];
    }
}
