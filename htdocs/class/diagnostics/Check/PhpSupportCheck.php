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

/**
 * Judges the PHP branch by whether it still receives security fixes, not by
 * whether a newer version exists.
 */
final class PhpSupportCheck implements Check
{
    /**
     * @param array<string, string> $endOfSupport branch => date (Y-m-d)
     */
    public function __construct(
        private readonly array $endOfSupport,
        private readonly string $asOf,
        private readonly int $warnDaysBefore = 183,
    ) {
    }

    public static function fromDataFile(string $file): self
    {
        $data = is_file($file) ? require $file : [];

        return new self(
            is_array($data['php'] ?? null) ? $data['php'] : [],
            is_string($data['as_of'] ?? null) ? $data['as_of'] : '',
        );
    }

    public function id(): string
    {
        return 'php.security_support';
    }

    public function run(Context $context): array
    {
        if ($context->isCli()) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'web_setting_not_visible_on_cli'])];
        }
        if (preg_match('/^(\d+\.\d+)/', $context->php->version(), $match) !== 1) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'check_failed'])];
        }
        $branch = $match[1];
        $end    = $this->endOfSupport[$branch] ?? null;
        if ($end === null) {
            $known = array_keys($this->endOfSupport);
            usort($known, 'version_compare');
            // Older than everything listed is long out of support; newer was released after the table.
            if ($known !== [] && version_compare($branch, $known[0], '<')) {
                return [new Finding($this->id(), Severity::Critical, null, ['branch' => $branch, 'until' => 'before ' . $this->endOfSupport[$known[0]], 'as_of' => $this->asOf])];
            }

            return [new Finding($this->id(), Severity::Unknown, null, ['branch' => $branch, 'as_of' => $this->asOf, 'reason' => 'released_after_support_table'])];
        }
        $evidence = ['branch' => $branch, 'until' => $end, 'as_of' => $this->asOf];
        $endTime  = strtotime($end . ' 23:59:59 UTC');
        if ($endTime === false) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'check_failed'])];
        }
        if ($context->now > $endTime) {
            return [new Finding($this->id(), Severity::Critical, null, $evidence)];
        }
        if ($context->now > $endTime - $this->warnDaysBefore * 86400) {
            return [new Finding($this->id(), Severity::Warning, null, $evidence)];
        }

        return [new Finding($this->id(), Severity::Passed, null, $evidence)];
    }
}
