<?php

declare(strict_types=1);

/**
 * Idempotently relink shipped database labels to stable language keys.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package   class
 * @since     2.8.0
 */
final class DatabaseLabelMigrator
{
    private const MAX_JOURNAL_BYTES = 8 * 1024 * 1024;

    /** @var list<array{config_name:string,value:string,key:string,legacy_values:list<string>}> */
    private const CORE_CONFIG_OPTIONS = [
        ['config_name' => 'mailmethod', 'value' => 'mail', 'key' => '_MD_AM_MAILER_MAIL', 'legacy_values' => ['PHP mail()']],
        ['config_name' => 'mailmethod', 'value' => 'sendmail', 'key' => '_MD_AM_MAILER_SENDMAIL', 'legacy_values' => ['sendmail']],
        ['config_name' => 'mailmethod', 'value' => 'smtp', 'key' => '_MD_AM_MAILER_SMTP', 'legacy_values' => ['SMTP']],
        ['config_name' => 'mailmethod', 'value' => 'smtpauth', 'key' => '_MD_AM_MAILER_SMTPAUTH', 'legacy_values' => ['SMTPAuth']],
        ['config_name' => 'mailmethod', 'value' => 'qmail', 'key' => '_MD_AM_MAILER_QMAIL', 'legacy_values' => ['qmail']],
        ['config_name' => 'session_cookie_samesite', 'value' => 'Lax', 'key' => '_MD_AM_SAMESITE_LAX', 'legacy_values' => ['Lax']],
        ['config_name' => 'session_cookie_samesite', 'value' => 'Strict', 'key' => '_MD_AM_SAMESITE_STRICT', 'legacy_values' => ['Strict']],
        ['config_name' => 'session_cookie_samesite', 'value' => 'None', 'key' => '_MD_AM_SAMESITE_NONE', 'legacy_values' => ['None']],
    ];

    /** @var array<int,array{name:string,description:string}> groupid => install-default keys */
    private const INSTALL_GROUPS = [
        1 => ['name' => '_DEFAULT_GROUP_WEBMASTERS', 'description' => '_DEFAULT_GROUP_WEBMASTERS_DESC'],
        2 => ['name' => '_DEFAULT_GROUP_USERS', 'description' => '_DEFAULT_GROUP_USERS_DESC'],
        3 => ['name' => '_DEFAULT_GROUP_ANONYMOUS', 'description' => '_DEFAULT_GROUP_ANONYMOUS_DESC'],
    ];

    /** @var array<string,string> core (conf_modid 0) conf_name => install-default key */
    private const INSTALL_CONFIG_VALUES = [
        'sitename' => '_DEFAULT_SITENAME',
        'slogan' => '_DEFAULT_SLOGAN',
        'anonymous' => '_DEFAULT_ANONYMOUS',
        'meta_keywords' => '_DEFAULT_META_KEYWORDS',
        'meta_description' => '_DEFAULT_META_DESCRIPTION',
        'meta_copyright' => '_DEFAULT_META_COPYRIGHT',
        'footer' => '_DEFAULT_FOOTER',
        'censor_replace' => '_DEFAULT_CENSOR_REPLACE',
        'reg_disclaimer' => '_DEFAULT_REG_DISCLAIMER',
        'closesite_text' => '_DEFAULT_CLOSESITE_TEXT',
    ];

    /** @var array<string,array{0:string,1:string}> field_name => [title key, description key] */
    private const PROFILE_FIELDS = [
        'name' => ['_US_REALNAME', ''],
        'user_from' => ['_US_LOCATION', ''],
        'timezone_offset' => ['_US_TIMEZONE', ''],
        'user_occ' => ['_US_OCCUPATION', ''],
        'user_intrest' => ['_US_INTEREST', ''],
        'bio' => ['_US_EXTRAINFO', ''],
        'user_regdate' => ['_US_MEMBERSINCE', ''],
        'user_icq' => ['_US_ICQ', ''],
        'user_aim' => ['_US_AIM', ''],
        'user_yim' => ['_US_YIM', ''],
        'user_msnm' => ['_US_MSNM', ''],
        'user_viewemail' => ['_US_ALLOWVIEWEMAIL', ''],
        'attachsig' => ['_US_SHOWSIG', ''],
        'user_mailok' => ['_US_MAILOK', ''],
        'theme' => ['_PROFILE_MA_THEME', ''],
        'user_language' => ['_US_LANGUAGE', '_US_LANGUAGE_DESC'],
        'umode' => ['_US_CDISPLAYMODE', ''],
        'uorder' => ['_US_CSORTORDER', ''],
        'notify_mode' => ['_NOT_NOTIFYMODE', ''],
        'notify_method' => ['_NOT_NOTIFYMETHOD', ''],
        'url' => ['_PROFILE_MI_URL_TITLE', ''],
        'posts' => ['_US_POSTS', ''],
        'rank' => ['_US_RANK', ''],
        'last_login' => ['_US_LASTLOGIN', ''],
        'user_sig' => ['_US_SIGNATURE', ''],
    ];

    /** @var array<int,string> */
    private const PROFILE_CATEGORIES = [
        1 => '_PROFILE_MI_CATEGORY_PERSONAL',
        2 => '_PROFILE_MI_CATEGORY_MESSAGING',
        3 => '_PROFILE_MI_CATEGORY_SETTINGS',
        4 => '_PROFILE_MI_CATEGORY_COMMUNITY',
    ];

    /** @var array<int,string> */
    private const PROFILE_STEPS = [
        1 => '_PROFILE_MI_STEP_BASIC',
        2 => '_PROFILE_MI_STEP_COMPLEMENTARY',
    ];

    /** @var array<string,array<int|string,string>> */
    private const PROFILE_OPTIONS = [
        'umode' => ['nest' => '_NESTED', 'flat' => '_FLAT', 'thread' => '_THREADED'],
        'uorder' => [0 => '_OLDESTFIRST', 1 => '_NEWESTFIRST'],
        'notify_mode' => [0 => '_NOT_MODE_SENDALWAYS', 1 => '_NOT_MODE_SENDONCE', 2 => '_NOT_MODE_SENDONCEPERLOGIN'],
        'notify_method' => [0 => '_NOT_METHOD_DISABLE', 1 => '_NOT_METHOD_PM', 2 => '_NOT_METHOD_EMAIL'],
    ];

    /** @var list<string> */
    private array $errors = [];
    private int $pending = 0;
    private int $changes = 0;
    private array $candidates = [];

    /**
     * Parsed language catalogs by parser and path. A run looks up hundreds of keys and
     * every lookup used to parse every language pack again; the files do not change
     * during a request, so each one is parsed once.
     *
     * @var array<string, array>
     */
    private static array $parsedCatalogs = [];

    public function __construct(private XoopsMySQLDatabase $db)
    {
    }

    /** True when no safely identifiable shipped label remains as literal text. */
    public function isComplete(): bool
    {
        $this->resetState();

        return $this->run(false) && 0 === $this->pending;
    }

    /** Apply every safely classified relink. Unknown/custom text is untouched. */
    public function migrate(): bool
    {
        $this->resetState();

        return $this->run(true);
    }

    /** Apply only Profile label relinking (used by the Profile module hook). */
    public function migrateProfileLabels(): bool
    {
        $this->resetState();

        return $this->migrateProfile(true);
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function changes(): int
    {
        return $this->changes;
    }

    /** Server-classified candidates only; no database writes. */
    public function preview(): array
    {
        $this->resetState();
        if (!$this->run(false)) {
            throw new RuntimeException(implode(' ', $this->errors));
        }
        return array_values($this->candidates);
    }

    /** Reclassify submitted fingerprints, journal originals, then compare-and-swap. */
    public function applySelected(array $ids, string $directory, array $keys = []): array
    {
        if ([] === $ids || count($ids) > 500 || count(array_filter($ids, 'is_string')) !== count($ids)) {
            throw new InvalidArgumentException('Select between 1 and 500 labels.');
        }
        $available = array_column($this->preview(), null, 'id');
        $selected = [];
        foreach (array_unique($ids) as $id) {
            if (!isset($available[$id])) {
                throw new InvalidArgumentException('Label preview has changed. Preview again before applying.');
            }
            $change = $available[$id];
            $edits = $keys[$id] ?? [];
            if (!is_array($edits) || array_diff_key($edits, $change['after']) !== []) {
                throw new InvalidArgumentException('Invalid edited label fields.');
            }
            foreach ($edits as $column => $key) {
                if ($key === $change['after'][$column]) {
                    continue;
                }
                $dirname = $change['dirname'];
                if (!is_string($key) || strlen($key) > 150 || $column === 'field_options'
                    || !XoopsLabelResolver::isToken($key, $dirname)
                    || count($dirname === 'profile' ? self::profileLabelValues($key) : self::knownValuesForKey($dirname, $key)) < 2) {
                    throw new InvalidArgumentException('Use a declared language constant for ' . $dirname . ' #' . $change['row_id'] . ' (' . $column . ').');
                }
                $change['after'][$column] = $key;
            }
            $selected[] = $change;
        }
        return $this->journalChanges($selected, $directory);
    }

    /**
     * Complete source migration using only server-verified snapshots returned by
     * BlockLabelSourceMigration::apply(), never browser-provided change records.
     * @param list<array<string,mixed>> $labels
     * @return array{journal:string,applied:int,skipped:int}
     */
    public function applyPreparedBlocks(array $labels, string $directory): array
    {
        if ($labels === [] || count($labels) > 200) {
            throw new InvalidArgumentException('Invalid prepared block batch.');
        }
        $groups = [];
        foreach ($labels as $label) {
            if (!is_int($label['bid'] ?? null) || $label['bid'] < 1
                || !in_array($label['column'] ?? '', ['name', 'title'], true)
                || !is_string($label['text'] ?? null) || !is_string($label['key'] ?? null)
                || preg_match('/^_MI_[A-Z0-9_]+\z/', $label['key']) !== 1) {
                throw new InvalidArgumentException('Invalid prepared block label.');
            }
            $groups[$label['bid']][] = $label;
        }
        $this->resetState();
        $skipped = 0;
        foreach ($groups as $bid => $fields) {
            $label = $fields[0];
            $table = $this->db->prefix('newblocks');
            $result = $this->db->query('SELECT name, title FROM ' . $table . ' WHERE bid = ' . $bid
                . ' AND dirname = ' . $this->db->quote($label['dirname'])
                . ' AND func_num = ' . (int) $label['func_num']
                . ' AND func_file = ' . $this->db->quote($label['func_file'])
                . ' AND show_func = ' . $this->db->quote($label['show_func']));
            if (!$this->validResult($result)) {
                throw new RuntimeException('Unable to recheck prepared block labels.');
            }
            $row = $this->db->fetchArray($result);
            $assignments = [];
            foreach ($fields as $field) {
                if ($row === false || (string) ($row[$field['column']] ?? '') !== $field['text']) {
                    ++$skipped;
                    continue 2;
                }
                $assignments[$field['column']] = $field['key'];
            }
            $this->writeAssignments(false, $table, 'bid', $bid, $assignments, $row, $label['dirname']);
        }
        if ($this->candidates === []) {
            return ['journal' => '', 'applied' => 0, 'skipped' => $skipped];
        }
        $result = $this->journalChanges(array_values($this->candidates), $directory);
        $result['skipped'] += $skipped;
        return $result;
    }

    /** Save recovery data before applying either database-only or prepared-source labels. */
    private function journalChanges(array $selected, string $directory): array
    {
        foreach ($selected as $change) {
            $this->validateChange($change);
        }
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the private label journal directory.');
        }
        $journal = bin2hex(random_bytes(16));
        $path = \Xmf\I18n\Security\PathGuard::resolve($directory, $journal . '.json');
        $payload = json_encode(['version' => 1, 'created' => gmdate('c'), 'changes' => $selected], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        if (strlen($payload) > self::MAX_JOURNAL_BYTES) {
            throw new RuntimeException('Label journal exceeds the recovery size limit. No labels were changed.');
        }
        $stream = fopen($path, 'x');
        if (false === $stream) {
            throw new RuntimeException('Cannot create the label journal.');
        }
        try {
            if (fwrite($stream, $payload) !== strlen($payload) || !fflush($stream)
                || (function_exists('fsync') && !fsync($stream))) {
                throw new RuntimeException('Cannot persist the label journal. No labels were changed.');
            }
        } finally {
            fclose($stream);
        }
        return $this->applyJournalChanges($selected, $journal, false);
    }

    /** Restore only columns that still exactly match this journal's replacement. */
    public function revert(string $journal, string $directory): array
    {
        if (1 !== preg_match('/^[a-f0-9]{32}$/D', $journal)) {
            throw new InvalidArgumentException('Invalid label journal.');
        }
        $path = \Xmf\I18n\Security\PathGuard::resolve($directory, $journal . '.json');
        if (!is_file($path) || is_link($path) || filesize($path) > self::MAX_JOURNAL_BYTES) {
            throw new InvalidArgumentException('Label journal is unavailable.');
        }
        $data = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (($data['version'] ?? null) !== 1 || !is_array($data['changes'] ?? null) || count($data['changes']) > 500) {
            throw new InvalidArgumentException('Invalid label journal data.');
        }
        // Validate the entire journal before the first write, not midway through it.
        foreach ($data['changes'] as $change) {
            $this->validateChange($change);
        }
        return $this->applyJournalChanges($data['changes'], $journal, true);
    }

    private function applyJournalChanges(array $changes, string $journal, bool $reverse): array
    {
        foreach ($changes as $change) {
            $this->validateChange($change);
        }
        $applied = 0;
        foreach ($changes as $change) {
            if ($reverse) {
                [$change['before'], $change['after']] = [$change['after'], $change['before']];
            }
            if (!$this->db->exec($this->changeSql($change))) {
                throw new RuntimeException('Label update failed. Recovery journal: ' . $journal);
            }
            $applied += (int) $this->db->getAffectedRows() > 0 ? 1 : 0;
        }
        return ['journal' => $journal, 'applied' => $applied, 'skipped' => count($changes) - $applied];
    }

    private function validateChange(array $change): void
    {
        $allowed = [
            'modules' => ['mid', ['name']], 'newblocks' => ['bid', ['name', 'title']],
            'configoption' => ['confop_id', ['confop_name']],
            'profile_field' => ['field_id', ['field_title', 'field_description', 'field_options']],
            'profile_category' => ['cat_id', ['cat_title']], 'profile_regstep' => ['step_id', ['step_name']],
            'groups' => ['groupid', ['name', 'description']], 'config' => ['conf_id', ['conf_value']],
        ];
        foreach ($allowed as $table => [$idColumn, $columns]) {
            if (($change['table'] ?? null) !== $this->db->prefix($table)) {
                continue;
            }
            if (($change['id_column'] ?? null) !== $idColumn || !is_int($change['row_id'] ?? null) || $change['row_id'] < 1
                || !is_array($change['before'] ?? null) || !is_array($change['after'] ?? null)
                || [] === $change['after'] || array_keys($change['before']) !== array_keys($change['after'])
                || [] !== array_diff(array_keys($change['after']), $columns)
                || count(array_filter($change['before'], 'is_string')) !== count($change['before'])
                || count(array_filter($change['after'], 'is_string')) !== count($change['after'])) {
                break;
            }
            return;
        }
        throw new InvalidArgumentException('Invalid label journal target.');
    }

    private function changeSql(array $change): string
    {
        $this->validateChange($change);
        $set = $where = [];
        foreach ($change['after'] as $column => $value) {
            $set[] = $column . ' = ' . $this->db->quote($value);
            // Binary comparisons preserve case-only and whitespace-only customizations.
            $where[] = 'BINARY ' . $column . ' = BINARY ' . $this->db->quote($change['before'][$column]);
        }
        return 'UPDATE ' . $change['table'] . ' SET ' . implode(', ', $set)
            . ' WHERE ' . $change['id_column'] . ' = ' . $change['row_id'] . ' AND ' . implode(' AND ', $where);
    }

    /** @param list<string> $knownDefaults */
    public static function shouldRelinkLabel(string $current, string $key, array $knownDefaults): bool
    {
        return $current !== $key && in_array($current, $knownDefaults, true);
    }

    /**
     * @param array{name:mixed,title:mixed} $row
     * @param list<string>                  $defaultValues
     * @return list<string>
     */
    public static function labelColumns(array $row, string $key, array $defaultValues): array
    {
        $columns = [];
        foreach (['name', 'title'] as $column) {
            if (self::shouldRelinkLabel((string) ($row[$column] ?? ''), $key, $defaultValues)) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /** @param list<string> $defaultValues */
    public static function shouldMigrateConfigOption(
        string $currentLabel,
        string $optionValue,
        string $key,
        array $defaultValues,
    ): bool {
        if (self::shouldRelinkLabel($currentLabel, $key, $defaultValues)) {
            return true;
        }

        return $currentLabel !== $key
            && str_starts_with($key, '_XOOPS_EDITOR_')
            && $currentLabel === $optionValue;
    }

    /**
     * @param array<mixed> $configs
     * @return list<array{config_name:string,value:string,key:string,legacy_values:list<string>}>
     */
    public static function configOptionDefinitionsFromConfig(array $configs): array
    {
        $definitions = [];
        foreach ($configs as $config) {
            if (!is_array($config) || !isset($config['name']) || !is_array($config['options'] ?? null)) {
                continue;
            }
            foreach ($config['options'] as $key => $value) {
                $value = (string) $value;
                $stableKey = is_string($key) && XoopsLabelResolver::isToken($key)
                    ? $key
                    : (string) ($config['option_keys'][$value] ?? '');
                if (!XoopsLabelResolver::isToken($stableKey)) {
                    continue;
                }
                $definitions[] = [
                    'config_name' => (string) $config['name'],
                    'value' => $value,
                    'key' => $stableKey,
                    'legacy_values' => array_values(array_filter(
                        (array) ($config['option_legacy_labels'][$value] ?? []),
                        'is_string',
                    )),
                ];
            }
        }

        return $definitions;
    }

    /** @return list<array{config_name:string,value:string,key:string,legacy_values:list<string>}> */
    public static function coreConfigOptionDefinitions(): array
    {
        return self::CORE_CONFIG_OPTIONS;
    }

    /**
     * Build definitions for notification choices generated outside a module's config manifest.
     *
     * @param array<mixed> $notification
     * @return list<array{config_name:string,value:string,key:string,legacy_values:list<string>}>
     */
    public static function notificationOptionDefinitionsFromManifest(array $notification, string $dirname): array
    {
        $categories = [];
        foreach ((array) ($notification['category'] ?? []) as $category) {
            if (is_array($category) && isset($category['name'])) {
                $categories[(string) $category['name']] = $category;
            }
        }

        $definitions = [];
        foreach ((array) ($notification['event'] ?? []) as $event) {
            if (!is_array($event) || !isset($event['name'], $event['category'])) {
                continue;
            }
            $categoryName = (string) $event['category'];
            $category = $categories[$categoryName] ?? [];
            $key = (string) ($event['option_key'] ?? '');
            if (!XoopsLabelResolver::isToken($key)) {
                continue;
            }
            $definitions[] = [
                'config_name' => 'notification_events',
                'value' => $categoryName . '-' . (string) $event['name'],
                'key' => $key,
                'legacy_values' => array_values(array_unique(array_merge(
                    self::notificationLegacyValues(
                        $dirname,
                        (string) ($category['title_key'] ?? ''),
                        (string) ($event['title_key'] ?? $key),
                    ),
                    array_values(array_filter((array) ($event['option_legacy_labels'] ?? []), 'is_string')),
                ))),
            ];
        }

        foreach ($categories as $categoryName => $category) {
            $key = (string) ($category['bookmark_option_key'] ?? '');
            if (empty($category['allow_bookmark']) || !XoopsLabelResolver::isToken($key)) {
                continue;
            }
            $definitions[] = [
                'config_name' => 'notification_events',
                'value' => $categoryName . '-bookmark',
                'key' => $key,
                'legacy_values' => array_values(array_unique(array_merge(
                    self::notificationLegacyValues(
                        $dirname,
                        (string) ($category['title_key'] ?? ''),
                        '_NOT_BOOKMARK_NOTIFY',
                    ),
                    array_values(array_filter(
                        (array) ($category['bookmark_option_legacy_labels'] ?? []),
                        'is_string',
                    )),
                ))),
            ];
        }

        return $definitions;
    }

    /** @return list<string> */
    public static function labelValues(string $dirname, string $key): array
    {
        $values = [$key];
        foreach (self::moduleLanguageRoots($dirname) as $root) {
            $values = array_merge($values, self::parseCatalogValues($root, ['modinfo.php', 'blocks.php'], $key, $dirname));
        }

        if (str_starts_with($key, '_XOOPS_EDITOR_')) {
            foreach ((array) glob(XOOPS_ROOT_PATH . '/class/xoopseditor/*/language', GLOB_ONLYDIR) as $root) {
                $files = array_map('basename', (array) glob($root . '/*.php'));
                $values = array_merge($values, self::parseCatalogValues($root, $files, $key, ''));
            }
        }

        return array_values(array_unique($values));
    }

    /** @return list<string> */
    public static function profileLabelValues(string $key): array
    {
        $values = [$key];
        $files = match (true) {
            str_starts_with($key, '_US_') => [[XOOPS_ROOT_PATH . '/language', ['user.php']]],
            str_starts_with($key, '_NOT_') => [[XOOPS_ROOT_PATH . '/language', ['notification.php']]],
            in_array($key, ['_NESTED', '_FLAT', '_THREADED', '_OLDESTFIRST', '_NEWESTFIRST'], true)
                => [[XOOPS_ROOT_PATH . '/language', ['global.php']]],
            str_starts_with($key, '_PROFILE_MA_')
                => [[XOOPS_ROOT_PATH . '/modules/profile/language', ['main.php']]],
            default => [[XOOPS_ROOT_PATH . '/modules/profile/language', ['modinfo.php']]],
        };

        foreach ($files as [$root, $catalogs]) {
            $values = array_merge($values, self::parseCatalogValues($root, $catalogs, $key, 'profile'));
        }

        $stripped = array_map('strip_tags', $values);

        return array_values(array_unique(array_merge($values, $stripped)));
    }

    /** @return list<array{func_num:int,func_file:string,show_func:string,key:string,manifest_name:string}> */
    public static function blockDefinitions(string $dirname, ?XoopsModule $installed = null): array
    {
        $installed ??= self::installedModule($dirname);
        if (!$installed instanceof XoopsModule) {
            return [];
        }
        try {
            $blocks = $installed->getInfo('blocks');
        } catch (Throwable) {
            return [];
        }
        if (!is_array($blocks)) {
            return [];
        }

        // Recover exact source keys, including legacy names whose translated
        // values may also label unrelated menu entries in the same catalog.
        $declared = [];
        try {
            require_once __DIR__ . '/BlockLabelSourceMigration.php';
            $path = \Xmf\I18n\Security\PathGuard::resolve(XOOPS_ROOT_PATH, 'modules/'
                . \Xmf\I18n\Security\PathGuard::dirname($dirname) . '/xoops_version.php');
            if (is_file($path) && is_readable($path) && filesize($path) <= 1024 * 1024) {
                $declared = BlockLabelSourceMigration::parseBlocks(
                    (string) file_get_contents($path),
                    XoopsLabelResolver::moduleConstants($dirname),
                );
            }
        } catch (Throwable) {
            // Existing manifest mechanisms still supply standard-key definitions.
        }
        $definitions = [];
        foreach ($blocks as $funcNum => $block) {
            if (!is_array($block) || !isset($block['file'], $block['show_func'], $block['name'])) {
                continue;
            }
            $key = class_exists(\Xmf\I18n\Translator::class)
                ? \Xmf\I18n\Translator::keyFor((string) $block['name'], $dirname)
                : (string) $block['name'];
            $source = $declared[$funcNum] ?? null;
            if ($source !== null && !$source['literal']
                && $source['file'] === (string) $block['file']
                && $source['show_func'] === (string) $block['show_func']
                && in_array((string) $block['name'], self::labelValues($dirname, $source['name']), true)) {
                $key = $source['name'];
            }
            if (!XoopsLabelResolver::isToken($key, $dirname)) {
                continue;
            }
            $definitions[] = [
                'func_num' => (int) $funcNum,
                'func_file' => trim((string) $block['file']),
                'show_func' => trim((string) $block['show_func']),
                'key' => $key,
                'manifest_name' => (string) $block['name'],
            ];
        }

        return $definitions;
    }

    /** @return list<array{config_name:string,value:string,key:string,legacy_values:list<string>}> */
    public static function configOptionDefinitions(string $dirname, ?XoopsModule $installed = null): array
    {
        $installed ??= self::installedModule($dirname);
        if (!$installed instanceof XoopsModule) {
            return [];
        }
        try {
            $configs = $installed->getInfo('config');
        } catch (Throwable) {
            return [];
        }

        return is_array($configs) ? self::configOptionDefinitionsFromConfig($configs) : [];
    }

    /** @return list<array{config_name:string,value:string,key:string,legacy_values:list<string>}> */
    public static function notificationOptionDefinitions(string $dirname, ?XoopsModule $installed = null): array
    {
        $installed ??= self::installedModule($dirname);
        if (!$installed instanceof XoopsModule) {
            return [];
        }
        try {
            $notification = $installed->getInfo('notification');
        } catch (Throwable) {
            return [];
        }

        return is_array($notification)
            ? self::notificationOptionDefinitionsFromManifest($notification, $dirname)
            : [];
    }

    private function resetState(): void
    {
        $this->errors = [];
        $this->pending = 0;
        $this->changes = 0;
        $this->candidates = [];
    }

    private function run(bool $write): bool
    {
        $modulesState = $this->tableExists($this->db->prefix('modules'));
        if (null === $modulesState) {
            return $this->fail('Unable to inspect the modules table.');
        }
        if ($modulesState) {
            $modules = $this->installedModules();
            if (null === $modules) {
                return $this->fail('Unable to inspect installed modules.');
            }
            if (!$this->migrateModules($write, $modules)
                || !$this->migrateBlocks($write, $modules)
                || !$this->migrateConfigOptions($write, $modules)) {
                return false;
            }
        }

        return $this->migrateInstallDefaults($write) && $this->migrateProfile($write);
    }

    /**
     * Group names/descriptions and core site preferences that still hold the text an
     * installer wrote in its language. Relinked only when the text is exactly a shipped
     * translation of the key in some language pack; renamed or edited values stay.
     */
    private function migrateInstallDefaults(bool $write): bool
    {
        foreach (['groups', 'config'] as $table) {
            $state = $this->tableExists($this->db->prefix($table));
            if (null === $state) {
                return $this->fail('Unable to inspect the ' . $table . ' table.');
            }
            if (!$state) {
                return true;
            }
        }

        $groups = $this->db->prefix('groups');
        $result = $this->db->query('SELECT groupid, name, description FROM ' . $groups
            . ' WHERE groupid IN (' . implode(', ', array_keys(self::INSTALL_GROUPS)) . ')');
        if (!$this->validResult($result)) {
            return $this->fail('Unable to inspect stored group names.');
        }
        while (false !== ($row = $this->db->fetchArray($result))) {
            $assignments = [];
            foreach (self::INSTALL_GROUPS[(int) $row['groupid']] ?? [] as $column => $key) {
                if (self::shouldRelinkLabel((string) $row[$column], $key, self::knownValuesForKey('', $key))) {
                    $assignments[$column] = $key;
                }
            }
            if (!$this->writeAssignments($write, $groups, 'groupid', (int) $row['groupid'], $assignments, $row, 'system')) {
                return $this->fail('Unable to migrate a stored group name.');
            }
        }

        $config = $this->db->prefix('config');
        $result = $this->db->query('SELECT conf_id, conf_name, conf_value FROM ' . $config . ' WHERE conf_modid = 0 AND conf_name IN ('
            . implode(', ', array_map([$this->db, 'quote'], array_keys(self::INSTALL_CONFIG_VALUES))) . ')');
        if (!$this->validResult($result)) {
            return $this->fail('Unable to inspect stored site preferences.');
        }
        while (false !== ($row = $this->db->fetchArray($result))) {
            $key = self::INSTALL_CONFIG_VALUES[(string) $row['conf_name']] ?? null;
            if (null === $key || !self::shouldRelinkLabel((string) $row['conf_value'], $key, self::knownValuesForKey('', $key))) {
                continue;
            }
            if (!$this->writeAssignments($write, $config, 'conf_id', (int) $row['conf_id'], ['conf_value' => $key], $row, 'system')) {
                return $this->fail('Unable to migrate a stored site preference.');
            }
        }

        return true;
    }

    /** @param list<XoopsModule> $modules */
    private function migrateModules(bool $write, array $modules): bool
    {
        foreach ($modules as $module) {
            $dirname = (string) $module->getVar('dirname', 'n');
            try {
                $manifestName = (string) $module->getInfo('name');
            } catch (Throwable) {
                continue;
            }
            $key = class_exists(\Xmf\I18n\Translator::class)
                ? \Xmf\I18n\Translator::keyFor($manifestName, $dirname)
                : $manifestName;
            if (!XoopsLabelResolver::isToken($key)) {
                continue;
            }

            $values = self::labelValues($dirname, $key);
            $values[] = $manifestName;
            $currentName = method_exists($module, 'rawName')
                ? (string) $module->rawName('n')
                : (string) $module->getVar('name', 'n');
            if (!self::shouldRelinkLabel($currentName, $key, array_values(array_unique($values)))) {
                continue;
            }
            if (!$this->writeAssignments($write, $this->db->prefix('modules'), 'mid', (int) $module->getVar('mid'), ['name' => $key], ['name' => $currentName], $dirname)) {
                return $this->fail('Unable to migrate a stored module label.');
            }
        }

        return true;
    }

    /** @param list<XoopsModule> $modules */
    private function migrateBlocks(bool $write, array $modules): bool
    {
        $state = $this->tableExists($this->db->prefix('newblocks'));
        if (null === $state) {
            return $this->fail('Unable to inspect the blocks table.');
        }
        if (!$state) {
            return true;
        }

        foreach ($modules as $module) {
            $dirname = (string) $module->getVar('dirname', 'n');
            foreach (self::blockDefinitions($dirname, $module) as $definition) {
                $values = self::labelValues($dirname, $definition['key']);
                if ('' !== $definition['manifest_name']) {
                    $values[] = $definition['manifest_name'];
                }
                $sql = 'SELECT bid, name, title FROM ' . $this->db->prefix('newblocks')
                    . ' WHERE dirname = ' . $this->db->quote($dirname)
                    . ' AND func_num = ' . $definition['func_num']
                    . ' AND show_func = ' . $this->db->quote($definition['show_func'])
                    . ' AND func_file = ' . $this->db->quote($definition['func_file']);
                $result = $this->db->query($sql);
                if (!$this->validResult($result)) {
                    return $this->fail('Unable to inspect stored block labels for ' . $dirname . '.');
                }
                while (false !== ($row = $this->db->fetchArray($result))) {
                    $columns = self::labelColumns($row, $definition['key'], array_values(array_unique($values)));
                    if ([] === $columns) {
                        continue;
                    }
                    $assignments = array_fill_keys($columns, $definition['key']);
                    if (!$this->writeAssignments($write, $this->db->prefix('newblocks'), 'bid', (int) $row['bid'], $assignments, $row, $dirname)) {
                        return $this->fail('Unable to migrate a stored block label for ' . $dirname . '.');
                    }
                }
            }
        }

        return true;
    }

    /** @param list<XoopsModule> $modules */
    private function migrateConfigOptions(bool $write, array $modules): bool
    {
        foreach (['config', 'configoption'] as $table) {
            $state = $this->tableExists($this->db->prefix($table));
            if (null === $state) {
                return $this->fail('Unable to inspect the ' . $table . ' table.');
            }
            if (!$state) {
                return true;
            }
        }

        if (!$this->migrateConfigOptionSet(0, 'system', self::coreConfigOptionDefinitions(), $write)) {
            return false;
        }

        foreach ($modules as $installed) {
            $dirname = (string) $installed->getVar('dirname', 'n');
            $definitions = array_merge(
                self::configOptionDefinitions($dirname, $installed),
                self::notificationOptionDefinitions($dirname, $installed),
            );
            if (!$this->migrateConfigOptionSet((int) $installed->getVar('mid'), $dirname, $definitions, $write)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<array{config_name:string,value:string,key:string,legacy_values:list<string>}> $definitions
     */
    private function migrateConfigOptionSet(int $moduleId, string $dirname, array $definitions, bool $write): bool
    {
        foreach ($definitions as $definition) {
            $values = array_values(array_unique(array_merge(
                self::knownValuesForKey($dirname, $definition['key']),
                $definition['legacy_values'],
            )));
            $sql = 'SELECT o.confop_id, o.confop_name FROM ' . $this->db->prefix('configoption') . ' o'
                . ' INNER JOIN ' . $this->db->prefix('config') . ' c ON c.conf_id = o.conf_id'
                . ' WHERE c.conf_modid = ' . $moduleId
                . ' AND c.conf_name = ' . $this->db->quote($definition['config_name'])
                . ' AND o.confop_value = ' . $this->db->quote($definition['value']);
            $result = $this->db->query($sql);
            if (!$this->validResult($result)) {
                return $this->fail('Unable to inspect stored configuration-option labels for ' . $dirname . '.');
            }
            while (false !== ($row = $this->db->fetchArray($result))) {
                if (!self::shouldMigrateConfigOption(
                    (string) $row['confop_name'],
                    $definition['value'],
                    $definition['key'],
                    $values,
                )) {
                    continue;
                }
                if (!$this->writeAssignments($write, $this->db->prefix('configoption'), 'confop_id', (int) $row['confop_id'], ['confop_name' => $definition['key']], $row, $dirname)) {
                    return $this->fail('Unable to migrate a stored configuration-option label for ' . $dirname . '.');
                }
            }
        }

        return true;
    }

    private function migrateProfile(bool $write): bool
    {
        $fieldTable = $this->db->prefix('profile_field');
        $state = $this->tableExists($fieldTable);
        if (null === $state) {
            return $this->fail('Unable to inspect Profile label tables.');
        }
        if ($state && !$this->migrateProfileFields($fieldTable, $write)) {
            return false;
        }

        $categoryTable = $this->db->prefix('profile_category');
        $state = $this->tableExists($categoryTable);
        if (null === $state) {
            return $this->fail('Unable to inspect Profile category labels.');
        }
        if ($state && !$this->migrateProfileOrdinals(
            $categoryTable,
            'cat_id',
            'cat_weight',
            'cat_title',
            self::PROFILE_CATEGORIES,
            $write,
        )) {
            return false;
        }

        $stepTable = $this->db->prefix('profile_regstep');
        $state = $this->tableExists($stepTable);
        if (null === $state) {
            return $this->fail('Unable to inspect Profile registration-step labels.');
        }

        return !$state || $this->migrateProfileOrdinals(
            $stepTable,
            'step_id',
            'step_order',
            'step_name',
            self::PROFILE_STEPS,
            $write,
        );
    }

    private function migrateProfileFields(string $table, bool $write): bool
    {
        foreach (self::PROFILE_FIELDS as $fieldName => [$titleKey, $descriptionKey]) {
            $sql = 'SELECT field_id, field_title, field_description, field_options FROM ' . $table
                . ' WHERE field_name = ' . $this->db->quote($fieldName);
            $result = $this->db->query($sql);
            if (!$this->validResult($result)) {
                return $this->fail('Unable to inspect Profile field label ' . $fieldName . '.');
            }
            $row = $this->db->fetchArray($result);
            if (false === $row) {
                continue;
            }

            $assignments = [];
            if (self::shouldRelinkLabel((string) $row['field_title'], $titleKey, self::profileLabelValues($titleKey))) {
                $assignments['field_title'] = $titleKey;
            }
            if ('' !== $descriptionKey && self::shouldRelinkLabel(
                (string) $row['field_description'],
                $descriptionKey,
                self::profileLabelValues($descriptionKey),
            )) {
                $assignments['field_description'] = $descriptionKey;
            }

            if (isset(self::PROFILE_OPTIONS[$fieldName])) {
                $currentOptions = self::decodeOptions($row['field_options']);
                if (is_array($currentOptions)) {
                    $updatedOptions = $currentOptions;
                    foreach (self::PROFILE_OPTIONS[$fieldName] as $value => $key) {
                        if (array_key_exists($value, $currentOptions) && self::shouldRelinkLabel(
                            (string) $currentOptions[$value],
                            $key,
                            self::profileLabelValues($key),
                        )) {
                            $updatedOptions[$value] = $key;
                        }
                    }
                    if ($updatedOptions !== $currentOptions) {
                        $assignments['field_options'] = serialize($updatedOptions);
                    }
                }
            }

            if (!$this->writeAssignments($write, $table, 'field_id', (int) $row['field_id'], $assignments, $row, 'profile')) {
                return $this->fail('Unable to migrate Profile field label ' . $fieldName . '.');
            }
        }

        return true;
    }

    /** @param array<int,string> $map */
    private function migrateProfileOrdinals(
        string $table,
        string $idColumn,
        string $ordinalColumn,
        string $labelColumn,
        array $map,
        bool $write,
    ): bool {
        foreach ($map as $ordinal => $key) {
            // Ordinals can be shared by administrator-created rows. Classify every
            // row and write only when exactly one row is recognisably the shipped
            // default. Zero or multiple candidates are preserved as custom/ambiguous.
            $sql = 'SELECT ' . $idColumn . ', ' . $labelColumn . ' FROM ' . $table
                . ' WHERE ' . $ordinalColumn . ' = ' . $ordinal;
            $result = $this->db->query($sql);
            if (!$this->validResult($result)) {
                return $this->fail('Unable to inspect Profile structural label ' . $ordinal . '.');
            }
            $candidates = [];
            $knownDefaults = self::profileLabelValues($key);
            while (false !== ($row = $this->db->fetchArray($result))) {
                if (self::shouldRelinkLabel((string) $row[$labelColumn], $key, $knownDefaults)) {
                    $candidates[] = $row;
                }
            }
            if (1 !== count($candidates)) {
                continue;
            }
            $row = $candidates[0];
            if (!$this->writeAssignments(
                $write,
                $table,
                $idColumn,
                (int) $row[$idColumn],
                [$labelColumn => $key],
                $row,
                'profile',
            )) {
                return $this->fail('Unable to migrate Profile structural label ' . $ordinal . '.');
            }
        }

        return true;
    }

    /** @param array<string,string> $assignments */
    private function writeAssignments(bool $write, string $table, string $idColumn, int $id, array $assignments, array $row, string $dirname): bool
    {
        if ([] === $assignments) {
            return true;
        }
        $before = [];
        foreach ($assignments as $column => $_) {
            $before[$column] = (string) $row[$column];
        }
        $change = ['table' => $table, 'id_column' => $idColumn, 'row_id' => $id, 'before' => $before, 'after' => $assignments, 'dirname' => $dirname];
        $change['id'] = hash('sha256', json_encode($change, JSON_THROW_ON_ERROR));
        $this->candidates[$change['id']] = $change;
        ++$this->pending;
        if (!$write) {
            return true;
        }
        if (!$this->db->exec($this->changeSql($change))) {
            return false;
        }
        ++$this->changes;

        return true;
    }

    private function tableExists(string $table): ?bool
    {
        $sql = 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = ' . $this->db->quote($table);
        $result = $this->db->query($sql);
        if (!$this->validResult($result)) {
            return null;
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) && (int) $row[0] > 0;
    }

    private function validResult(mixed $result): bool
    {
        return $this->db->isResultSet($result) && $result instanceof mysqli_result;
    }

    private function fail(string $message): false
    {
        $this->errors[] = $message;

        return false;
    }

    /** @return list<string> */
    private static function knownValuesForKey(string $dirname, string $key): array
    {
        if (str_starts_with($key, '_DEFAULT_')) {
            return array_values(array_unique(array_merge(
                [$key],
                self::parseCatalogValues(XOOPS_ROOT_PATH . '/language', ['defaults.php'], $key, ''),
            )));
        }
        if (str_starts_with($key, '_MD_AM_')) {
            return array_values(array_unique(array_merge(
                [$key],
                self::parseCatalogValues(
                    XOOPS_ROOT_PATH . '/modules/system/language',
                    ['admin/preferences.php'],
                    $key,
                    'system',
                ),
            )));
        }
        if (str_starts_with($key, '_US_') || str_starts_with($key, '_NOT_')) {
            return self::profileLabelValues($key);
        }

        return self::labelValues($dirname, $key);
    }

    /** @return list<string> */
    private static function notificationLegacyValues(string $dirname, string $categoryKey, string $eventKey): array
    {
        if (!XoopsLabelResolver::isToken($categoryKey) || !XoopsLabelResolver::isToken($eventKey)) {
            return [];
        }
        $values = [];
        foreach (self::knownValuesForKey($dirname, $categoryKey) as $categoryLabel) {
            foreach (self::knownValuesForKey($dirname, $eventKey) as $eventLabel) {
                $values[] = $categoryLabel . ' : ' . $eventLabel;
            }
        }

        return array_values(array_unique($values));
    }

    private static function installedModule(string $dirname): ?XoopsModule
    {
        if (!function_exists('xoops_getHandler')) {
            return null;
        }
        try {
            $handler = xoops_getHandler('module');
            $module = is_object($handler) ? $handler->getByDirname($dirname) : null;
        } catch (Throwable) {
            return null;
        }

        return $module instanceof XoopsModule ? $module : null;
    }

    /** @return list<XoopsModule>|null */
    private function installedModules(): ?array
    {
        if (!function_exists('xoops_getHandler')) {
            return null;
        }
        try {
            $handler = xoops_getHandler('module');
            $modules = is_object($handler) ? $handler->getObjects() : null;
        } catch (Throwable) {
            return null;
        }
        if (!is_array($modules)) {
            return null;
        }

        return array_values(array_filter(
            $modules,
            static fn (mixed $module): bool => $module instanceof XoopsModule,
        ));
    }

    /** @return list<string> */
    private static function moduleLanguageRoots(string $dirname): array
    {
        $roots = [XOOPS_ROOT_PATH . '/modules/' . $dirname . '/language'];
        if (defined('XOOPS_PATH')) {
            $trusted = XOOPS_PATH . '/modules/' . $dirname . '/language';
            if (!in_array($trusted, $roots, true)) {
                $roots[] = $trusted;
            }
        }

        return $roots;
    }

    /**
     * Parse every language folder without executing language-pack PHP.
     *
     * @param list<string> $filenames
     * @return list<string>
     */
    private static function parseCatalogValues(string $root, array $filenames, string $key, string $dirname): array
    {
        if (!class_exists(\Xmf\I18n\Parser\LegacyDefineParser::class)) {
            return [];
        }
        $parser = new \Xmf\I18n\Parser\LegacyDefineParser();
        $values = [];
        $folders = is_dir($root) ? (array) glob($root . '/*', GLOB_ONLYDIR) : [];
        // Editor catalogs are stored directly under editor/language/*.php,
        // while core/module catalogs use language/{folder}/*.php.
        $folders[] = $root;
        foreach (array_values(array_unique($folders)) as $folder) {
            foreach ($filenames as $filename) {
                $path = $folder . '/' . $filename;
                if (!is_file($path)) {
                    continue;
                }
                try {
                    $entries = self::$parsedCatalogs['legacy:' . $path] ??= $parser->parseFile($path);
                    if ('' !== $dirname && is_readable($path)) {
                        $scope = '_MI_' . strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $dirname));
                        if (str_starts_with($key, $scope)) {
                            $suffix = substr($key, strlen($scope));
                            $source = (string) file_get_contents($path);
                            $pattern = '/\\$constpref\\s*\\.\\s*([\'\"])' . preg_quote($suffix, '/') . '\\1/';
                            $substituted = preg_replace($pattern, var_export($key, true), $source);
                            if (is_string($substituted) && $substituted !== $source) {
                                $entries = array_merge($entries, $parser->parseString($substituted));
                            }
                        }
                    }
                    foreach ($entries as $entry) {
                        if ($entry->key === $key) {
                            $values[] = $entry->value;
                            break;
                        }
                    }
                } catch (Throwable) {
                }
            }
        }

        if (class_exists(\Xmf\I18n\Parser\ArrayCatalogParser::class)) {
            $parser = new \Xmf\I18n\Parser\ArrayCatalogParser();
            $modernRoot = dirname($root) . '/locale';
            foreach ((array) glob($modernRoot . '/*', GLOB_ONLYDIR) as $folder) {
                foreach ($filenames as $filename) {
                    $filename = str_replace('\\', '/', $filename);
                    $path     = $folder . '/' . $filename;
                    if (!is_file($path) && str_contains($filename, '/')) {
                        $path = $folder . '/' . explode('/', $filename, 2)[0] . '.php';
                    }
                    // All texts of a module can be in one file, grouped by language file.
                    foreach ([$path => null, $folder . '/texts.php' => substr($filename, 0, -4)] as $file => $group) {
                        if (!is_file($file)) {
                            continue;
                        }
                        try {
                            $entries = self::$parsedCatalogs['array:' . $file] ??= $parser->parseFile($file);
                            $entries = null === $group ? $entries : ($entries[$group] ?? []);
                            if (is_string($entries[$key] ?? null)) {
                                $values[] = $entries[$key];
                            }
                        } catch (Throwable) {
                            // A file that cannot be read has no texts.
                        }
                    }
                }
            }
        }

        return $values;
    }

    /** @return array<mixed>|null */
    private static function decodeOptions(mixed $stored): ?array
    {
        if (is_array($stored)) {
            return $stored;
        }
        if (!is_string($stored) || '' === $stored) {
            return null;
        }
        $decoded = @unserialize($stored, ['allowed_classes' => false]);

        return is_array($decoded) ? $decoded : null;
    }
}
