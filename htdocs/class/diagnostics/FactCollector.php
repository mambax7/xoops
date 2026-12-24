<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics;

final class FactCollector
{
    /**
     * Shareable facts only. Nothing here identifies the server or the site.
     *
     * @return list<Fact>
     */
    public static function collect(Context $context): array
    {
        $cli   = $context->isCli();
        $facts = [
            new Fact('xoops.version', $context->xoopsVersionNumber()),
            new Fact('xoops.environment', self::text($context->config('environment'))),
            // On the CLI these describe the command-line PHP, which may differ from the web server's.
            new Fact($cli ? 'php.cli_version' : 'php.version', $context->php->version()),
            new Fact('php.sapi', $context->php->sapi()),
            new Fact('os.family', $context->php->osFamily()),
            new Fact('db.server', $context->db->scalar('SELECT VERSION()')),
            new Fact('db.sql_mode', $context->db->scalar('SELECT @@SESSION.sql_mode')),
            new Fact('db.charset', $context->db->scalar('SELECT @@character_set_database')),
            new Fact('db.collation', $context->db->scalar('SELECT @@collation_database')),
            new Fact('smarty.version', self::text($context->config('smarty_version'))),
            new Fact('theme.front', self::text($context->config('theme_set'))),
            new Fact('theme.admin', self::text($context->config('cpanel'))),
            new Fact('theme.template_set', self::text($context->config('template_set'))),
            new Fact('site.language', self::text($context->config('language'))),
            new Fact('time.php_timezone', $context->php->timezone()),
            new Fact('mail.method', self::text($context->config('mail_method'))),
            new Fact('session.handler', self::text($context->config('session_handler'))),
            new Fact('session.custom_name', self::flag($context->config('use_mysession'))),
            new Fact('debug.mode', $context->hasConfig('debug_mode') ? (int) $context->config('debug_mode') : null),
            new Fact('debug.file', self::text($context->config('debug_file'))),
            new Fact('debug.error_screen', self::text($context->config('error_screen_status'))),
            new Fact('preloads.modules', self::preloads($context)),
            new Fact('server.software', self::text($context->config('server_software'))),
            new Fact('site.closed', self::flag($context->config('closesite'))),
            new Fact('site.start_module', self::text($context->config('startpage'))),
            new Fact('site.registration_open', self::flag($context->config('allow_register'))),
            new Fact('theme.from_file', self::flag($context->config('theme_fromfile'))),
            new Fact('php.gd', self::text($context->config('gd_version'))),
            new Fact('php.image_formats', self::text($context->config('image_formats'))),
        ];
        array_push($facts, ...self::database($context), ...self::storage($context));
        if (!$cli) {
            foreach (['memory_limit', 'upload_max_filesize', 'post_max_size', 'max_execution_time'] as $ini) {
                $facts[] = new Fact('php.' . $ini, $context->php->ini($ini));
            }
            $facts[] = new Fact('php.opcache', $context->php->extensionLoaded('Zend OPcache'));
            $facts[] = new Fact('php.max_input_vars', $context->php->ini('max_input_vars'));
            $facts[] = new Fact('php.allow_url_fopen', self::iniFlag($context->php->ini('allow_url_fopen')));
            $facts[] = new Fact('php.file_uploads', self::iniFlag($context->php->ini('file_uploads')));
            $facts[] = new Fact('php.upload_effective_mb', self::effectiveUploadMb($context));
        }

        return $facts;
    }

    private static function text(string|int|float|bool|null $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function flag(string|int|float|bool|null $value): ?bool
    {
        return $value === null ? null : (bool) $value;
    }

    /**
     * Counts and sizes only. No table names with the prefix, no user data.
     *
     * @return list<Fact>
     */
    private static function database(Context $context): array
    {
        $prefix = $context->db->tablePrefix();
        if ($prefix === '' || preg_match('/^[A-Za-z0-9_]+$/', $prefix) !== 1) {
            return [];
        }
        $like  = str_replace('_', '\\_', $prefix) . '%';
        $where = " FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE '" . $like . "'";
        $total = $context->db->rows('SELECT COUNT(*), ROUND(SUM(DATA_LENGTH + INDEX_LENGTH) / 1048576, 1)' . $where);
        $top   = $context->db->rows('SELECT TABLE_NAME, ROUND((DATA_LENGTH + INDEX_LENGTH) / 1048576, 1)' . $where . ' ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC LIMIT 1');
        $facts = [
            new Fact('db.tables', isset($total[0][0]) ? (int) $total[0][0] : null),
            new Fact('db.size_mb', isset($total[0][1]) ? (float) $total[0][1] : null),
        ];
        if (isset($top[0][0], $top[0][1])) {
            // The table name without the site's prefix.
            $facts[] = new Fact('db.largest_table', substr((string) $top[0][0], strlen($prefix)) . ' (' . $top[0][1] . ' MB)');
        }
        $facts[] = new Fact('users.total', self::count($context, 'SELECT COUNT(*) FROM ' . $prefix . 'users'));
        $facts[] = new Fact('users.webmasters', self::count($context, 'SELECT COUNT(*) FROM ' . $prefix . 'groups_users_link WHERE groupid = 1'));
        $facts[] = new Fact('users.groups', self::count($context, 'SELECT COUNT(*) FROM ' . $prefix . 'groups'));

        return $facts;
    }

    /** @return list<Fact> */
    private static function storage(Context $context): array
    {
        $facts = [];
        $areas = [
            'storage.uploads'       => $context->rootPath . '/uploads',
            'storage.caches'        => $context->varPath . '/caches',
            'theme.override_files'  => $context->rootPath . '/themes/' . basename((string) $context->config('theme_set')) . '/modules',
        ];
        foreach ($areas as $id => $path) {
            $tree = $context->files->tree($path);
            if ($id === 'theme.override_files') {
                $facts[] = new Fact($id, $tree === null ? ($context->hasConfig('theme_set') ? 0 : null) : ($tree['complete'] ? $tree['files'] : 'more than ' . $tree['files']));
                continue;
            }
            // A walk that stopped at the entry limit has no total size, only a count it reached.
            $facts[] = new Fact($id . '_mb', $tree === null || !$tree['complete'] ? null : round($tree['bytes'] / 1048576, 1));
            $facts[] = new Fact($id . '_files', $tree === null ? null : ($tree['complete'] ? (string) $tree['files'] : 'more than ' . $tree['files']));
        }

        return $facts;
    }

    private static function count(Context $context, string $sql): ?int
    {
        $value = $context->db->scalar($sql);

        return $value === null ? null : (int) $value;
    }

    private static function iniFlag(?string $value): ?bool
    {
        return $value === null ? null : filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /** The smaller of upload_max_filesize and post_max_size: what an upload can really be. */
    private static function effectiveUploadMb(Context $context): ?float
    {
        $limits = [];
        foreach (['upload_max_filesize', 'post_max_size'] as $name) {
            $bytes = self::bytes($context->php->ini($name));
            if ($bytes === null) {
                return null;
            }
            if ($bytes > 0) {
                $limits[] = $bytes;
            }
        }

        return $limits === [] ? null : round(min($limits) / 1048576, 1);
    }

    private static function bytes(?string $value): ?int
    {
        if ($value === null || preg_match('/^\s*(-?\d+)\s*([KMG]?)/i', $value, $match) !== 1) {
            return null;
        }

        return (int) $match[1] * [' ' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824][strtoupper($match[2]) ?: ' '];
    }

    private static function preloads(Context $context): ?string
    {
        if ($context->modules === []) {
            return null;
        }
        $names = [];
        foreach ($context->modules as $module) {
            if ($module->active && $module->hasPreload) {
                $names[] = $module->dirname;
            }
        }
        sort($names);

        return implode(', ', $names);
    }
}
