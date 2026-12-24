<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Render;

use Xoops\Diagnostics\Finding;
use Xoops\Diagnostics\Format\Change;
use Xoops\Diagnostics\Messages;
use Xoops\Diagnostics\Check\LibraryVersionCheck;
use Xoops\Diagnostics\Overview;
use Xoops\Diagnostics\Severity;
use Xoops\Diagnostics\Snapshot;
use Xoops\Diagnostics\Text;

/**
 * The administrator's on-screen report. Unlike the exports it may show
 * admin-only evidence such as paths, each marked as not exported.
 *
 * It brings its own small design system (the "xs-" classes) so it looks the
 * same in every admin theme, in light and in dark mode, and does not inherit
 * a theme's table styling.
 */
final class HtmlRenderer
{
    private const LABELS = [
        'title'           => 'System overview',
        'intro'           => 'A read-only report. Nothing on this page changes a setting or contacts another server.',
        'copy_report'     => 'Copy report',
        'run_again'       => 'Run again',
        'critical'        => 'Critical',
        'warning'         => 'Warning',
        'warnings'        => 'Warnings',
        'unknown'         => 'Unknown',
        'passed'          => 'Passed',
        'not_applicable'  => 'Not applicable',
        'tab_overview'    => 'Overview',
        'tab_findings'    => 'Findings',
        'tab_environment' => 'Environment',
        'tab_modules'     => 'Modules',
        'tab_share'       => 'Share',
        'tab_compare'     => 'Compare',
        'attention'       => 'Needs attention',
        'all_clear'       => 'Nothing needs attention.',
        'more'            => 'more in Findings',
        'why'             => 'Why it matters',
        'open'            => 'Open',
        'not_exported'    => 'on screen only, not exported',
        'fix'             => 'Open the setting',
        'show_passed'     => 'Passed checks',
        'module'          => 'Module',
        'installed'       => 'Installed',
        'files'           => 'Files',
        'status'          => 'Status',
        'requires'        => 'Declared minimums',
        'up_to_date'      => 'Up to date',
        'update_pending'  => 'Update pending',
        'inactive'        => 'Inactive',
        'unreadable'      => 'Cannot be read',
        'libraries'       => 'Libraries',
        'library'         => 'Package',
        'expected'        => 'Expected',
        'matches'         => 'Matches',
        'mismatch'        => 'Does not match',
        'not_compared'    => 'Not compared',
        'share_intro'     => 'The boxes show exactly what will be copied or downloaded. Paths, host names, the database name and prefix, and user data are never included.',
        'copy'            => 'Copy',
        'copied'          => 'Copied',
        'download'        => 'Download JSON',
        'for_github'      => 'For GitHub (Markdown)',
        'for_forum'       => 'For the XOOPS forum (BBCode)',
        'json'            => 'JSON',
        'compare'         => 'Compare with an earlier snapshot',
        'compare_intro'   => 'Paste a JSON snapshot you saved earlier. It is compared with the current state and is not stored.',
        'compare_go'      => 'Compare',
        'no_changes'      => 'No differences found.',
        'what'            => 'What changed',
        'before'          => 'Before',
        'after'           => 'Now',
        'significance'    => 'Significance',
        'high'            => 'High',
        'medium'          => 'Medium',
        'low'             => 'Low',
        'yes'             => 'Yes',
        'no'              => 'No',
        'none'            => 'Not declared',
    ];

    /** Fact ID prefix => card on the Environment tab. */
    private const FACT_GROUPS = [
        'xoops'    => ['XOOPS', 'fa-cube'],
        'smarty'   => ['XOOPS', 'fa-cube'],
        'site'     => ['Site', 'fa-globe'],
        'theme'    => ['Themes', 'fa-palette'],
        'php'      => ['PHP', 'fa-code'],
        'server'   => ['Server', 'fa-server'],
        'os'       => ['Server', 'fa-server'],
        'time'     => ['Server', 'fa-server'],
        'db'       => ['Database', 'fa-database'],
        'storage'  => ['Storage', 'fa-hard-drive'],
        'users'    => ['Users', 'fa-users'],
        'mail'     => ['Mail and sessions', 'fa-envelope'],
        'session'  => ['Mail and sessions', 'fa-envelope'],
        'debug'    => ['Debugging', 'fa-bug'],
        'preloads' => ['Debugging', 'fa-bug'],
    ];

    /** Readable labels where the fact ID alone would read badly. */
    private const FACT_LABELS = [
        'php.sapi'                => 'Server API',
        'php.cli_version'         => 'Version (command line)',
        'php.gd'                  => 'GD library',
        'php.opcache'             => 'OPcache',
        'php.max_input_vars'      => 'Max input variables',
        'php.allow_url_fopen'     => 'allow_url_fopen',
        'php.upload_max_filesize' => 'upload_max_filesize',
        'php.post_max_size'       => 'post_max_size',
        'php.upload_effective_mb' => 'Largest possible upload',
        'os.family'               => 'Operating system',
        'time.php_timezone'       => 'PHP time zone',
        'server.software'         => 'Web server',
        'smarty.version'          => 'Smarty',
        'db.sql_mode'             => 'SQL mode',
        'db.charset'              => 'Character set',
        'db.size_mb'              => 'Size',
        'theme.front'             => 'Site theme',
        'theme.admin'             => 'Admin theme',
        'theme.from_file'         => 'Templates read from theme files',
        'theme.override_files'    => 'Template override files',
        'site.closed'             => 'Site closed',
        'site.registration_open'  => 'Registration open',
        'storage.uploads_mb'      => 'Uploads',
        'storage.uploads_files'   => 'Files in uploads',
        'storage.caches_mb'       => 'Caches',
        'storage.caches_files'    => 'Files in caches',
        'mail.method'             => 'Mail method',
        'session.handler'         => 'Session handler',
        'session.custom_name'     => 'Custom session name',
        'debug.mode'              => 'Debug mode',
        'debug.file'              => 'debug.php',
        'debug.error_screen'      => 'Error screen',
        'preloads.modules'        => 'Modules with preloads',
        'xoops.environment'       => 'Environment',
    ];

    private const TONE = [
        'critical' => 'danger', 'warning' => 'warning', 'passed' => 'success', 'unknown' => 'neutral', 'not_applicable' => 'outline',
        'high' => 'danger', 'medium' => 'warning', 'low' => 'neutral',
    ];

    /** @var array<string, string> */
    private array $labels;

    /**
     * @param array<string, string> $labels translated labels; English is used for any that is missing
     */
    public function __construct(array $labels = [])
    {
        $this->labels = array_merge(self::LABELS, array_intersect_key($labels, self::LABELS));
    }

    /**
     * @param array{json: string, markdown: string, bbcode: string}        $exports
     * @param array{changes?: list<Change>, error?: string, pasted?: string}|null $comparison
     */
    public function render(Snapshot $snapshot, string $siteUrl, array $exports, string $formAction, string $tokenHtml, ?array $comparison = null): string
    {
        $panels = [
            'overview'    => $this->overview($snapshot, $siteUrl),
            'findings'    => $this->findings($snapshot, $siteUrl),
            'environment' => $this->environment($snapshot),
            'modules'     => $this->modules($snapshot) . $this->libraries($snapshot),
            'share'       => $this->share($exports),
            'compare'     => ($comparison !== null ? $this->comparison($comparison) : '')
                . $this->compareForm($formAction, $tokenHtml, $comparison['pasted'] ?? ''),
        ];
        $current = $comparison !== null ? 'compare' : 'overview';

        $html = '<div class="xs">' . $this->style()
            . '<div class="xs-head"><div><div class="xs-title"><i class="fa-solid fa-stethoscope" aria-hidden="true"></i> '
            . $this->e($this->labels['title']) . '</div><div class="xs-muted">' . $this->e($this->labels['intro']) . '</div></div>'
            . '<div class="xs-actions"><button type="button" class="xs-btn" data-xo-copy="xo-snapshot-markdown" data-xo-done="'
            . $this->e($this->labels['copied']) . '"><i class="fa-regular fa-copy" aria-hidden="true"></i> <span>' . $this->e($this->labels['copy_report'])
            . '</span></button><a class="xs-btn" href="' . $this->e($formAction) . '"><i class="fa-solid fa-rotate" aria-hidden="true"></i> '
            . $this->e($this->labels['run_again']) . '</a></div></div>'
            . $this->metrics($snapshot)
            . '<div class="xs-tabs" role="tablist">';
        foreach (array_keys($panels) as $name) {
            $html .= '<button type="button" role="tab" class="xs-tab" data-xo-tab="' . $name . '" aria-selected="'
                . ($name === $current ? 'true' : 'false') . '">' . $this->e($this->labels['tab_' . $name]) . '</button>';
        }
        $html .= '</div>';
        foreach ($panels as $name => $content) {
            // Without JavaScript every panel stays visible, one below the other.
            $html .= '<section class="xs-panel" data-xo-panel="' . $name . '" data-xo-current="'
                . ($name === $current ? '1' : '0') . '">' . $content . '</section>';
        }

        return $html . '</div>' . $this->script();
    }

    private function metrics(Snapshot $snapshot): string
    {
        $summary = $snapshot->summary();
        $cards   = [
            'critical' => ['danger', $this->labels['critical']],
            'warning'  => ['warning', $this->labels['warnings']],
            'unknown'  => ['neutral', $this->labels['unknown']],
            'passed'   => ['success', $this->labels['passed']],
        ];
        if ($summary['not_applicable'] > 0) {
            $cards['not_applicable'] = ['outline', $this->labels['not_applicable']];
        }
        $html = '<div class="xs-metrics">';
        foreach ($cards as $severity => [$tone, $label]) {
            $html .= '<div class="xs-metric xs-tint-' . $tone . ($summary[$severity] === 0 && $tone !== 'success' ? ' xs-metric--zero' : '') . '"><div class="xs-metric__label">'
                . $this->e($label) . '</div><div class="xs-metric__value">' . $summary[$severity] . '</div></div>';
        }

        return $html . '</div>';
    }

    private function overview(Snapshot $snapshot, string $siteUrl): string
    {
        $attention = array_values(array_filter(
            $snapshot->findings,
            static fn (Finding $finding): bool => $finding->severity->needsAttention(),
        ));
        $html = '<div class="xs-card"><div class="xs-card__label">' . $this->e($this->labels['attention']) . '</div>';
        if ($attention === []) {
            $html .= '<div class="xs-row"><span class="xs-pill xs-tint-success"><i class="fa-solid fa-check" aria-hidden="true"></i></span><span class="xs-grow">'
                . $this->e($this->labels['all_clear']) . '</span></div>';
        }
        foreach (array_slice($attention, 0, 6) as $finding) {
            $html .= $this->findingRow($finding, $siteUrl, true);
        }
        if (count($attention) > 6) {
            $html .= '<div class="xs-row xs-muted"><button type="button" class="xs-link" data-xo-tab="findings">' . (count($attention) - 6) . ' '
                . $this->e($this->labels['more']) . ' <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button></div>';
        }
        $html .= '</div><div class="xs-tiles">';
        foreach ((new Overview($snapshot))->tiles() as $tile) {
            $html .= '<div class="xs-card"><div class="xs-card__title"><i class="fa-solid ' . $this->e($tile['icon'])
                . '" aria-hidden="true"></i> <span>' . $this->e($tile['title']) . '</span>';
            if ($tile['route'] !== null) {
                $html .= '<a class="xs-card__open" href="' . $this->e(rtrim($siteUrl, '/') . $tile['route']) . '">' . $this->e($this->labels['open'])
                    . ' <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>';
            }
            $html .= '</div>';
            foreach ($tile['rows'] as [$label, $value, $tone]) {
                $html .= '<div class="xs-kv"><span>' . $this->e($label) . '</span><span'
                    . ($tone !== '' ? ' class="xs-tone-' . $tone . '"' : '') . '>' . $this->e($value) . '</span></div>';
            }
            $html .= '</div>';
        }

        return $html . '</div>';
    }

    /**
     * One finding as a row: result, text, and what can be opened.
     */
    private function findingRow(Finding $finding, string $siteUrl, bool $compact): string
    {
        $severity = $finding->severity->value;
        $subject  = $finding->subject !== null && !str_starts_with($finding->subject, '*')
            ? ' <span class="xs-chip">' . $this->e($finding->subject) . '</span>'
            : '';
        $why   = $finding->severity->needsAttention() ? Messages::localizedWhy($finding->id) : '';
        $route = $finding->severity->needsAttention() ? $finding->recommendation?->adminRoute : null;
        $extra = '';
        foreach ($finding->adminEvidence as $key => $value) {
            $extra .= '<div><code>' . $this->e($key . ': ' . (string) $value) . '</code> <span class="xs-muted">('
                . $this->e($this->labels['not_exported']) . ')</span></div>';
        }
        $side = '';
        if ($route !== null) {
            $side .= '<a class="xs-link" href="' . $this->e(rtrim($siteUrl, '/') . $route) . '">' . $this->e($this->labels['fix'])
                . ' <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>';
        }
        $body = '<div class="xs-finding__text">' . ($compact ? '' : '<strong>' . $this->e(Messages::localizedTitle($finding->id)) . '</strong>' . $subject . '<br>')
            . $this->e(Messages::localized($finding)) . ($compact ? $subject : '') . '</div>';
        if (!$compact) {
            $body .= '<div class="xs-finding__id"><code>' . $this->e($finding->id) . '</code></div>';
        }
        if ($why !== '' || $extra !== '') {
            $body .= '<details class="xs-why"><summary>' . $this->e($this->labels['why']) . '</summary><div>' . $this->e($why) . '</div>' . $extra . '</details>';
        }

        return '<div class="xs-row xs-finding"><span class="xs-pill xs-tint-' . self::TONE[$severity] . '">' . $this->e($this->labels[$severity])
            . '</span><div class="xs-grow">' . $body . '</div>' . ($side !== '' ? '<div class="xs-finding__side">' . $side . '</div>' : '') . '</div>';
    }

    private function findings(Snapshot $snapshot, string $siteUrl): string
    {
        $groups = ['open' => [], 'passed' => [], 'skipped' => []];
        foreach ($snapshot->findings as $finding) {
            $groups[match ($finding->severity) {
                Severity::Passed        => 'passed',
                Severity::NotApplicable => 'skipped',
                default                 => 'open',
            }][] = $finding;
        }
        $list = function (array $findings) use ($siteUrl): string {
            $html = '';
            foreach ($findings as $finding) {
                $html .= $this->findingRow($finding, $siteUrl, false);
            }

            return $html;
        };
        $html = '<div class="xs-card">' . ($groups['open'] === []
            ? '<div class="xs-row">' . $this->e($this->labels['all_clear']) . '</div>'
            : $list($groups['open'])) . '</div>';
        foreach (['passed' => 'show_passed', 'skipped' => 'not_applicable'] as $group => $label) {
            if ($groups[$group] !== []) {
                $html .= '<details class="xs-card xs-fold"><summary>' . $this->e($this->labels[$label]) . ' <span class="xs-count">'
                    . count($groups[$group]) . '</span></summary>' . $list($groups[$group]) . '</details>';
            }
        }

        return $html;
    }

    private function environment(Snapshot $snapshot): string
    {
        $cards = [];
        foreach ($snapshot->facts as $fact) {
            [$prefix, $rest] = array_pad(explode('.', $fact->id, 2), 2, '');
            [$title, $icon]  = self::FACT_GROUPS[$prefix] ?? ['Other', 'fa-circle-info'];
            $title           = Text::s($title);
            $label           = Text::s(self::FACT_LABELS[$fact->id] ?? ucfirst(str_replace('_', ' ', $rest !== '' ? $rest : $prefix)));
            $value           = $fact->value;
            if (str_ends_with($fact->id, '_mb') && $value !== null) {
                $value .= ' MB';
            }
            $cards[$title]['icon']   = $icon;
            $cards[$title]['rows'][] = [$label, $fact->id, $value];
        }
        $html = '<div class="xs-tiles xs-tiles--wide">';
        foreach ($cards as $title => $card) {
            $html .= '<div class="xs-card"><div class="xs-card__title"><i class="fa-solid ' . $card['icon'] . '" aria-hidden="true"></i> <span>'
                . $this->e($title) . '</span></div>';
            foreach ($card['rows'] as [$label, $id, $value]) {
                $html .= '<div class="xs-kv" title="' . $this->e($id) . '"><span>' . $this->e($label) . '</span><span>' . $this->value($value) . '</span></div>';
            }
            $html .= '</div>';
        }

        return $html . '</div>';
    }

    private function modules(Snapshot $snapshot): string
    {
        if ($snapshot->modules === []) {
            return '';
        }
        $html = '<div class="xs-card xs-card--table"><table class="xs-table"><thead><tr>';
        foreach (['module', 'installed', 'files', 'status', 'requires'] as $column) {
            $html .= '<th scope="col">' . $this->e($this->labels[$column]) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($snapshot->modules as $module) {
            $requires = [];
            if ($module->minPhp !== null) {
                $requires[] = 'PHP ' . $module->minPhp;
            }
            if ($module->minXoops !== null) {
                $requires[] = 'XOOPS ' . $module->minXoops;
            }
            foreach ($module->minDb ?? [] as $engine => $version) {
                $requires[] = $engine . ' ' . $version;
            }
            [$tone, $status] = match (true) {
                $module->problem !== null       => [$module->active ? 'danger' : 'warning', $this->labels['unreadable']],
                !$module->active               => ['neutral', $this->labels['inactive']],
                $module->updatePending === true => ['warning', $this->labels['update_pending']],
                $module->updatePending === null => ['neutral', $this->labels['unknown']],
                default                         => ['success', $this->labels['up_to_date']],
            };
            $html .= '<tr><td><strong>' . $this->e($module->dirname) . '</strong></td><td>' . $this->e($module->versionDb) . '</td><td>'
                . $this->value($module->versionFiles) . '</td><td><span class="xs-pill xs-tint-' . $tone . '">' . $this->e($status) . '</span></td><td>'
                . ($requires !== [] ? $this->e(implode(', ', $requires)) : '<span class="xs-muted">' . $this->e($this->labels['none']) . '</span>') . '</td></tr>';
        }

        return $html . '</tbody></table></div>';
    }

    private function libraries(Snapshot $snapshot): string
    {
        if ($snapshot->libraries === []) {
            return '';
        }
        $html = '<details class="xs-card xs-fold"><summary>' . $this->e($this->labels['libraries']) . ' <span class="xs-count">' . count($snapshot->libraries)
            . '</span></summary><table class="xs-table"><thead><tr><th scope="col">' . $this->e($this->labels['library']) . '</th><th scope="col">'
            . $this->e($this->labels['installed']) . '</th><th scope="col">' . $this->e($this->labels['expected']) . '</th><th scope="col">'
            . $this->e($this->labels['status']) . '</th></tr></thead><tbody>';
        foreach ($snapshot->libraries as $library) {
            // Green only for a constraint that was evaluated and is met.
            $state = LibraryVersionCheck::state($library);
            [$tint, $label] = match (true) {
                $library->expected === null => ['neutral', 'not_compared'],
                $state === true             => ['success', 'matches'],
                $state === false            => ['warning', 'mismatch'],
                default                     => ['neutral', 'unknown'],
            };
            $html .= '<tr><td><strong>' . $this->e($library->name) . '</strong></td><td>' . $this->value($library->installed) . '</td><td>'
                . $this->value($library->expected) . '</td><td><span class="xs-pill xs-tint-' . $tint . '">'
                . $this->e($this->labels[$label]) . '</span></td></tr>';
        }

        return $html . '</tbody></table></details>';
    }

    /**
     * @param array{json: string, markdown: string, bbcode: string} $exports
     */
    private function share(array $exports): string
    {
        $html = '<p class="xs-muted">' . $this->e($this->labels['share_intro']) . '</p>';
        foreach (['markdown' => ['for_github', 'fa-brands fa-github'], 'bbcode' => ['for_forum', 'fa-regular fa-comments'], 'json' => ['json', 'fa-solid fa-file-code']] as $format => [$label, $icon]) {
            $id   = 'xo-snapshot-' . $format;
            $html .= '<div class="xs-card"><div class="xs-card__title"><i class="' . $icon . '" aria-hidden="true"></i> <span>' . $this->e($this->labels[$label])
                . '</span><span class="xs-card__open"><button type="button" class="xs-btn xs-btn--small" data-xo-copy="' . $id . '" data-xo-done="'
                . $this->e($this->labels['copied']) . '"><i class="fa-regular fa-copy" aria-hidden="true"></i> <span>' . $this->e($this->labels['copy']) . '</span></button>';
            if ($format === 'json') {
                $html .= ' <button type="button" class="xs-btn xs-btn--small" data-xo-download="' . $id . '"><i class="fa-solid fa-download" aria-hidden="true"></i> '
                    . $this->e($this->labels['download']) . '</button>';
            }
            $html .= '</span></div><textarea id="' . $id . '" class="xs-export" rows="' . ($format === 'json' ? 12 : 9) . '" readonly>'
                . $this->e($exports[$format]) . '</textarea></div>';
        }

        return $html;
    }

    private function compareForm(string $formAction, string $tokenHtml, string $pasted): string
    {
        return '<div class="xs-card"><div class="xs-card__title"><i class="fa-solid fa-code-compare" aria-hidden="true"></i> <span>'
            . $this->e($this->labels['compare']) . '</span></div><p class="xs-muted">' . $this->e($this->labels['compare_intro']) . '</p>'
            . '<form method="post" action="' . $this->e($formAction) . '">' . $tokenHtml
            . '<input type="hidden" name="op" value="compare">'
            . '<textarea name="previous" class="xs-export" rows="6" spellcheck="false">' . $this->e($pasted) . '</textarea>'
            . '<button type="submit" class="xs-btn xs-btn--primary">' . $this->e($this->labels['compare_go']) . '</button></form></div>';
    }

    /**
     * @param array{changes?: list<Change>, error?: string, pasted?: string} $comparison
     */
    private function comparison(array $comparison): string
    {
        if (isset($comparison['error'])) {
            return '<div class="xs-card xs-tint-danger">' . $this->e($comparison['error']) . '</div>';
        }
        $changes = $comparison['changes'] ?? [];
        if ($changes === []) {
            return '<div class="xs-card xs-tint-success">' . $this->e($this->labels['no_changes']) . '</div>';
        }
        $html = '<div class="xs-card xs-card--table"><table class="xs-table"><thead><tr>';
        foreach (['significance', 'what', 'before', 'after'] as $column) {
            $html .= '<th scope="col">' . $this->e($this->labels[$column]) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($changes as $change) {
            $level = isset(self::TONE[$change->significance]) ? $change->significance : 'low';
            $html .= '<tr><td><span class="xs-pill xs-tint-' . self::TONE[$level] . '">' . $this->e($this->labels[$level]) . '</span></td><td>'
                . $this->e($change->area) . ' <code>' . $this->e($change->key) . '</code>'
                . ($change->note !== '' ? '<div class="xs-muted">' . $this->e($change->note) . '</div>' : '') . '</td><td>'
                . $this->value($change->before) . '</td><td>' . $this->value($change->after) . '</td></tr>';
        }

        return $html . '</tbody></table></div>';
    }

    private function value(string|int|float|bool|null $value): string
    {
        if ($value === null || $value === '') {
            return '<span class="xs-muted">&mdash;</span>';
        }
        if (is_bool($value)) {
            return $this->e($this->labels[$value ? 'yes' : 'no']);
        }

        return $this->e((string) $value);
    }

    private function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function style(): string
    {
        return <<<'HTML'
<style>
.xs{--xs-surface:#fff;--xs-border:rgba(0,0,0,.12);--xs-muted:rgba(0,0,0,.6);--xs-accent:#185fa5;--xs-hover:rgba(0,0,0,.05);
--xs-danger-bg:#fdecec;--xs-danger-fg:#a32d2d;--xs-warning-bg:#fdf3dc;--xs-warning-fg:#854f0b;--xs-success-bg:#e4f4e8;--xs-success-fg:#1e6b35;--xs-neutral-bg:#f0f1f3;--xs-neutral-fg:#4a4f57;
font-size:15px;line-height:1.5;margin:0 0 2em}
body.dark-mode .xs{--xs-surface:#23272f;--xs-border:rgba(255,255,255,.14);--xs-muted:rgba(255,255,255,.65);--xs-accent:#8bbcf0;--xs-hover:rgba(255,255,255,.07);
--xs-danger-bg:#4a1f1f;--xs-danger-fg:#f5b5b5;--xs-warning-bg:#4a3a12;--xs-warning-fg:#f7d58a;--xs-success-bg:#173d24;--xs-success-fg:#9ee0b3;--xs-neutral-bg:#343944;--xs-neutral-fg:#d5d8de}
.xs *{box-sizing:border-box}
.xs-muted{color:var(--xs-muted);font-size:.92em}
.xs-head{display:flex;justify-content:space-between;align-items:flex-start;gap:1em;flex-wrap:wrap;margin:.5em 0 1.1em}
.xs-title{font-size:1.45em;font-weight:600;display:flex;gap:.45em;align-items:center}
.xs-actions{display:flex;gap:.5em}
.xs .xs-btn{display:inline-flex;align-items:center;gap:.45em;padding:.5em .95em;border:1px solid var(--xs-border);border-radius:8px;background:var(--xs-surface);color:inherit;font:inherit;font-size:.95em;text-decoration:none;cursor:pointer;line-height:1.3}
.xs .xs-btn:hover{background:var(--xs-hover)}
.xs .xs-btn--small{padding:.3em .7em;font-size:.85em}
.xs .xs-btn--primary{background:var(--xs-accent);border-color:var(--xs-accent);color:#fff;margin-top:.7em}
.xs .xs-link{border:0;background:none;padding:0;font:inherit;color:var(--xs-accent);cursor:pointer;text-decoration:none;white-space:nowrap}
.xs .xs-link:hover{text-decoration:underline}
.xs-tint-danger{background:var(--xs-danger-bg);color:var(--xs-danger-fg)}
.xs-tint-warning{background:var(--xs-warning-bg);color:var(--xs-warning-fg)}
.xs-tint-success{background:var(--xs-success-bg);color:var(--xs-success-fg)}
.xs-tint-neutral{background:var(--xs-neutral-bg);color:var(--xs-neutral-fg)}
.xs-tint-outline{background:transparent;color:var(--xs-muted);box-shadow:inset 0 0 0 1px var(--xs-border)}
.xs-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.9em;margin-bottom:1.2em}
.xs-metric{border-radius:12px;padding:.9em 1.1em}
.xs-metric__label{font-size:.9em}
.xs-metric__value{font-size:2em;font-weight:600;line-height:1.15}
.xs-metric--zero{background:var(--xs-neutral-bg);color:var(--xs-neutral-fg)}
.xs-tabs{display:flex;gap:.15em;flex-wrap:wrap;border-bottom:1px solid var(--xs-border);margin-bottom:1.1em}
.xs .xs-tab{border:0;background:none;padding:.6em 1em;cursor:pointer;font:inherit;color:var(--xs-muted);border-bottom:2px solid transparent;margin-bottom:-1px;border-radius:8px 8px 0 0}
.xs .xs-tab:hover{background:var(--xs-hover)}
.xs .xs-tab[aria-selected=true]{color:inherit;font-weight:600;border-bottom-color:var(--xs-accent)}
.xs--js .xs-panel[data-xo-current="0"]{display:none}
.xs-panel{margin-bottom:1.5em}
.xs-card{background:var(--xs-surface);border:1px solid var(--xs-border);border-radius:12px;padding:1em 1.2em;margin-bottom:1em}
.xs-card.xs-tint-danger,.xs-card.xs-tint-success{border-color:transparent}
.xs-card--table{padding:.3em 0}
.xs-card__label{color:var(--xs-muted);font-size:.92em;margin-bottom:.5em}
.xs-card__title{font-weight:600;font-size:1.05em;display:flex;gap:.55em;align-items:center;margin-bottom:.55em}
.xs-card__title>i{width:1.2em;text-align:center;opacity:.85}
.xs-card__open{margin-left:auto;font-weight:400;font-size:.85em;color:var(--xs-accent);text-decoration:none;white-space:nowrap}
.xs-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(255px,1fr));gap:1em}
.xs-tiles .xs-card{margin:0}
.xs-tiles--wide{grid-template-columns:repeat(auto-fit,minmax(330px,1fr))}
.xs-kv{display:flex;justify-content:space-between;gap:1.2em;padding:.22em 0;font-size:.95em}
.xs-kv>span:first-child{color:var(--xs-muted)}
.xs-kv>span:last-child{text-align:right;overflow-wrap:anywhere}
.xs-tone-ok{color:var(--xs-success-fg);font-weight:600}.xs-tone-warn{color:var(--xs-warning-fg);font-weight:600}.xs-tone-bad{color:var(--xs-danger-fg);font-weight:600}
.xs-row{display:flex;gap:.8em;align-items:flex-start;padding:.65em 0;border-top:1px solid var(--xs-border)}
.xs-card>.xs-row:first-child{border-top:0;padding-top:.2em}
.xs-card>.xs-row:last-child{padding-bottom:.2em}
.xs-grow{flex:1;min-width:0}
.xs-pill{display:inline-block;padding:.12em .65em;border-radius:6px;font-size:.82em;font-weight:500;white-space:nowrap;line-height:1.6}
.xs-chip{display:inline-block;padding:0 .5em;border-radius:5px;background:var(--xs-neutral-bg);color:var(--xs-neutral-fg);font-size:.85em;margin-left:.3em}
.xs-count{display:inline-block;min-width:1.6em;text-align:center;padding:0 .45em;border-radius:999px;background:var(--xs-neutral-bg);color:var(--xs-neutral-fg);font-size:.82em;font-weight:500;margin-left:.3em}
.xs-finding__id{font-size:.8em;color:var(--xs-muted);margin-top:.15em}
.xs-finding__side{font-size:.92em;padding-top:.05em}
.xs code{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:.92em;background:none;color:inherit;padding:0}
.xs details>summary{cursor:pointer;list-style:none}
.xs details>summary::-webkit-details-marker{display:none}
.xs-why{margin-top:.25em;font-size:.92em}
.xs-why>summary{color:var(--xs-muted);display:inline-block}
.xs-why>summary::after,.xs-fold>summary::after{content:"\25BE";margin-left:.4em;font-size:.85em}
.xs-why[open]>summary::after,.xs-fold[open]>summary::after{content:"\25B4"}
.xs-why>div{padding:.3em 0 0;max-width:70ch}
.xs-fold>summary{font-weight:600}
.xs-fold[open]>summary{margin-bottom:.6em}
.xs-fold>.xs-row:first-of-type{border-top:1px solid var(--xs-border)}
.xs table.xs-table{width:100%;border-collapse:collapse;border:0;margin:0;background:none}
.xs table.xs-table th,.xs table.xs-table td{background:none!important;color:inherit!important;border:0!important;border-bottom:1px solid var(--xs-border)!important;padding:.65em 1.2em!important;text-align:left!important;vertical-align:middle;font-weight:400;font-size:.95em}
.xs table.xs-table thead th{color:var(--xs-muted)!important;font-size:.82em;font-weight:600}
.xs table.xs-table tbody tr:last-child td{border-bottom:0!important}
.xs table.xs-table tbody tr:hover td{background:var(--xs-hover)!important}
.xs .xs-export{display:block;width:100%;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:.85em;line-height:1.45;padding:.8em;border:1px solid var(--xs-border);border-radius:8px;background:var(--xs-hover);color:inherit;resize:vertical}
@media (max-width:600px){.xs-finding{flex-wrap:wrap}.xs-finding__side{width:100%}}
</style>
HTML;
    }

    private function script(): string
    {
        return <<<'HTML'
<script>
(function () {
    var root = document.querySelector('.xs');
    if (!root) { return; }
    root.classList.add('xs--js');
    root.addEventListener('click', function (event) {
        var tab = event.target.closest('[data-xo-tab]');
        if (tab) {
            var name = tab.getAttribute('data-xo-tab');
            root.querySelectorAll('.xs-tab').forEach(function (other) {
                other.setAttribute('aria-selected', other.getAttribute('data-xo-tab') === name ? 'true' : 'false');
            });
            root.querySelectorAll('[data-xo-panel]').forEach(function (panel) {
                panel.setAttribute('data-xo-current', panel.getAttribute('data-xo-panel') === name ? '1' : '0');
            });
            return;
        }
        var button = event.target.closest('[data-xo-copy],[data-xo-download]');
        if (!button) { return; }
        var box = document.getElementById(button.getAttribute('data-xo-copy') || button.getAttribute('data-xo-download'));
        if (!box) { return; }
        if (button.hasAttribute('data-xo-download')) {
            var link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([box.value], {type: 'application/json'}));
            link.download = 'xoops-support-snapshot.json';
            link.click();
            URL.revokeObjectURL(link.href);
            return;
        }
        var text = button.querySelector('span') || button;
        var label = text.textContent;
        var done = function () {
            text.textContent = button.getAttribute('data-xo-done');
            setTimeout(function () { text.textContent = label; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(box.value).then(done);
        } else {
            var helper = document.createElement('textarea');
            helper.value = box.value;
            helper.style.position = 'absolute';
            helper.style.left = '-9999px';
            document.body.appendChild(helper);
            helper.select();
            document.execCommand('copy');
            document.body.removeChild(helper);
            done();
        }
    });
}());
</script>
HTML;
    }
}
