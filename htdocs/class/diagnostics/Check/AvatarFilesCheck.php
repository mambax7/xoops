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
 * Avatars that are stored in the database but have no file in uploads.
 *
 * XOOPS 2.7.0 to 2.7.5 and the 2.8.0 alphas up to Alpha 3 created avatar file
 * names that were longer than the 30 characters of the column. With MySQL
 * strict mode off the name was cut, so the saved name points to no file. Such
 * an entry has to be deleted under System > Avatars and the image uploaded
 * again. Reports counts only, never a file name.
 */
final class AvatarFilesCheck implements Check
{
    /** Length of avatar.avatar_file: a missing file with a name this long was cut off. */
    public const COLUMN_LENGTH = 30;

    private const MAX_ROWS = 5000;

    public function id(): string
    {
        return 'storage.avatar_files';
    }

    public function run(Context $context): array
    {
        $prefix = $context->db->tablePrefix();
        if ($prefix === '' || preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        $rows = $context->db->rows('SELECT avatar_file FROM ' . $prefix . 'avatar ORDER BY avatar_id DESC LIMIT ' . (self::MAX_ROWS + 1));
        if ($rows === null) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'database_unavailable'])];
        }
        // A folder that cannot be seen (missing, no rights, storage not mounted) says
        // nothing about the files in it. Do not advise to delete avatars then.
        $uploads = $context->rootPath . '/uploads';
        if (!$context->files->isDir($uploads)) {
            return [new Finding($this->id(), Severity::Unknown, null, ['reason' => 'file_not_found'])];
        }
        $checked = 0;
        $missing = 0;
        $cutOff  = 0;
        foreach (array_slice($rows, 0, self::MAX_ROWS) as $row) {
            $file = (string) ($row[0] ?? '');
            // The bundled blank avatar and anything that leads out of uploads are skipped.
            if ($file === '' || $file === 'blank.gif' || preg_match('~[\x00:]|^[/\\\\]|(^|[/\\\\])\.\.([/\\\\]|$)~', $file) === 1) {
                continue;
            }
            ++$checked;
            if (!$context->files->isFile($uploads . '/' . $file)) {
                ++$missing;
                if (strlen($file) >= self::COLUMN_LENGTH) {
                    ++$cutOff;
                }
            }
        }
        $evidence = ['checked' => $checked, 'missing' => $missing, 'cut_off' => $cutOff, 'complete' => count($rows) <= self::MAX_ROWS];
        if ($missing > 0) {
            return [new Finding(
                $this->id(),
                Severity::Warning,
                null,
                $evidence,
                [],
                new Recommendation('/modules/system/admin.php?fct=avatars'),
            )];
        }

        return [new Finding($this->id(), Severity::Passed, null, $evidence)];
    }
}
