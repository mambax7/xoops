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
 * xoops_lib and xoops_data belong outside the document root.
 *
 * The comparison is the one admin.php has always made, quirks included: strpos()
 * matches anywhere in the path, not only at its start. That is kept so the
 * dashboard banner does not change; tightening it is a separate decision.
 */
final class PathOutsideDocrootCheck implements Check
{
    public function __construct(
        private readonly string $id,
        private readonly string $path,
        private readonly ?string $legacyConstant = null,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function run(Context $context): array
    {
        $insideRoot = str_contains($this->path . '/', $context->rootPath . '/');

        // Without a request there is no document root to compare with. The legacy
        // test would compare against "/" and match every path.
        if (!$insideRoot && $context->request === null) {
            return [new Finding($this->id, Severity::Unknown, null, ['reason' => 'no_document_root_on_cli'])];
        }

        $insideDocroot = $context->request !== null
            && str_contains($this->path . '/', $context->request->documentRoot . '/');

        if ($insideRoot || $insideDocroot) {
            return [new Finding(
                $this->id,
                Severity::Warning,
                null,
                [],
                ['path' => $this->path],
                new Recommendation(null, $this->legacyConstant, $this->path),
            )];
        }

        return [new Finding($this->id, Severity::Passed)];
    }
}
