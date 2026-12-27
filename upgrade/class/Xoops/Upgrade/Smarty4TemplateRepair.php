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
 * XOOPS Upgrade Smarty4TemplateRepair
 *
 * Scanner process to look for and repair BC issues in existing templates when used with Smarty4
 *
 * @category  Xoops\Upgrade
 * @package   Xoops
 * @author    Richard Griffith <richard@geekwright.com>
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class Smarty4TemplateRepair extends ScannerProcess
{
    /**
     * @var array regex patterns
     */
    protected $patterns = [];

    /**
     * @var array replacement patterns
     */
    protected $replacements = [];

    /**
     * @var ScannerOutput
     */
    private $output;

    /**
     * @param ScannerOutput $output
     */
    public function __construct(ScannerOutput $output)
    {
        $this->output = $output;
        $this->loadPatterns();
    }

    protected function loadPatterns()
    {
        $this->patterns[] = '/(<{includeq[[:space:]]+)/';
        $this->replacements[] = '<{include ';

        $this->patterns[] = '/(<{foreachq[[:space:]]+)/';
        $this->replacements[] = '<{foreach ';

        // Undo earlier runs of this repair. A quoted argument holding }> was
        // quoted across the following tags (with any text between them):
        // <{xoAppUrl '/}> <{$dir}><{$file' }> becomes <{xoAppUrl '/'}> <{$dir}><{$file }>
        // A $variable first argument gets its quotes removed instead.
        // A Smarty variable name may start with digits ($5foo); $5 alone is text.
        $this->patterns[] = '/(<{xo[a-zA-Z\d]*\s+)([\'"])(\$\d*[a-zA-Z_][^\'"{}]*)((?:}>[^\'"{}]*<{[^\'"{}]*)+)\2(\s*}>)/';
        $this->replacements[] = '$1$3$4$5';
        $this->patterns[] = '/(<{xo[a-zA-Z\d]*\s+)([\'"])((?!\$\d*[a-zA-Z_])[^\'"{}][^\'"{}]*)((?:}>[^\'"{}]*<{[^\'"{}]*)+)\2(\s*}>)/';
        $this->replacements[] = '$1$2$3$2$4$5';
        // An empty first argument had nothing to quote; drop both quotes:
        // <{xoAppUrl '}><{$x'}> becomes <{xoAppUrl }><{$x}>
        $this->patterns[] = '/(<{xo[a-zA-Z\d]*\s+)([\'"])((?:}>[^\'"{}]*<{[^\'"{}]*)+)\2(\s*}>)/';
        $this->replacements[] = '$1$3$4';
        // ...and a variable it quoted into literal text, with any modifiers or
        // index, and the trailing space the attribute patterns could keep:
        // <{xoAppUrl '$x|escape '}> becomes <{xoAppUrl $x|escape}>
        $this->patterns[] = '/(<{xo[a-zA-Z\d]*\b(?:[^}>\'"]|\'[^\'}]*\'|"[^"}]*")*\s)\'(\$\d*[a-zA-Z_][^\s\'"={}]*)\s*\'(\s*}>)/';
        $this->replacements[] = '$1$2$3';
        // Double quotes were written only inside a single-quoted attribute:
        // '<{xoAppUrl $item.file}>' became '<{xoAppUrl "$item.file"}>'. Anywhere
        // else "$theme.css" is $theme followed by the text .css, so keep it.
        $this->patterns[] = '/((?<=\')<{xo[a-zA-Z\d]*\b(?:[^}>\'"]|\'[^\'}]*\'|"[^"}]*")*\s)"(\$\d*[a-zA-Z_][^\s\'"={}]*)\s*"(\s*}>)/';
        $this->replacements[] = '$1$2$3';

        // The argument classes below exclude { } > so a match ends at the
        // first closing }>, not at the end of a directly following tag.
        // A tag whose argument holds a $variable is left alone: quoting it
        // would turn the variable into literal text.

        // For double quotes
        $this->patterns[] = '/("<{xo[a-zA-Z\d]*\b(?![^}>]*\$)[^}>]*?)\s*([^\s\'"}=][^\'"}=]*(?:=[^\'"}=]*)*)\s?}>/';
        $this->replacements[] = "$1 '$2'}>";

        // For single quotes
        $this->patterns[] = "/(\'<{xo[a-zA-Z\d]*\b(?![^}>]*\\$)[^}>]*?)\s*([^\s\'\"=}{>][^\'\"=}{>]*(?:=[^\'\"=}{>]*)*)\s?}>/";
        $this->replacements[] = '$1 "$2"}>';

        // For no surrounding quotes; a $variable argument is left unquoted
        $this->patterns[] = '/(<{xo[a-zA-Z\d]*\b[^}>]*?)\s+([^\s\'\"=}{>$]+)(\s*}>)/';
        $this->replacements[] = '$1 \'$2\'$3';
    }

    /**
     * @param SplFileInfo $fileInfo
     * @return void
     */
    public function inspectFile(SplFileInfo $fileInfo)
    {
        $output = $this->output;
        if (false === $fileInfo->isWritable()) {
            return;
        }

        /** get and sanitize $filename used for error messages */
        $filename = self::relativeToRoot($fileInfo->getPathname());

        // Resolve a link once, so the read and the replacement below work on the
        // same file. A path that does not resolve is read as given and fails there.
        $pathname = realpath($fileInfo->getPathname()) ?: $fileInfo->getPathname();
        $lines    = self::readContents($pathname, $filename);
        if (false === $lines || '' === $lines) {
            return; // unreadable (already reported), or empty: nothing to repair
        }

        $count = 0;
        $updatedLines = preg_replace(
            $this->patterns,
            $this->replacements,
            $lines,
            -1,
            $count,
        );
        if ($updatedLines === null) {
            trigger_error(sprintf('NULL return processing: %s', $filename), E_USER_WARNING);
            $updatedLines = $lines;
        }

        // Rewrite if changes were made. A write that fails leaves the original
        // template as it was, and the file is not reported as repaired.
        if ($count === 0) {
            return;
        }
        if ('' === self::writeBackup($fileInfo->getPathname(), $lines)) {
            trigger_error(sprintf('Skipping repair, backup failed: %s', $filename), E_USER_WARNING);

            return;
        }
        if (self::replaceContents($pathname, $filename, $updatedLines)) {
            $output->outputIssue($output->makeOutputIssue($filename, $count));
        }
    }
}
