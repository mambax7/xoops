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

/** A directory XOOPS has to write to. */
final class DirectoryWritableCheck implements Check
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
        if ($context->files->isWritable($this->path)) {
            return [new Finding($this->id, Severity::Passed)];
        }

        return [new Finding(
            $this->id,
            Severity::Warning,
            null,
            ['exists' => $context->files->isDir($this->path)],
            ['path' => $this->path],
            new Recommendation(null, $this->legacyConstant, $this->path),
        )];
    }
}
