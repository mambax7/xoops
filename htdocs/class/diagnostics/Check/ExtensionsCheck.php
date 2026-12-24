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

/** The installer's extension rules, run again on the live site. */
final class ExtensionsCheck implements Check
{
    /**
     * @param array<string, list<string>>|list<string> $extensions names, or name => symbols that must exist
     */
    public function __construct(
        private readonly string $id,
        private readonly array $extensions,
        private readonly Severity $severityWhenMissing,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function run(Context $context): array
    {
        if ($context->isCli()) {
            // The CLI may load a different set of extensions than the web server.
            return [new Finding($this->id, Severity::Unknown, null, ['reason' => 'web_extensions_not_visible_on_cli'])];
        }
        $findings = [];
        foreach ($this->extensions as $key => $value) {
            [$extension, $symbols] = is_array($value) ? [(string) $key, $value] : [(string) $value, []];
            $missing = [];
            foreach ($symbols as $symbol) {
                if (!$context->php->symbolAvailable($symbol)) {
                    $missing[] = $symbol;
                }
            }
            if (!$context->php->extensionLoaded($extension)) {
                $findings[] = new Finding($this->id, $this->severityWhenMissing, $extension, ['extension' => $extension]);
            } elseif ($missing !== []) {
                $findings[] = new Finding(
                    $this->id,
                    $this->severityWhenMissing,
                    $extension,
                    ['extension' => $extension, 'missing_symbols' => implode(', ', $missing)],
                );
            }
        }

        return $findings !== []
            ? $findings
            : [new Finding($this->id, Severity::Passed, null, ['checked' => count($this->extensions)])];
    }
}
