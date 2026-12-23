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
 * Installer and upgrade wizard directories that are still inside the web root.
 * Reports one finding per directory, as the dashboard banner always did.
 */
final class LeftoverDirectoryCheck implements Check
{
    public function __construct(
        private readonly string $id,
        private readonly string $pattern,
        private readonly Severity $severity,
        private readonly ?string $legacyConstant = null,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function run(Context $context): array
    {
        $findings = [];
        foreach ($context->files->directoriesMatching($context->rootPath . '/' . $this->pattern) as $directory) {
            $findings[] = new Finding(
                $this->id,
                $this->severity,
                // The folder name identifies the finding in a comparison; the full path stays on screen.
                basename($directory),
                [],
                ['path' => $directory],
                new Recommendation(null, $this->legacyConstant, $directory),
            );
        }

        return $findings !== [] ? $findings : [new Finding($this->id, Severity::Passed)];
    }
}
