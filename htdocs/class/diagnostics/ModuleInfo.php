<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

final readonly class ModuleInfo
{
    /**
     * @param string|null                $versionFiles  null when xoops_version.php could not be read
     * @param array<string, string>|null $minDb
     * @param bool|null                  $updatePending null when the versions could not be compared
     * @param string|null                $problem       'folder_missing' or 'metadata_error' when the module could not be read
     */
    public function __construct(
        public string $dirname,
        public bool $active,
        public string $versionDb,
        public ?string $versionFiles,
        public ?string $minPhp = null,
        public ?string $minXoops = null,
        public ?array $minDb = null,
        public ?bool $updatePending = null,
        public bool $hasPreload = false,
        public ?string $problem = null,
    ) {
    }
}
