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

/** A file that the web server should not be able to change. Only the permission is tested; the file is not read. */
final class FileNotWritableCheck implements Check
{
    public function __construct(
        private readonly string $id,
        private readonly string $path,
        private readonly ?string $legacyConstant = null,
        private readonly bool $unknownWhenMissing = false,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function run(Context $context): array
    {
        if ($this->unknownWhenMissing && !$context->files->isFile($this->path)) {
            return [new Finding($this->id, Severity::NotApplicable, null, ['reason' => 'file_not_found'])];
        }
        if ($context->files->isWritable($this->path)) {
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
