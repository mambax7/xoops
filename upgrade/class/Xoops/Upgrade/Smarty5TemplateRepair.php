<?php
/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

namespace Xoops\Upgrade;

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use SplFileInfo;

/**
 * XOOPS Upgrade Smarty5TemplateRepair
 *
 * Applies ONLY the repairs that give the same page as before:
 *   1. Block inheritance shorthand `<{block_parent}>`, `<{parent}>` / `<{block_child}>`, `<{child}>`
 *      -> the canonical `<{$smarty.block.parent}>` / `<{$smarty.block.child}>`
 *      (valid in Smarty 3/4/5; the `.txc` `$xoopsTpl` form is wrong — that is a
 *      PHP variable, not a template special var — see smarty-claude.md §5).
 *   2. `date_format` strftime `%` codes -> `date()` codes, but ONLY when every
 *      token is in {@see Smarty5TemplateChecks::DATE_FORMAT_MAP}. A format with
 *      any locale-sensitive/unmapped token is left untouched (reported for manual
 *      review by {@see Smarty5TemplateChecks}). `%M` (minutes) -> `i`, not `M`.
 *
 * It also rewrites the security token and the block tag of old XOOPS themes (php_token, xoops_block).
 * It NEVER touches the report-only rules (any other `<{php}>`, `{insert}`, `{make_nocache}`,
 * native modifiers, …). Templates are user-customised, so every modified file is
 * first backed up to `<file>.preflight-bak` (written once, preserving the pristine
 * original across repeated repair runs).
 *
 * @category  Xoops\Upgrade
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class Smarty5TemplateRepair extends ScannerProcess
{
    /** @var string[] simple search patterns (block inheritance) */
    protected $patterns = [];

    /** @var string[] replacement strings paired with $patterns */
    protected $replacements = [];

    /** @var Smarty5RepairOutput */
    private $output;

    /**
     * @param Smarty5RepairOutput $output
     */
    public function __construct(Smarty5RepairOutput $output)
    {
        $this->output = $output;
        $this->loadPatterns();
    }

    protected function loadPatterns()
    {
        // Forward-compatible block inheritance. The replacement contains `$smarty`,
        // which preg_replace leaves literal ($s is not a backreference).
        $this->patterns[]     = Smarty5TemplateChecks::rules()['block_parent']['pattern'];
        $this->replacements[] = '<{$smarty.block.parent}>';

        $this->patterns[]     = Smarty5TemplateChecks::rules()['block_child']['pattern'];
        $this->replacements[] = '<{$smarty.block.child}>';

        $this->patterns[]     = Smarty5TemplateChecks::rules()['php_token']['pattern'];
        $this->replacements[] = '<{securityToken}>';

        $this->patterns[]     = Smarty5TemplateChecks::rules()['xoops_block']['pattern'];
        $this->replacements[] = '<{xoBlock';
    }

    /**
     * Rewrite date_format strftime `%` codes to date() codes — mapped tokens only.
     *
     * A format string containing any token NOT in the map (locale-sensitive
     * `%A`/`%B`/`%j`/…) is returned unchanged so it is left for manual review.
     *
     * @param string $content file contents
     * @param int    &$count  incremented per date_format occurrence rewritten
     *
     * @return string updated content
     */
    public function fixDateFormat(string $content, int &$count): string
    {
        $map = Smarty5TemplateChecks::DATE_FORMAT_MAP;

        $result = preg_replace_callback(
            '/(\|\s*date_format\s*:\s*)([\'"])([^\'"]*%[^\'"]*)\2/',
            static function (array $m) use ($map, &$count): string {
                // Leave untouched when any token is not safely mappable.
                if (Smarty5TemplateChecks::UNMAPPED_TOKEN_PATTERN
                    && preg_match(Smarty5TemplateChecks::UNMAPPED_TOKEN_PATTERN, $m[3])
                ) {
                    return $m[0];
                }
                $count++;

                return $m[1] . $m[2] . strtr($m[3], $map) . $m[2];
            },
            $content
        );

        return null === $result ? $content : $result;
    }

    /**
     * Apply all forward-compatible rewrites to $content, skipping Smarty comment
     * regions (`<{* … *}>`) and literal text, which are preserved verbatim.
     *
     * @param string $filename relative file name (for warnings)
     * @param string $content  full file contents
     * @param int    &$count   incremented per rewrite applied
     *
     * @return string updated content
     */
    private function repairOutsideComments(string $filename, string $content, int &$count): string
    {
        // Capturing split keeps the comment delimiters in the result: even indexes
        // are code segments (transform), odd indexes are comments (keep as-is).
        $parts = preg_split('/(' . substr(Smarty5TemplateChecks::COMMENT_PATTERN, 1, -2) . ')/s', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (false === $parts) {
            $parts = [$content];
        }

        $rebuilt = '';
        foreach ($parts as $i => $part) {
            if (1 === $i % 2) {        // a captured comment — leave untouched
                $rebuilt .= $part;
                continue;
            }
            $rebuilt .= $this->repairSegment($filename, $part, $count);
        }

        return $rebuilt;
    }

    /**
     * Apply the block-inheritance and date_format rewrites to a single code segment.
     *
     * @param string $filename relative file name (for warnings)
     * @param string $segment  a non-comment portion of the file
     * @param int    &$count   incremented per rewrite applied
     *
     * @return string updated segment
     */
    private function repairSegment(string $filename, string $segment, int &$count): string
    {
        $blockCount = 0;
        $updated    = preg_replace($this->patterns, $this->replacements, $segment, -1, $blockCount);
        if (null === $updated) {
            trigger_error(sprintf('NULL return processing: %s', $filename), E_USER_WARNING);
            $updated = $segment;
        }
        $count += $blockCount;

        $updated = $this->fixDateFormat($updated, $count);

        return $updated;
    }

    /**
     * @param SplFileInfo $fileInfo
     *
     * @return void
     */
    public function inspectFile(SplFileInfo $fileInfo)
    {
        $output = $this->output;
        if (false === $fileInfo->isWritable()) {
            return;
        }

        $filename = self::relativeToRoot($fileInfo->getPathname());

        $length = $fileInfo->getSize();
        if ($length <= 0) {
            return;
        }
        $file     = $fileInfo->openFile('r+');
        $original = $file->fread($length);

        // Apply rewrites only OUTSIDE Smarty comments, so a commented-out tag is
        // left verbatim — consistent with Smarty5TemplateChecks, which ignores
        // commented tags too (otherwise repair would touch a file checks calls clean).
        $count   = 0;
        $updated = $this->repairOutsideComments($filename, $original, $count);

        if (0 === $count) {
            return;
        }

        // Back up the pristine original once before the first overwrite, and abort
        // the repair if the backup cannot be written — never overwrite a file we
        // could not preserve.
        $pathname   = $fileInfo->getPathname();
        $backupName = self::writeBackup($pathname, $original);
        if ('' === $backupName) {
            trigger_error(sprintf('Skipping repair, backup failed: %s', $filename), E_USER_WARNING);

            return;
        }

        // Staged write, then rename: a failed or short write leaves the original
        // template untouched (see ScannerProcess::replaceContents()).
        unset($file); // release the read handle so rename can replace the original (Windows)
        if (!self::replaceContents($pathname, $filename, $updated)) {
            return;
        }

        $output->outputIssue($output->makeOutputIssue($filename, $count, $backupName));
    }
}
