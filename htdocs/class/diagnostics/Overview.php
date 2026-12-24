<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

/**
 * Condenses a snapshot into a few tiles for the overview screen.
 *
 * A tile summarizes one area in a handful of lines and points to the screen
 * where that area is managed. It holds nothing the snapshot does not hold, so
 * the overview and the shared report cannot disagree.
 */
final class Overview
{
    public const OK   = 'ok';
    public const WARN = 'warn';
    public const BAD  = 'bad';
    public const NONE = '';

    /** @var array<string, string|int|float|bool|null> */
    private array $facts = [];

    /** @var array<string, list<Finding>> */
    private array $findings = [];

    public function __construct(private readonly Snapshot $snapshot)
    {
        foreach ($snapshot->facts as $fact) {
            $this->facts[$fact->id] = $fact->value;
        }
        foreach ($snapshot->findings as $finding) {
            $this->findings[$finding->id][] = $finding;
        }
    }

    /**
     * @return list<array{title: string, icon: string, route: ?string, rows: list<array{0: string, 1: string, 2: string}>}>
     */
    public function tiles(): array
    {
        $modules   = $this->snapshot->modules;
        $active    = count(array_filter($modules, static fn (ModuleInfo $m): bool => $m->active));
        $pending   = $this->count('module.update_pending', Severity::Warning);
        $below     = $this->count('module.requirements', Severity::Critical);
        $silent    = count(array_filter($modules, static fn (ModuleInfo $m): bool => $m->active && $m->minPhp === null && $m->minXoops === null));
        $drift     = $this->count('library.version', Severity::Warning);
        $hardening = 0;
        foreach (['security.allow_url_include', 'security.session_trans_sid', 'security.expose_php', 'security.display_errors'] as $id) {
            $hardening += $this->tone($id) === self::WARN || $this->tone($id) === self::BAD ? 1 : 0;
        }

        return [
            [
                'title' => Text::s('Core and server'), 'icon' => 'fa-server', 'route' => null,
                'rows'  => [
                    [Text::s('XOOPS'), $this->text('xoops.version'), self::NONE],
                    [Text::s('PHP'), $this->text('php.version', $this->text('php.cli_version')), $this->tone('php.security_support')],
                    [Text::s('Web server'), $this->text('server.software'), self::NONE],
                    [Text::s('Environment'), $this->text('xoops.environment'), self::NONE],
                ],
            ],
            [
                'title' => Text::s('Modules'), 'icon' => 'fa-puzzle-piece', 'route' => '/modules/system/admin.php?fct=modulesadmin',
                'rows'  => [
                    [Text::s('Installed'), sprintf(Text::s('%1$d (%2$d active)'), count($modules), $active), self::NONE],
                    [Text::s('Update pending'), (string) $pending, $pending > 0 ? self::WARN : self::OK],
                    [Text::s('Below requirements'), (string) $below, $below > 0 ? self::BAD : self::OK],
                    [Text::s('No declared minimums'), (string) $silent, self::NONE],
                ],
            ],
            [
                'title' => Text::s('Security'), 'icon' => 'fa-shield-halved', 'route' => null,
                'rows'  => [
                    [Text::s('Protector'), $this->word('security.protector', Text::s('Active'), Text::s('Check')), $this->tone('security.protector')],
                    [Text::s('HTTPS'), $this->word('security.https', Text::s('On'), Text::s('Off')), $this->tone('security.https')],
                    [Text::s('Debug mode'), $this->word('security.debug_mode', Text::s('Off'), Text::s('On')), $this->tone('security.debug_mode')],
                    [Text::s('Anonymous admin rights'), $this->word('access.anonymous_admin', Text::s('None'), Text::s('Found')), $this->tone('access.anonymous_admin')],
                    [Text::s('PHP settings to review'), (string) $hardening, $hardening > 0 ? self::WARN : self::OK],
                ],
            ],
            [
                'title' => Text::s('Database'), 'icon' => 'fa-database', 'route' => '/modules/system/admin.php?fct=maintenance',
                'rows'  => [
                    [Text::s('Server'), $this->text('db.server'), self::NONE],
                    [Text::s('Size'), $this->unit('db.size_mb', 'MB') . ($this->has('db.tables') ? ', ' . $this->text('db.tables') . ' ' . Text::s('tables') : ''), self::NONE],
                    [Text::s('Character set'), $this->text('db.charset'), $this->tone('db.charset')],
                    [Text::s('Strict mode'), $this->word('db.strict_mode', Text::s('On'), Text::s('Off')), $this->tone('db.strict_mode')],
                    [Text::s('Storage engines'), $this->word('db.table_engines', Text::s('One'), Text::s('Mixed')), $this->tone('db.table_engines')],
                ],
            ],
            [
                'title' => Text::s('Storage'), 'icon' => 'fa-hard-drive', 'route' => '/modules/system/admin.php?fct=maintenance',
                'rows'  => [
                    [Text::s('Disk used'), $this->evidence('storage.disk_space', 'used_percent', '%'), $this->tone('storage.disk_space')],
                    [Text::s('Uploads'), $this->unit('storage.uploads_mb', 'MB'), self::NONE],
                    [Text::s('Caches'), $this->unit('storage.caches_mb', 'MB'), self::NONE],
                    [Text::s('Largest upload'), $this->unit('php.upload_effective_mb', 'MB'), self::NONE],
                ],
            ],
            [
                'title' => Text::s('Site and themes'), 'icon' => 'fa-palette', 'route' => '/modules/system/admin.php?fct=preferences&op=show&confcat_id=1',
                'rows'  => [
                    [Text::s('Site theme'), $this->text('theme.front'), self::NONE],
                    [Text::s('Template set'), $this->text('theme.template_set'), $this->tone('theme.template_set')],
                    [Text::s('Template overrides'), $this->text('theme.override_files'), self::NONE],
                    [Text::s('Site closed'), $this->yesNo('site.closed'), $this->facts['site.closed'] ?? false ? self::WARN : self::NONE],
                ],
            ],
            [
                'title' => Text::s('Users and mail'), 'icon' => 'fa-users', 'route' => '/modules/system/admin.php?fct=users',
                'rows'  => [
                    [Text::s('Users'), $this->text('users.total'), self::NONE],
                    [Text::s('Webmasters'), $this->text('users.webmasters'), self::NONE],
                    [Text::s('Registration'), $this->has('site.registration_open') ? ($this->facts['site.registration_open'] ? Text::s('Open') : Text::s('Closed')) : '-', self::NONE],
                    [Text::s('Mail'), $this->text('mail.method') . ($this->tone('mail.from_address') === self::WARN ? ', ' . Text::s('no From address') : ''), $this->tone('mail.from_address')],
                ],
            ],
            [
                'title' => Text::s('Libraries'), 'icon' => 'fa-cubes', 'route' => '/admin.php#composer-packages',
                'rows'  => [
                    [Text::s('Packages'), (string) count($this->snapshot->libraries), self::NONE],
                    [Text::s('Not matching this release'), (string) $drift, $drift > 0 ? self::WARN : self::OK],
                    [Text::s('Smarty'), $this->text('smarty.version'), self::NONE],
                ],
            ],
        ];
    }

    private function has(string $id): bool
    {
        return isset($this->facts[$id]);
    }

    private function text(string $id, string $fallback = '-'): string
    {
        $value = $this->facts[$id] ?? null;

        return $value === null || $value === '' ? $fallback : (is_bool($value) ? ($value ? Text::s('Yes') : Text::s('No')) : (string) $value);
    }

    private function unit(string $id, string $unit): string
    {
        return $this->has($id) ? $this->text($id) . ' ' . $unit : '-';
    }

    private function yesNo(string $id): string
    {
        return $this->has($id) ? ($this->facts[$id] ? Text::s('Yes') : Text::s('No')) : '-';
    }

    private function evidence(string $id, string $key, string $suffix): string
    {
        $value = $this->findings[$id][0]->evidence[$key] ?? null;

        return $value === null ? '-' : $value . $suffix;
    }

    private function count(string $id, Severity $severity): int
    {
        return count(array_filter($this->findings[$id] ?? [], static fn (Finding $f): bool => $f->severity === $severity));
    }

    /** The worst result among the findings of one check. */
    private function tone(string $id): string
    {
        $worst = null;
        foreach ($this->findings[$id] ?? [] as $finding) {
            $worst = $worst === null || $finding->severity->rank() < $worst->rank() ? $finding->severity : $worst;
        }

        return match ($worst) {
            Severity::Critical => self::BAD,
            Severity::Warning  => self::WARN,
            Severity::Passed   => self::OK,
            default            => self::NONE,
        };
    }

    private function word(string $id, string $good, string $bad): string
    {
        $worst = null;
        foreach ($this->findings[$id] ?? [] as $finding) {
            $worst = $worst === null || $finding->severity->rank() < $worst->rank() ? $finding->severity : $worst;
        }

        return match ($worst) {
            Severity::Passed                      => $good,
            Severity::Critical, Severity::Warning => $bad,
            Severity::NotApplicable               => $bad . ' (development)',
            default                               => '-',
        };
    }
}
