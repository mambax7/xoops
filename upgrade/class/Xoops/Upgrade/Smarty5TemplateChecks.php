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
 * XOOPS Upgrade Smarty5TemplateChecks
 *
 * Report-only scanner that finds what Smarty 5 refuses in existing
 * templates. It is the Smarty-5 counterpart of {@see Smarty4TemplateChecks} and
 * shares the same ScannerProcess/ScannerOutput contracts so it plugs into the
 * existing preflight ScannerWalker.
 *
 * Every rule lives in a single registry ({@see self::rules()}) carrying its
 * severity tier, whether it is forward-compatible (auto-fixable by
 * {@see Smarty5TemplateRepair}), and the XOOPS-delimiter (`<{ }>`) pattern that
 * detects it. The repair class consumes the same registry, so checks, repair,
 * and the upgrade patch's verify task never drift apart.
 *
 * XOOPS 2.8 runs on Smarty 5, and each rule is tested against it
 * (tests/unit/htdocs/class/smarty5/UpgradeRulesTest.php):
 *  - stops : Smarty 5 refuses the template, and the page that uses it does not open.
 *  - later : works, but PHP or Smarty will remove it one day.
 *
 * @category  Xoops\Upgrade
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class Smarty5TemplateChecks extends ScannerProcess
{
    /** Severity tiers (see class docblock). */
    public const TIER_STOPS = 'stops';
    public const TIER_LATER = 'later';

    /** Per-issue disposition — how the preflight/patch should treat a match. */
    public const FIX_AUTO   = 'autofix';   // the repair rewrites it
    public const FIX_MANUAL = 'manual';    // somebody has to change the template
    public const FIX_BLOCK  = 'blocker';   // PHP code in a template (gates the upgrade)
    public const FIX_WARN   = 'warn';      // works, can wait

    /**
     * strftime -> date() token map for the auto-fixable date_format rule.
     *
     * `%M` (strftime minutes) maps to `i`, NOT `M` (date month name) — the classic
     * gotcha. Locale-sensitive tokens (`%A %B %j %U` …) are deliberately absent: a
     * format containing any unmapped token is left for manual review, never rewritten.
     *
     * @var array<string,string>
     */
    public const DATE_FORMAT_MAP = [
        '%Y' => 'Y', '%y' => 'y', '%m' => 'm', '%d' => 'd', '%e' => 'j',
        '%H' => 'H', '%M' => 'i', '%S' => 's', '%p' => 'A', '%%' => '%',
    ];

    /** PHP functions that Smarty 5 refuses in the templates of XOOPS (a part of a pattern). */
    public const REFUSED_FUNCTIONS = 'reset|end|current|key|next|prev|array_shift|array_pop|print_r|var_dump|constant|defined';

    /**
     * Detects a `%` token NOT covered by DATE_FORMAT_MAP, e.g. `%A`, `%B`, `%j`.
     * Used to decide whether a date_format match is auto-fixable or manual.
     */
    public const UNMAPPED_TOKEN_PATTERN = '/%(?![YymdeHMSp%])/';

    /**
     * Matches a Smarty comment block `<{* … *}>` and the text between
     * `<{literal}>` and `<{/literal}>` (non-greedy, spans lines).
     *
     * Smarty comments are stripped at compile time and never executed, so any
     * tag inside one (e.g. a commented-out `<{php}>`) is NOT a real issue. The
     * scanner blanks these regions before matching to avoid false positives.
     */
    public const COMMENT_PATTERN = '/<\{\*.*?\*\}>|<\{\s*literal\s*\}>.*?<\{\s*\/literal\s*\}>/s';

    /**
     * @var Smarty5ScannerOutput
     */
    private $output;

    /**
     * @param Smarty5ScannerOutput $output
     */
    public function __construct(Smarty5ScannerOutput $output)
    {
        $this->output = $output;
    }

    /**
     * The single rule registry shared by checks, repair, and output.
     *
     * Each entry: tier (TIER_*), autofix (bool — forward-compatible), pattern
     * (XOOPS `<{ }>` delimited regex). Optional: blocker (bool — gates upgrade). The `date_format_strftime` rule is autofix only
     * when every `%` token is mapped; that decision is made per-match below.
     *
     * @return array<string, array{tier:string, autofix:bool, pattern:string, blocker?:bool}>
     */
    public static function rules(): array
    {
        return [
            // --- The repair rewrites these (Smarty5TemplateRepair) ---
            'block_parent' => [
                'tier' => self::TIER_STOPS, 'autofix' => true,
                'pattern' => '/<\{\s*(?:block_)?parent\s*\}>/',
            ],
            'block_child' => [
                'tier' => self::TIER_STOPS, 'autofix' => true,
                'pattern' => '/<\{\s*(?:block_)?child\s*\}>/',
            ],
            // The line with the security token in the notification template of XOOPS 2.5. Many themes
            // have a copy of it. The repair writes <{securityToken}>, as the core has it now. A line with
            // more attributes, such as form="...", would lose them, so it stays with php_tag.
            'php_token' => [
                'tier' => self::TIER_STOPS, 'autofix' => true,
                'pattern' => '~<input\s+type="hidden"\s+name="XOOPS_TOKEN_REQUEST"\s+value="<\{\s*php\s*\}>\s*echo\s+\$GLOBALS\[[\'"]xoopsSecurity[\'"]\]->createToken\(\)\s*;?\s*<\{\s*/\s*php\s*\}>"\s*/?>~i',
            ],
            // <{block id=7}> of XOOPS, called <{xoBlock id=7}> since Smarty has its own {block name=...}.
            'xoops_block' => [
                'tier' => self::TIER_STOPS, 'autofix' => true,
                'pattern' => '/<\{\s*block(?!\s*["\'])(?=\s[^}]*\bid\s*=)(?![^}]*\bname\s*=)/',
            ],
            // date_format strftime "%…" — auto-fix only when all tokens are mapped.
            // Group 1 = quote char, group 2 = the format string (used to classify).
            'date_format_strftime' => [
                'tier' => self::TIER_LATER, 'autofix' => true,
                'pattern' => '/\|\s*date_format\s*:\s*([\'"])([^\'"]*%[^\'"]*)\1/',
            ],

            // --- PHP code in a template: it needs a new place before the upgrade ---
            'php_tag' => [
                'tier' => self::TIER_STOPS, 'autofix' => false, 'blocker' => true,
                'pattern' => '/<\{\s*\/?\s*php\s*\}>|<\{\s*include_php\b[^}]*\}>/',
            ],

            // --- Somebody has to change the template ---
            'insert' => [
                'tier' => self::TIER_STOPS, 'autofix' => false,
                'pattern' => '/<\{\s*insert\b[^}]*\}>/',
            ],
            'make_nocache' => [
                'tier' => self::TIER_STOPS, 'autofix' => false,
                'pattern' => '/<\{\s*make_nocache\b[^}]*\}>/',
            ],
            'config_load_scope' => [
                'tier' => self::TIER_STOPS, 'autofix' => false,
                'pattern' => '/<\{\s*config_load\b[^}]*\bscope\s*=/',
            ],
            // PHP functions that XoopsTpl does not offer to templates: see
            // htdocs/class/smarty5/XoopsPhpFunctionsExtension.php for those that work.
            // Both forms count: <{$list|reset}> and <{if reset($list)}>. Quoted text does not.
            'native_modifier' => [
                'tier' => self::TIER_STOPS, 'autofix' => false,
                'pattern' => '/<\{(?!\*)(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^}"\'])*?(?:(?<!\|)\|\s*@?(?:' . self::REFUSED_FUNCTIONS . ')\b(?!\s*\()|(?<![\w$>:.-])(?:' . self::REFUSED_FUNCTIONS . ')\s*\()[^}]*\}>/',
            ],
        ];
    }

    /**
     * Classify a date_format format string as auto-fixable or manual.
     *
     * @param string $format the quoted format body (without surrounding quotes)
     *
     * @return bool true when every `%` token is mapped (safe to rewrite)
     */
    public static function dateFormatIsAutoFixable(string $format): bool
    {
        return 0 === preg_match(self::UNMAPPED_TOKEN_PATTERN, $format);
    }

    /**
     * @param SplFileInfo $fileInfo
     *
     * @return void
     */
    public function inspectFile(SplFileInfo $fileInfo)
    {
        $output   = $this->output;
        $writable = null; // asked for a report only: on Windows this is slow
        $length   = $fileInfo->getSize();
        if ($length <= 0) {
            return;
        }
        $file     = $fileInfo->openFile();
        $contents = $file->fread($length);
        $relative = self::relativeToRoot($fileInfo->getPathname());

        // Blank out Smarty comments so commented-out tags (a commented <{php}>,
        // for example) are not reported. Replaced with an empty comment rather than ''
        // so removing a comment cannot splice adjacent text into a spurious tag, and no rule
        // matches across it: the repair does not do so either.
        $contents = preg_replace(self::COMMENT_PATTERN, '<{**}>', $contents) ?? $contents;

        foreach (self::rules() as $ruleId => $rule) {
            $found = preg_match_all($rule['pattern'], $contents, $matches, PREG_PATTERN_ORDER);
            if (0 === (int) $found) {
                continue;
            }

            $count = (int) $found;
            for ($i = 0; $i < $count; $i++) {
                $match = $matches[0][$i] ?? null;
                if (null === $match) {
                    continue;
                }

                $disposition = $this->disposition($ruleId, $rule, $matches[2][$i] ?? '');

                $output->outputIssue(
                    $output->makeOutputIssue($ruleId, $relative, $match, $writable ??= $fileInfo->isWritable(), $rule['tier'], $disposition)
                );
            }
            unset($matches);
            if ('php_token' === $ruleId) {
                // Repaired as a whole, so its <{php}> is no finding of its own.
                $contents = preg_replace($rule['pattern'], '', $contents) ?? $contents;
            }
        }
    }

    /**
     * Resolve the disposition for a single match.
     *
     * @param string                                                          $ruleId    rule identifier
     * @param array{tier:string, autofix:bool, pattern:string, blocker?:bool}         $rule     registry entry
     * @param string                                                          $dateBody  date_format body (rule-specific)
     *
     * @return string one of the FIX_* constants
     */
    private function disposition(string $ruleId, array $rule, string $dateBody): string
    {
        if (!empty($rule['blocker'])) {
            return self::FIX_BLOCK;
        }
        if ('date_format_strftime' === $ruleId) {
            return self::dateFormatIsAutoFixable($dateBody) ? self::FIX_AUTO : self::FIX_WARN;
        }
        if (!empty($rule['autofix'])) {
            return self::FIX_AUTO;
        }

        return self::FIX_MANUAL;
    }
}
