<?php

declare(strict_types=1);

defined('XOOPS_ROOT_PATH') || exit('Restricted access');

use Xmf\I18n\Xoops\Registry\LocaleRegistry;
use Xmf\I18n\Xoops\Registry\LocaleRow;

/**
 * Idempotent multilingual schema bootstrap shared by System update and the
 * Languages control panel's explicit repair action.
 */
final class LanguageSchemaManager
{
    public function __construct(
        private readonly XoopsMySQLDatabase $db,
        private readonly string $rootPath,
        private readonly string $varPath = '',
    ) {
    }

    /**
     * @return array{locales_created:bool,overrides_created:bool,user_column_added:bool,locales_seeded:int}
     */
    public function ensure(string $configuredFolder): array
    {
        $localesCreated = $this->ensureLocalesTable();
        $overridesCreated = $this->ensureOverridesTable();
        $userColumnAdded = $this->ensureUserLanguageColumn();
        $seeded = $this->seedInstalledLocales(strtolower($configuredFolder));

        return [
            'locales_created' => $localesCreated,
            'overrides_created' => $overridesCreated,
            'user_column_added' => $userColumnAdded,
            'locales_seeded' => $seeded,
        ];
    }

    public function isReady(): bool
    {
        return $this->tableExists($this->db->prefix('i18n_locales'))
            && $this->tableExists($this->db->prefix('i18n_overrides'))
            && $this->columnExists($this->db->prefix('users'), 'user_language');
    }

    private function ensureLocalesTable(): bool
    {
        $table = $this->db->prefix('i18n_locales');
        if ($this->tableExists($table)) {
            return false;
        }
        $sql = 'CREATE TABLE `' . $table . '` ('
             . ' locale_id int unsigned NOT NULL auto_increment,'
             . " tag varchar(35) NOT NULL default '',"
             . " legacy_folder varchar(50) NOT NULL default '',"
             . " native_name varchar(100) NOT NULL default '',"
             . " english_name varchar(100) NOT NULL default '',"
             . " direction char(3) NOT NULL default 'ltr',"
             . " charset varchar(20) NOT NULL default 'UTF-8',"
             . " fallback_tag varchar(35) NOT NULL default '',"
             . " is_enabled tinyint(1) unsigned NOT NULL default '1',"
             . " is_default tinyint(1) unsigned NOT NULL default '0',"
             . " weight smallint unsigned NOT NULL default '0',"
             . " flag_image varchar(100) NOT NULL default '',"
             . " pack_version varchar(20) NOT NULL default '',"
             . " coverage tinyint unsigned NOT NULL default '0',"
             . ' PRIMARY KEY (locale_id),'
             . ' UNIQUE KEY uq_i18n_locales_tag (tag),'
             . ' UNIQUE KEY uq_i18n_locales_folder (legacy_folder),'
             . ' KEY idx_i18n_locales_enabled_weight (is_enabled, weight)'
             . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $this->execOrFail($sql, 'Could not create the locale registry.');

        return true;
    }

    private function ensureOverridesTable(): bool
    {
        $table = $this->db->prefix('i18n_overrides');
        if ($this->tableExists($table)) {
            return false;
        }
        $sql = 'CREATE TABLE `' . $table . '` ('
             . ' override_id int unsigned NOT NULL auto_increment,'
             . " dirname varchar(50) NOT NULL default '',"
             . " domain varchar(32) NOT NULL default 'main',"
             . " msg_key varchar(191) NOT NULL default '',"
             . " locale varchar(35) NOT NULL default '',"
             . ' value mediumtext NOT NULL,'
             . " updated int unsigned NOT NULL default '0',"
             . " updated_by int unsigned NOT NULL default '0',"
             . ' PRIMARY KEY (override_id),'
             . ' UNIQUE KEY uq_i18n_override (dirname, domain, msg_key, locale),'
             . ' KEY idx_i18n_overrides_locale_dirname (locale, dirname)'
             . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $this->execOrFail($sql, 'Could not create the translation override store.');

        return true;
    }

    private function ensureUserLanguageColumn(): bool
    {
        $table = $this->db->prefix('users');
        if ($this->columnExists($table, 'user_language')) {
            return false;
        }
        $this->execOrFail(
            'ALTER TABLE `' . $table . "` ADD user_language varchar(35) NOT NULL default '' AFTER timezone_offset",
            'Could not add the user language preference.',
        );

        return true;
    }

    private function seedInstalledLocales(string $configuredFolder): int
    {
        $registry = new LocaleRegistry($this->db);
        $weight = 0;
        $knownFolders = [];
        $knownTags = [];
        foreach ($registry->all() as $row) {
            $weight = max($weight, $row->weight);
            $knownFolders[$row->legacyFolder] = true;
            $knownTags[$row->tag] = true;
        }
        $seeded = 0;
        $packs = $this->installedPacks();
        foreach (InstalledLanguagePackDiscovery::rowsWithBetterNames($registry->all(), $packs) as $row) {
            if (!$registry->upsert($row)) {
                throw new RuntimeException('Could not name a registered locale.');
            }
        }
        foreach ($packs as $pack) {
            if (isset($knownFolders[$pack['folder']]) || isset($knownTags[$pack['tag']])) {
                continue;
            }
            $weight += 10;
            if (!$registry->upsert(new LocaleRow(
                0,
                $pack['tag'],
                $pack['folder'],
                $pack['native_name'],
                $pack['english_name'],
                $pack['direction'],
                'UTF-8',
                $pack['fallback_tag'],
                true,
                false,
                $weight,
                '',
                $pack['pack_version'],
                $pack['coverage'],
            ))) {
                throw new RuntimeException('Could not seed an installed locale.');
            }
            $knownFolders[$pack['folder']] = true;
            $knownTags[$pack['tag']] = true;
            ++$seeded;
        }

        $default = $registry->defaultRow();
        if (null === $default || !$default->isEnabled) {
            $candidate = $registry->byFolder($configuredFolder)
                ?? $registry->byFolder('english')
                ?? ($registry->enabled()[0] ?? null);
            if (null !== $candidate && !$registry->setDefault($candidate->tag)) {
                throw new RuntimeException('Could not seed the default locale.');
            }
        }

        return $seeded;
    }

    /** @return list<array{tag:string,folder:string,native_name:string,english_name:string,direction:string,fallback_tag:string,pack_version:string,coverage:int}> */
    private function installedPacks(): array
    {
        $varPath = '' !== $this->varPath
            ? $this->varPath
            : (defined('XOOPS_VAR_PATH') ? (string) XOOPS_VAR_PATH : sys_get_temp_dir());
        return (new InstalledLanguagePackDiscovery($this->rootPath, $varPath))->all();
    }

    private function tableExists(string $table): bool
    {
        $sql = 'SELECT COUNT(*) FROM information_schema.TABLES'
             . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ' . $this->db->quote($table);
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof mysqli_result)) {
            throw new RuntimeException('Could not inspect the multilingual database schema.');
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) && (int) ($row[0] ?? 0) > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $sql = 'SELECT COUNT(*) FROM information_schema.COLUMNS'
             . ' WHERE TABLE_SCHEMA = DATABASE()'
             . ' AND TABLE_NAME = ' . $this->db->quote($table)
             . ' AND COLUMN_NAME = ' . $this->db->quote($column);
        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof mysqli_result)) {
            throw new RuntimeException('Could not inspect the multilingual database columns.');
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) && (int) ($row[0] ?? 0) > 0;
    }

    private function execOrFail(string $sql, string $message): void
    {
        if (false === $this->db->exec($sql)) {
            throw new RuntimeException($message);
        }
    }
}
