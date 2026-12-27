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

use ArrayObject;

/**
 * XOOPS Upgrade Smarty5ScannerOutput
 *
 * Severity-aware output for the Smarty 4 -> 5 readiness scan. In addition to the
 * HTML report (paralleling {@see Smarty4ScannerOutput}) it exposes machine-readable
 * tallies that the `upd_2.7.0-to-2.7.1` patch and the preflight blocker gate consume:
 *   - countAutoFixable() : forward-compatible issues still pending repair
 *   - countBlockers()    : Smarty-4 blockers (`<{php}>`/`<{include_php}>`)
 *   - getBlockerFiles()  : relative paths of files carrying a blocker
 *   - getReportOnlyIssues(): the manual-rework items (insert, make_nocache, …)
 *
 * All dynamic values are HTML-escaped before rendering — the report is echoed
 * directly into the upgrader page.
 *
 * @category  Xoops\Upgrade
 * @package   Xoops
 * @author    XOOPS Development Team
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class Smarty5ScannerOutput extends ScannerOutput
{
    /** @var string accumulated HTML output */
    protected $content = '';

    /** @var ArrayObject<string,int> per-key counts (per-rule + aggregate keys) */
    protected $counts;

    /** @var string the rows of the list, in the order of the scan */
    private string $rows = '';

    /** @var array<string, array{stops:int, later:int, repair:int}> the findings of each theme and module */
    private array $places = [];

    /** @var string[] relative paths of files that contain PHP code */
    protected array $blockerFiles = [];

    /** @var array<int, array{rule:string, file:string, match:string, tier:string}> manual-rework issues */
    protected array $reportOnly = [];

    public function __construct()
    {
        $this->content = '';
        $this->counts  = new ArrayObject([]);
    }

    /**
     * Increment a count bucket by one.
     *
     * Aggregate keys: 'checked' (added by ScannerWalker), 'notwritable',
     * 'autofixable', 'blockers', plus one bucket per rule id.
     *
     * @param string $key
     *
     * @return void
     */
    public function addToCount($key)
    {
        $count = $this->counts->offsetExists($key) ? (int) $this->counts->offsetGet($key) : 0;
        $this->counts->offsetSet($key, $count + 1);
    }

    /**
     * Read a count bucket.
     *
     * @param string $key
     *
     * @return int
     */
    public function getCount($key)
    {
        return $this->counts->offsetExists($key) ? (int) $this->counts->offsetGet($key) : 0;
    }

    /**
     * What the repair can still do (block inheritance and date formats).
     *
     * Drives check_smartytemplates() in the upgrade patch — when this is zero the
     * preflight repair has been run (or there was nothing to do).
     *
     * @return int
     */
    public function countAutoFixable(): int
    {
        return $this->getCount('autofixable');
    }

    /**
     * PHP code in templates (`<{php}>` / `<{include_php}>`).
     *
     * @return int
     */
    public function countBlockers(): int
    {
        return $this->getCount('blockers');
    }

    /**
     * Relative paths of files carrying at least one blocker (deduplicated).
     *
     * @return string[]
     */
    public function getBlockerFiles(): array
    {
        return array_values(array_unique($this->blockerFiles));
    }

    /**
     * The manual-rework issues (everything that is neither auto-fixable nor a clean file).
     *
     * @return array<int, array{rule:string, file:string, match:string, tier:string}>
     */
    public function getReportOnlyIssues(): array
    {
        return $this->reportOnly;
    }

    /**
     * @return string recorded HTML output
     */
    public function outputFetch()
    {
        return $this->content;
    }

    /**
     * @param string $item
     *
     * @return void
     */
    public function outputAppend($item)
    {
        $this->content .= $item . "\n";
    }

    public function outputStart()
    {
        $this->outputAppend('<h2>' . _XOOPS_TEMPLATES_TITLE . '</h2>');
    }

    public function outputWrapUp()
    {
        $this->outputAppend('<p>' . $this->esc(sprintf(_XOOPS_TEMPLATES_CHECKED, $this->getCount('checked'))) . '</p>');
        if ([] === $this->places) {
            $this->outputAppend('<div class="alert alert-success">' . $this->esc(_XOOPS_TEMPLATES_ALL_GOOD) . '</div>');

            return;
        }

        // Where it stops first, then by name.
        uksort($this->places, fn (string $a, string $b): int => [$this->places[$b]['stops'], $a] <=> [$this->places[$a]['stops'], $b]);
        $this->outputAppend('<table class="table"><tr><th>' . $this->esc(_XOOPS_TEMPLATES_WHERE) . '</th><th>'
            . $this->esc(_XOOPS_TEMPLATES_STOPS) . '</th><th>' . $this->esc(_XOOPS_TEMPLATES_LATER) . '</th><th>'
            . $this->esc(_XOOPS_TEMPLATES_REPAIRABLE) . '</th></tr>');
        foreach ($this->places as $place => $numbers) {
            $this->outputAppend('<tr class="table-' . ($numbers['stops'] > 0 ? 'danger' : 'light') . '"><td>' . $this->esc($place)
                . '</td><td>' . $numbers['stops'] . '</td><td>' . $numbers['later'] . '</td><td>' . $numbers['repair'] . '</td></tr>');
        }
        $this->outputAppend('</table>');

        $this->outputAppend('<table class="table"><tr><th>' . $this->esc(_XOOPS_TEMPLATES_WHAT) . '</th><th>'
            . $this->esc(_XOOPS_SMARTY5_SCANNER_MATCH) . '</th><th>' . $this->esc(_XOOPS_SMARTY5_SCANNER_FILE) . '</th><th>'
            . $this->esc(_XOOPS_TEMPLATES_TODO) . '</th></tr>');
        $this->outputAppend($this->rows . '</table>');
    }

    /**
     * The theme or module that a template belongs to.
     *
     * @param string $file path relative to the site root, such as /modules/news/templates/x.tpl
     *
     * @return string its name for the reader; the folder itself for any other file
     */
    private static function placeOf(string $file): string
    {
        $parts = explode('/', trim($file, '/'));

        return match ($parts[0]) {
            'themes'  => sprintf(_XOOPS_TEMPLATES_THEME, $parts[1] ?? ''),
            'modules' => sprintf(_XOOPS_TEMPLATES_MODULE, $parts[1] ?? ''),
            default   => $parts[0],
        };
    }

    /**
     * What the reader can do about a finding.
     *
     * @param string $rule        rule id
     * @param string $disposition one of the FIX_* constants
     *
     * @return string already-localised text
     */
    private static function todo(string $rule, string $disposition): string
    {
        if (Smarty5TemplateChecks::FIX_AUTO === $disposition) {
            return _XOOPS_TEMPLATES_REPAIRABLE_HELP;
        }

        return match ($rule) {
            'php_tag'              => _XOOPS_TEMPLATES_TODO_PHP,
            'insert'               => _XOOPS_TEMPLATES_TODO_INSERT,
            'make_nocache'         => _XOOPS_TEMPLATES_TODO_NOCACHE,
            'config_load_scope'    => _XOOPS_TEMPLATES_TODO_SCOPE,
            'native_modifier'      => _XOOPS_TEMPLATES_TODO_FUNCTION,
            'date_format_strftime' => _XOOPS_TEMPLATES_TODO_DATE,
            default                => '',
        };
    }

    /**
     * @param ArrayObject $args keys: rule, file, match, writable, tier, disposition
     */
    public function outputIssue(ArrayObject $args)
    {
        $rule        = (string) ($args['rule'] ?? '');
        $file        = (string) ($args['file'] ?? '');
        $match       = (string) ($args['match'] ?? '');
        $writable    = (bool) ($args['writable'] ?? false);
        $tier        = (string) ($args['tier'] ?? '');
        $disposition = (string) ($args['disposition'] ?? Smarty5TemplateChecks::FIX_MANUAL);

        $this->addToCount($rule);
        if (!$writable) {
            $this->addToCount('notwritable');
        }

        if (Smarty5TemplateChecks::FIX_AUTO === $disposition) {
            $this->addToCount('autofixable');
        } else {
            // The patch 2.7.0 to 2.7.1 writes these into its log.
            $this->reportOnly[] = ['rule' => $rule, 'file' => $file, 'match' => $match, 'tier' => $tier];
        }
        if (Smarty5TemplateChecks::FIX_BLOCK === $disposition) {
            $this->addToCount('blockers');
            $this->blockerFiles[] = $file;
        }

        $stops = Smarty5TemplateChecks::TIER_LATER !== $tier;
        $place = self::placeOf($file);
        $this->places[$place] ??= ['stops' => 0, 'later' => 0, 'repair' => 0];
        ++$this->places[$place][$stops ? 'stops' : 'later'];

        $todo = self::todo($rule, $disposition);
        if (Smarty5TemplateChecks::FIX_AUTO === $disposition) {
            if ($writable) {
                ++$this->places[$place]['repair'];
            } else {
                $todo = _XOOPS_SMARTY5_SCANNER_NOT_WRITABLE;
            }
        }

        $this->rows .= '<tr class="table-' . ($stops ? 'danger' : 'light') . '">'
            . '<td>' . $this->esc($stops ? _XOOPS_TEMPLATES_STOPS : _XOOPS_TEMPLATES_LATER) . '</td>'
            . '<td><code>' . $this->esc($match) . '</code></td>'
            . '<td>' . $this->esc($file) . '</td>'
            . '<td>' . $this->esc($todo) . "</td></tr>\n";
    }

    /**
     * Build an issue argument bag.
     *
     * @param string $rule        rule id
     * @param string $file        relative file path
     * @param string $match       matched text
     * @param bool   $writable    whether the file is writable
     * @param string $tier        severity tier (TIER_*)
     * @param string $disposition disposition (FIX_*)
     *
     * @return ArrayObject
     */
    public function makeOutputIssue($rule, $file, $match, $writable, $tier = '', $disposition = Smarty5TemplateChecks::FIX_MANUAL)
    {
        return new ArrayObject([
            'rule'        => $rule,
            'file'        => $file,
            'match'       => $match,
            'writable'    => $writable,
            'tier'        => $tier,
            'disposition' => $disposition,
        ]);
    }

    /**
     * HTML-escape a value for safe rendering in the report.
     *
     * @param string $value
     *
     * @return string
     */
    private function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
