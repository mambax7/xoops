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

/** One on/off php.ini setting with a safe and an unsafe state. */
final class PhpIniCheck implements Check
{
    public function __construct(
        private readonly string $id,
        private readonly string $setting,
        private readonly bool $safeValue,
        private readonly Severity $severity,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    /** A boolean php.ini value as PHP reads it: on, yes, true, or any non-zero number. */
    public static function enabled(string $raw): bool
    {
        $value = strtolower(trim($raw));

        return in_array($value, ['on', 'yes', 'true'], true) || (is_numeric($value) && (int) $value !== 0);
    }

    public function run(Context $context): array
    {
        if ($context->isCli()) {
            return [new Finding($this->id, Severity::Unknown, null, ['reason' => 'web_setting_not_visible_on_cli'])];
        }
        $raw = $context->php->ini($this->setting);
        if ($raw === null) {
            return [new Finding($this->id, Severity::Unknown, null, ['reason' => 'ini_unreadable'])];
        }
        $on = self::enabled($raw);

        return [new Finding($this->id, $on === $this->safeValue ? Severity::Passed : $this->severity, null, ['setting' => $this->setting, 'on' => $on])];
    }
}
