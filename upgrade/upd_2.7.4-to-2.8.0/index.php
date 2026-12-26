<?php

declare(strict_types=1);

/*
 * You may not change or alter any portion of this comment or credits
 * of supporting developers from this source code or any supporting source code
 * which is considered copyrighted (c) material of the original comment or credit authors.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 */

use Xmf\I18n\Direction;
use Xmf\I18n\Locale\LegacyCodes;
use Xoops\Upgrade\UpgradeControl;
use Xoops\Upgrade\XoopsUpgrade;

$labelResolverPath = XOOPS_ROOT_PATH . '/class/language/LabelResolver.php';
$labelMigratorPath = XOOPS_ROOT_PATH . '/class/language/DatabaseLabelMigrator.php';
if (!is_file($labelResolverPath)) {
    // Isolated tests can run from either the distribution or deployed copy.
    $sourceRoot = dirname(__DIR__, 2);
    if (!is_file($sourceRoot . '/class/language/LabelResolver.php')) {
        $sourceRoot .= '/htdocs';
    }
    $labelResolverPath = $sourceRoot . '/class/language/LabelResolver.php';
    $labelMigratorPath = $sourceRoot . '/class/language/DatabaseLabelMigrator.php';
}
require_once $labelResolverPath;
require_once $labelMigratorPath;

/**
 * Upgrade from 2.7.4 to 2.8.0
 *
 * Carries the P3 multilingual schema additions that a fresh install already gets from
 * install/sql/mysql.structure.sql. Without this patch an upgraded site silently diverges
 * from a freshly installed one.
 *
 * Tasks (all idempotent, order irrelevant):
 *  1. i18nlocales   — create i18n_locales and seed one row per legacy language folder.
 *  2. i18noverrides — create i18n_overrides (starts empty; admin-authored content only).
 *  3. userlanguage  — add users.user_language.
 *  4. labelkeys     — relink known shipped labels through the shared migration service.
 *  5. admintheme    — sites with a removed admin theme (Transition, Dark) get Modern.
 *  6. sessiondata   — a session can hold more than 64 KB.
 *  7. adminsession  — add the preference for the sign-in time of administrators.
 *
 * @category     Upgrade
 * @copyright    (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license      GNU GPL 2 (https://www.gnu.org/licenses/gpl-2.0.html)
 * @package      XOOPS
 * @link         https://xoops.org
 * @since        2.8.0
 * @author       XOOPS Team
 */
class Upgrade_280 extends XoopsUpgrade
{
    /**
     * @param XoopsMySQLDatabase $db      database connection
     * @param UpgradeControl     $control upgrade control instance
     */
    public function __construct(XoopsMySQLDatabase $db, UpgradeControl $control)
    {
        parent::__construct($db, $control, basename(__DIR__));
        $this->tasks = [
            'i18nlocales',
            'i18noverrides',
            'userlanguage',
            'labelkeys',
            'admintheme',
            'sessiondata',
            'adminsession',
        ];
        $this->usedFiles = [];
    }

    // =========================================================================
    // Task 1: i18nlocales
    // =========================================================================

    /**
     * Does the i18n_locales table exist?
     *
     * @return bool true when the table is present
     */
    public function check_i18nlocales(): bool
    {
        return true === $this->tableExists($this->db->prefix('i18n_locales'));
    }

    /**
     * Create i18n_locales if absent, then (re-)seed one row per legacy language folder.
     *
     * INSERT IGNORE against the UNIQUE KEY on `tag` makes re-seeding a no-op, so this is
     * safe to run on every upgrade pass — a created-but-empty registry table is a worse
     * first-run experience than a seeded one (L-p3-decisions Q5).
     *
     * @return bool true when the table exists afterwards
     */
    public function apply_i18nlocales(): bool
    {
        $table  = $this->db->prefix('i18n_locales');
        $exists = $this->tableExists($table);

        if (null === $exists) {
            $this->warnUnreadableSchema($table);

            return false;
        }

        if (!$exists) {
            $sql = 'CREATE TABLE `' . $table . '` ('
                 . '  locale_id int unsigned NOT NULL auto_increment,'
                 . "  tag varchar(35) NOT NULL default '',"
                 . "  legacy_folder varchar(50) NOT NULL default '',"
                 . "  native_name varchar(100) NOT NULL default '',"
                 . "  english_name varchar(100) NOT NULL default '',"
                 . "  direction char(3) NOT NULL default 'ltr',"
                 . "  charset varchar(20) NOT NULL default 'UTF-8',"
                 . "  fallback_tag varchar(35) NOT NULL default '',"
                 . "  is_enabled tinyint(1) unsigned NOT NULL default '1',"
                 . "  is_default tinyint(1) unsigned NOT NULL default '0',"
                 . "  weight smallint unsigned NOT NULL default '0',"
                 . "  flag_image varchar(100) NOT NULL default '',"
                 . "  pack_version varchar(20) NOT NULL default '',"
                 . "  coverage tinyint unsigned NOT NULL default '0',"
                 . '  PRIMARY KEY  (locale_id),'
                 . '  UNIQUE KEY uq_i18n_locales_tag (tag),'
                 . '  UNIQUE KEY uq_i18n_locales_folder (legacy_folder),'
                 . '  KEY idx_i18n_locales_enabled_weight (is_enabled, weight)'
                 . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

            if (false === $this->db->exec($sql)) {
                return false;
            }
        }

        $this->seedLocales($table);

        return true === $this->tableExists($table);
    }

    /**
     * Seed one row per legacy /language/{folder}/ directory found on disk.
     *
     * Silently does nothing when the language root cannot be scanned (e.g. an isolated
     * test environment with no /language tree) rather than letting opendir() warn.
     *
     * @param  string $table fully prefixed i18n_locales table name
     * @return void
     */
    private function seedLocales(string $table): void
    {
        $languageRoot = XOOPS_ROOT_PATH . '/language/';
        if (!is_dir($languageRoot)) {
            return;
        }

        $currentLanguage = $GLOBALS['xoopsConfig']['language'] ?? '';

        foreach (\XoopsLists::getDirListAsArray($languageRoot) as $folder) {
            $tag       = LegacyCodes::toTag($folder) ?? LegacyCodes::syntheticTag($folder);
            $direction = Direction::isRtl($tag) ? 'rtl' : 'ltr';
            $isDefault = ($folder === $currentLanguage) ? 1 : 0;

            // The update of the System module replaces this with the name from the pack.
            $name = match ($folder) {
                'schinese' => 'Chinese (Simplified)',
                'tchinese' => 'Chinese (Traditional)',
                default    => ucwords(str_replace(['_', '-'], ' ', $folder)),
            };

            $sql = 'INSERT IGNORE INTO `' . $table . '`'
                 . ' (tag, legacy_folder, native_name, english_name, direction, is_default, weight)'
                 . ' VALUES (' . $this->db->quote($tag) . ','
                 . ' ' . $this->db->quote($folder) . ','
                 . ' ' . $this->db->quote($name) . ','
                 . ' ' . $this->db->quote($name) . ','
                 . ' ' . $this->db->quote($direction) . ','
                 . ' ' . $isDefault . ', 0)';

            if (false !== $this->db->exec($sql)) {
                $this->logSuccess('Seeded locale row for %s (%s).', $folder, $tag);
            }
        }
    }

    // =========================================================================
    // Task 2: i18noverrides
    // =========================================================================

    /**
     * Does the i18n_overrides table exist?
     *
     * @return bool true when the table is present
     */
    public function check_i18noverrides(): bool
    {
        return true === $this->tableExists($this->db->prefix('i18n_overrides'));
    }

    /**
     * Create i18n_overrides if absent. Starts empty — rows are admin-authored only.
     *
     * @return bool true when the table exists afterwards
     */
    public function apply_i18noverrides(): bool
    {
        $table  = $this->db->prefix('i18n_overrides');
        $exists = $this->tableExists($table);

        if (null === $exists) {
            $this->warnUnreadableSchema($table);

            return false;
        }

        if (!$exists) {
            $sql = 'CREATE TABLE `' . $table . '` ('
                 . '  override_id int unsigned NOT NULL auto_increment,'
                 . "  dirname varchar(50) NOT NULL default '',"
                 . "  domain varchar(32) NOT NULL default 'main',"
                 . "  msg_key varchar(191) NOT NULL default '',"
                 . "  locale varchar(35) NOT NULL default '',"
                 . '  value mediumtext NOT NULL,'
                 . "  updated int unsigned NOT NULL default '0',"
                 . "  updated_by int unsigned NOT NULL default '0',"
                 . '  PRIMARY KEY  (override_id),'
                 . '  UNIQUE KEY uq_i18n_override (dirname, domain, msg_key, locale),'
                 . '  KEY idx_i18n_overrides_locale_dirname (locale, dirname)'
                 . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

            if (false === $this->db->exec($sql)) {
                return false;
            }
        }

        return true === $this->tableExists($table);
    }

    // =========================================================================
    // Task 3: userlanguage
    // =========================================================================

    /**
     * Does users.user_language exist?
     *
     * @return bool true when the column is present
     */
    public function check_userlanguage(): bool
    {
        return true === $this->columnExists($this->db->prefix('users'), 'user_language');
    }

    /**
     * Add users.user_language if absent. Does NOT convert users to InnoDB — a MyISAM
     * to InnoDB migration on a live site is a separate, deliberate decision and is
     * explicitly out of P3 scope (L-p3-decisions Q6).
     *
     * @return bool true when the column exists afterwards
     */
    public function apply_userlanguage(): bool
    {
        $table  = $this->db->prefix('users');
        $exists = $this->columnExists($table, 'user_language');

        if (null === $exists) {
            $this->warnUnreadableSchema($table, 'user_language');

            return false;
        }

        if (!$exists) {
            $sql = 'ALTER TABLE `' . $table . '`'
                 . " ADD COLUMN `user_language` varchar(35) NOT NULL default '' AFTER `theme`";

            if (false === $this->db->exec($sql)) {
                return false;
            }
        }

        return true === $this->columnExists($table, 'user_language');
    }

    // =========================================================================
    // Task 4: labelkeys
    // =========================================================================

    /** Is every safely identifiable database label already stored as its stable key? */
    public function check_labelkeys(): bool
    {
        $migrator = new DatabaseLabelMigrator($this->db);

        return $migrator->isComplete();
    }

    /** Relink shipped defaults while preserving administrator-authored literals. */
    public function apply_labelkeys(): bool
    {
        $migrator = new DatabaseLabelMigrator($this->db);

        return $migrator->migrate();
    }

    // =========================================================================
    // Task 5: admintheme
    // =========================================================================

    /** Admin themes that 2.8.0 no longer contains. */
    private const RETIRED_ADMIN_THEMES = ['dark', 'transition'];

    /**
     * Does the site use an admin theme that still exists?
     *
     * @return bool false also when the preference cannot be read
     */
    public function check_admintheme(): bool
    {
        $result = $this->db->query('SELECT conf_value FROM ' . $this->db->prefix('config') . ' WHERE ' . self::adminThemePreference());
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return false;
        }
        $row = $this->db->fetchRow($result);

        return !is_array($row) || !in_array((string) $row[0], self::RETIRED_ADMIN_THEMES, true);
    }

    /** Select Modern in place of a removed theme. Any other choice of the site stays. */
    public function apply_admintheme(): bool
    {
        $themes = implode(', ', array_map($this->db->quote(...), self::RETIRED_ADMIN_THEMES));
        $sql    = 'UPDATE ' . $this->db->prefix('config') . ' SET conf_value = ' . $this->db->quote('modern')
                . ' WHERE ' . self::adminThemePreference() . ' AND conf_value IN (' . $themes . ')';

        return false !== $this->db->exec($sql) && $this->check_admintheme();
    }

    /** A module can have a preference of the same name, so the core is part of the condition. */
    private static function adminThemePreference(): string
    {
        return "conf_modid = 0 AND conf_name = 'cpanel'";
    }

    // =========================================================================
    // Task 6: sessiondata
    // =========================================================================

    /**
     * Can a session hold more than 64 KB?
     *
     * @return bool false also when the column cannot be read
     */
    public function check_sessiondata(): bool
    {
        return in_array($this->sessionDataType(), ['mediumtext', 'longtext'], true);
    }

    /** Make the column larger. Its contents stay. */
    public function apply_sessiondata(): bool
    {
        $table = $this->db->prefix('session');
        $type  = $this->sessionDataType();
        if (null === $type) {
            $this->warnUnreadableSchema($table, 'sess_data');

            return false;
        }
        if (!$this->check_sessiondata() && false === $this->db->exec('ALTER TABLE `' . $table . '` MODIFY `sess_data` mediumtext')) {
            return false;
        }

        return $this->check_sessiondata();
    }

    /** @return string|null type in lower case, null when it cannot be read */
    private function sessionDataType(): ?string
    {
        $result = $this->db->query('SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
            . ' AND TABLE_NAME = ' . $this->db->quote($this->db->prefix('session')) . " AND COLUMN_NAME = 'sess_data'");
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return null;
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) ? strtolower((string) $row[0]) : null;
    }

    // =========================================================================
    // Task 7: adminsession
    // =========================================================================

    /** Minutes that the preference offers, as in install/include/makedata.php. */
    private const ADMIN_SESSION_MINUTES = [60, 120, 240, 480, 720];

    /** Does the preference exist, with all its choices? */
    public function check_adminsession(): bool
    {
        $preference = $this->adminSessionPreference();

        return is_array($preference) && count(self::ADMIN_SESSION_MINUTES) === $preference['options'];
    }

    /** Add the preference. A value that the site has chosen stays. */
    public function apply_adminsession(): bool
    {
        $preference = $this->adminSessionPreference();
        if (false === $preference) {
            return false; // unknown is not missing: a second preference of this name would stay
        }
        if (null === $preference) {
            $sql = 'INSERT INTO `' . $this->db->prefix('config') . '` (conf_modid, conf_catid, conf_name, conf_title, conf_value, conf_desc, conf_formtype, conf_valuetype, conf_order)'
                . " VALUES (0, 1, 'admin_session_expire', '_MD_AM_ADMINSESSEXPIRE', '240', '_MD_AM_ADMINSESSEXPIRE_DSC', 'select', 'int', 22)";
            if (false === $this->db->exec($sql)) {
                return false;
            }
            $preference = $this->adminSessionPreference();
            if (!is_array($preference)) {
                return false;
            }
        }
        if (count(self::ADMIN_SESSION_MINUTES) !== $preference['options']) {
            $table = '`' . $this->db->prefix('configoption') . '`';
            $rows  = implode(', ', array_map(static fn(int $minutes): string => "('_MD_AM_ADMINSESS_$minutes', '$minutes', {$preference['id']})", self::ADMIN_SESSION_MINUTES));
            if (false === $this->db->exec("DELETE FROM $table WHERE conf_id = {$preference['id']}")
                || false === $this->db->exec("INSERT INTO $table (confop_name, confop_value, conf_id) VALUES $rows")) {
                return false;
            }
        }

        return $this->check_adminsession();
    }

    /** @return array{id: int, options: int}|false|null null when it does not exist, false when that is not known */
    private function adminSessionPreference(): array|false|null
    {
        $result = $this->db->query('SELECT c.conf_id, COUNT(o.confop_id) FROM `' . $this->db->prefix('config') . '` c'
            . ' LEFT JOIN `' . $this->db->prefix('configoption') . '` o ON o.conf_id = c.conf_id'
            . " WHERE c.conf_modid = 0 AND c.conf_name = 'admin_session_expire' GROUP BY c.conf_id");
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return false;
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) ? ['id' => (int) $row[0], 'options' => (int) $row[1]] : null;
    }

    // =========================================================================
    // helpers
    // =========================================================================

    /**
     * Does $table exist in the current database?
     *
     * Three distinct answers, which callers must not conflate:
     *   null  the question could not be answered (information_schema restricted, proxy
     *         rejected the query). NEVER treat this as "absent" and issue blind DDL.
     *   false the table does not exist.
     *   true  the table exists.
     *
     * @param  string $table fully prefixed table name
     * @return bool|null
     */
    protected function tableExists(string $table): ?bool
    {
        $sql = 'SELECT COUNT(*) FROM information_schema.TABLES'
             . ' WHERE TABLE_SCHEMA = DATABASE()'
             . ' AND TABLE_NAME = ' . $this->db->quote($table);

        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return null;
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) && (int) $row[0] > 0;
    }

    /**
     * Does $table.$column exist in the current database?
     *
     * Tri-state, same contract as tableExists(): null means unknown, never "absent".
     *
     * @param  string $table  fully prefixed table name
     * @param  string $column column name to look for
     * @return bool|null
     */
    protected function columnExists(string $table, string $column): ?bool
    {
        $sql = 'SELECT COUNT(*) FROM information_schema.COLUMNS'
             . ' WHERE TABLE_SCHEMA = DATABASE()'
             . ' AND TABLE_NAME = ' . $this->db->quote($table)
             . ' AND COLUMN_NAME = ' . $this->db->quote($column);

        $result = $this->db->query($sql);
        if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            return null;
        }
        $row = $this->db->fetchRow($result);

        return is_array($row) && (int) $row[0] > 0;
    }

    /**
     * Report an unreadable information_schema without aborting the upgrade over a
     * diagnostic message.
     *
     * Contained: a handler that converts E_USER_WARNING into an ErrorException would
     * otherwise throw out of a method whose contract is to return false.
     *
     * @param  string      $table  fully prefixed table name the caller could not verify
     * @param  string|null $column optional column name, when the target is a column
     * @return void
     */
    private function warnUnreadableSchema(string $table, ?string $column = null): void
    {
        $target = null === $column ? '`' . $table . '`' : '`' . $column . '` on `' . $table . '`';

        $this->logError(
            'Upgrade 2.8.0 cannot read information_schema, so %s cannot be verified or safely created.',
            $target
        );
    }
}

return Upgrade_280::class;
