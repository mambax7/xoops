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
 * Upload folders without an index file can be listed by a web server that has
 * directory listing switched on. Looks at uploads/ and its direct subfolders.
 */
final class UploadsIndexCheck implements Check
{
    private const INDEX_FILES = ['index.php', 'index.html', 'index.htm'];

    public function id(): string
    {
        return 'storage.uploads_index';
    }

    public function run(Context $context): array
    {
        $uploads = $context->rootPath . '/uploads';
        if (!$context->files->isDir($uploads)) {
            return [new Finding($this->id(), Severity::NotApplicable, null, ['reason' => 'file_not_found'])];
        }
        // The second pattern adds folders that start with a dot, which "*" leaves out.
        $folders = [$uploads, ...$context->files->directoriesMatching($uploads . '/*'), ...$context->files->directoriesMatching($uploads . '/.[!.]*')];
        $missing = 0;
        foreach ($folders as $folder) {
            $found = false;
            foreach (self::INDEX_FILES as $name) {
                $found = $found || $context->files->isFile($folder . '/' . $name);
            }
            $missing += $found ? 0 : 1;
        }

        return [new Finding(
            $this->id(),
            $missing > 0 ? Severity::Warning : Severity::Passed,
            null,
            ['folders_checked' => count($folders), 'without_index' => $missing],
        )];
    }
}
