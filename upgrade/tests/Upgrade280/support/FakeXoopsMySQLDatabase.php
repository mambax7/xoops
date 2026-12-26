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

declare(strict_types=1);

// Deliberately GLOBAL (no namespace): Upgrade_280, XoopsUpgrade and UpgradeControl all
// type-hint the unqualified global \XoopsMySQLDatabase. This suite never loads the real
// database classes (no real database, per the P3 spec's live-site constraint). The shared
// stub supplies \XoopsMySQLDatabase for the whole upgrade suite; this double extends it,
// so the 2.7.4 runner tests and these 2.8 tests can load in one PHPUnit run.
require_once dirname(__DIR__, 2) . '/fixtures/XoopsMySQLDatabaseStub.php';

if (!class_exists('FakeXoopsMySQLDatabase', false)) {
    /**
     * Minimal in-memory double for XoopsMySQLDatabase, scoped to exactly what
     * Upgrade_280 needs: prefix(), escape(), query()/isResultSet()/fetchRow() against
     * information_schema, and exec() for DDL/DML with full call logging so tests can
     * assert "no duplicate CREATE TABLE / ALTER TABLE on a second apply()".
     */
    class FakeXoopsMySQLDatabase extends XoopsMySQLDatabase
    {
        /** @var array<string,bool> known (already prefixed) table names */
        public array $tables = [];

        /** @var array<string,bool> known "table.column" pairs */
        public array $columns = [];

        /** When false, every information_schema query fails (simulates a restricted proxy). */
        public bool $infoSchemaReadable = true;

        /** Saved admin theme; null means that the preference does not exist. */
        public ?string $adminTheme = null;

        /** Type of the column with the contents of a session. */
        public string $sessionDataType = 'text';

        /** Number of choices of the sign-in time of administrators; null without the preference. */
        public ?int $adminSessionOptions = null;

        /** When false, the preference cannot be read. */
        public bool $configReadable = true;

        /** @var string[] every exec() statement, in call order */
        public array $execLog = [];

        /** @var string[] every query() statement, in call order */
        public array $queryLog = [];

        /** @var array<int,array<int,array<int,int|string>>> scripted rows by result object id */
        private array $resultRows = [];

        public function prefix($table = ''): string
        {
            return 'xoops_' . $table;
        }

        public function escape($value): string
        {
            return addslashes((string) $value);
        }

        public function quote($value): string
        {
            return "'" . addslashes((string) $value) . "'";
        }

        /**
         * @return mysqli_result|false a fake result handle, or false when unreadable
         */
        public function query($sql, $limit = 0, $start = 0): mysqli_result|false
        {
            $this->queryLog[] = $sql;

            if (!$this->infoSchemaReadable && stripos($sql, 'information_schema') !== false) {
                return false;
            }

            if (str_contains($sql, "COLUMN_NAME = 'sess_data'")) {
                return $this->result([[$this->sessionDataType]]);
            }
            if (str_contains($sql, "conf_name = 'admin_session_expire'")) {
                if (!$this->configReadable) {
                    return false;
                }

                return $this->result(null === $this->adminSessionOptions ? [] : [[145, $this->adminSessionOptions]]);
            }

            if (preg_match('/information_schema\.TABLES/i', $sql)
                && preg_match("/TABLE_NAME\\s*=\\s*'([^']+)'/", $sql, $m)) {
                return $this->result([[isset($this->tables[$m[1]]) && $this->tables[$m[1]] ? 1 : 0]]);
            }

            if (preg_match('/information_schema\.COLUMNS/i', $sql)
                && preg_match("/TABLE_NAME\\s*=\\s*'([^']+)'/", $sql, $mt)
                && preg_match("/COLUMN_NAME\\s*=\\s*'([^']+)'/", $sql, $mc)) {
                $key = $mt[1] . '.' . $mc[1];

                return $this->result([[isset($this->columns[$key]) && $this->columns[$key] ? 1 : 0]]);
            }

            if (str_contains($sql, "conf_name = 'cpanel'") && null !== $this->adminTheme) {
                return $this->result([[$this->adminTheme]]);
            }

            return $this->result([]);
        }

        public function isResultSet($result): bool
        {
            return $result instanceof mysqli_result;
        }

        /**
         * @return array<int,int|string>|false
         */
        public function fetchRow($result): array|false
        {
            if (!($result instanceof mysqli_result)) {
                return false;
            }

            $rows = $this->resultRows[spl_object_id($result)] ?? [];

            return $rows[0] ?? false;
        }

        /**
         * @param array<int,array<int,int|string>> $rows
         */
        private function result(array $rows): mysqli_result
        {
            $result = (new ReflectionClass(mysqli_result::class))->newInstanceWithoutConstructor();
            $this->resultRows[spl_object_id($result)] = $rows;

            return $result;
        }

        public function exec($sql): bool
        {
            $this->execLog[] = $sql;

            if (preg_match('/CREATE TABLE\s+`([a-zA-Z0-9_]+)`/i', $sql, $m)) {
                $this->tables[$m[1]] = true;

                return true;
            }

            if (preg_match('/ALTER TABLE\s+`([a-zA-Z0-9_]+)`\s+ADD COLUMN\s+`([a-zA-Z0-9_]+)`/i', $sql, $m)) {
                $this->columns[$m[1] . '.' . $m[2]] = true;

                return true;
            }

            if (preg_match("/^UPDATE xoops_config SET conf_value = '(\w+)' WHERE conf_modid = 0 AND conf_name = 'cpanel' AND conf_value IN \((.+)\)$/", $sql, $m)) {
                if (in_array("'" . $this->adminTheme . "'", explode(', ', $m[2]), true)) {
                    $this->adminTheme = $m[1];
                }

                return true;
            }

            if (str_contains($sql, 'MODIFY `sess_data` mediumtext')) {
                $this->sessionDataType = 'mediumtext';
            } elseif (str_starts_with($sql, 'INSERT INTO `xoops_config` ') && str_contains($sql, "'admin_session_expire'")) {
                $this->adminSessionOptions = 0;
            } elseif (str_starts_with($sql, 'DELETE FROM `xoops_configoption` WHERE conf_id = 145')) {
                $this->adminSessionOptions = 0;
            } elseif (str_starts_with($sql, 'INSERT INTO `xoops_configoption` ')) {
                $this->adminSessionOptions += substr_count($sql, ', 145)');
            }

            // INSERT IGNORE seeding — always "succeeds" (idempotent by UNIQUE KEY in real SQL).
            return true;
        }

        /** @return string[] exec() calls whose SQL contains CREATE TABLE or ALTER TABLE */
        public function ddlCalls(): array
        {
            return array_values(array_filter(
                $this->execLog,
                static fn (string $sql): bool => (bool) preg_match('/\b(CREATE TABLE|ALTER TABLE)\b/i', $sql)
            ));
        }
    }
}
