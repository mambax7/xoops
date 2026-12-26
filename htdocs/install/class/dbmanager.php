<?php

//  ------------------------------------------------------------------------ //
//                XOOPS - PHP Content Management System                      //
//          Copyright (c) 2000-2026 XOOPS Project (https://xoops.org)            //
//                         <https://xoops.org/>                               //
//  ------------------------------------------------------------------------ //
//  This program is free software; you can redistribute it and/or modify     //
//  it under the terms of the GNU General Public License as published by     //
//  the Free Software Foundation; either version 2 of the License, or        //
//  (at your option) any later version.                                      //
//                                                                           //
//  You may not change or alter any portion of this comment or credits       //
//  of supporting developers from this source code or any supporting         //
//  source code which is considered copyrighted (c) material of the          //
//  original comment or credit authors.                                      //
//                                                                           //
//  This program is distributed in the hope that it will be useful,          //
//  but WITHOUT ANY WARRANTY; without even the implied warranty of           //
//  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the            //
//  GNU General Public License for more details.                             //
//                                                                           //
//  You should have received a copy of the GNU General Public License        //
//  along with this program; if not, write to the Free Software              //
//  Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307 USA //
//  ------------------------------------------------------------------------ //
include_once XOOPS_ROOT_PATH . '/class/logger/xoopslogger.php';
include_once XOOPS_ROOT_PATH . '/class/xoopsload.php';
include_once XOOPS_ROOT_PATH . '/class/preload.php';
include_once XOOPS_ROOT_PATH . '/class/database/databasefactory.php';
include_once XOOPS_ROOT_PATH . '/class/database/' . XOOPS_DB_TYPE . 'database.php';
include_once XOOPS_ROOT_PATH . '/class/database/sqlutility.php';

/**
 * database manager for XOOPS installer
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    Haruki Setoyama  <haruki@planewave.org>
 **/
class Db_manager
{
    public array $s_tables = [];
    public array $f_tables = [];
    /** @var array<string, string> first error of the database for each table that has failed */
    private array $reasons = [];
    public object $db;
    /**
     * The connection on which the XOOPS database was selected. $db is shared, so another
     * user of it may have replaced its connection in the meantime. The reference is weak,
     * so that a replaced connection is closed at once.
     */
    private ?\WeakReference $selected = null;

    /**
     * Db_manager constructor.
     */
    public function __construct()
    {
        $this->db = XoopsDatabaseFactory::getDatabase();
        $this->db->setPrefix(XOOPS_DB_PREFIX);
        $this->db->setLogger(XoopsLogger::getInstance());
    }

    /**
     * @return bool
     */
    public function isConnectable()
    {
        $isConnected = ($this->db->connect(false) !== false);
        if (!$isConnected) {
            $_SESSION['error'] = '(' . $this->db->conn->connect_errno . ') ' . $this->db->conn->connect_error;
        }
        return $isConnected;
    }

    /**
     * @return bool
     */
    public function dbExists()
    {
        $isConnected    = ($this->db->connect() != false);
        $this->selected = $isConnected ? \WeakReference::create($this->db->conn) : null;

        return $isConnected;
    }

    /**
     * Connect once and reuse that connection for every later statement.
     *
     * The installer runs hundreds of statements per request. A new connection for
     * each one exceeds the limits of some hosts, and is very slow where each
     * connect is slow.
     *
     * @throws \RuntimeException when the database cannot be reached
     */
    private function ensureConnected(): void
    {
        $selected = $this->selected?->get();
        if (null !== $selected && $selected === $this->db->conn) {
            return;
        }
        if (!$this->dbExists()) {
            throw new \RuntimeException(sprintf(
                'Database connection failed (%d): %s',
                $this->db->conn->connect_errno,
                $this->db->conn->connect_error
            ));
        }
    }

    /**
     * @return bool
     */
    public function createDB()
    {
        if (!$this->db->connect(false)) {
            return false;
        }

        $result = $this->db->exec('CREATE DATABASE ' . XOOPS_DB_NAME);

        return ($result != false);// ? true : false;
    }

    /**
     * @param string $sql_file_path
     * @param bool   $onlyMissingTables skip CREATE TABLE for a table that exists
     *
     * @return bool
     */
    public function queryFromFile($sql_file_path, bool $onlyMissingTables = false)
    {
        $allSucceeded = true;

        if (!file_exists($sql_file_path)) {
            return false;
        }
        $sql_query = file_get_contents($sql_file_path);
        if (false === $sql_query) {
            return false;
        }
        $sql_query = trim($sql_query);
        SqlUtility::splitMySqlFile($pieces, $sql_query);
        $this->ensureConnected();
        foreach ($pieces as $piece) {
            $piece = trim((string) $piece);
            // [0] contains the prefixed query
            // [4] contains unprefixed table name
            $prefixed_query = SqlUtility::prefixQuery($piece, $this->db->prefix());
            if ($prefixed_query != false) {
                $table = $this->db->prefix($prefixed_query[4]);
                if ($prefixed_query[1] === 'CREATE TABLE') {
                    if ($onlyMissingTables && $this->tableExists($prefixed_query[4])) {
                        continue;
                    }
                    if ($this->db->exec($prefixed_query[0]) != false) {
                        if (!isset($this->s_tables['create'][$table])) {
                            $this->s_tables['create'][$table] = 1;
                        }
                    } else {
                        $allSucceeded = false;
                        $this->noteReason($table);
                        if (!isset($this->f_tables['create'][$table])) {
                            $this->f_tables['create'][$table] = 1;
                        }
                    }
                } elseif ($prefixed_query[1] === 'INSERT INTO') {
                    if ($this->db->exec($prefixed_query[0]) != false) {
                        if (!isset($this->s_tables['insert'][$table])) {
                            $this->s_tables['insert'][$table] = 1;
                        } else {
                            $this->s_tables['insert'][$table]++;
                        }
                    } else {
                        $allSucceeded = false;
                        $this->noteReason($table);
                        if (!isset($this->f_tables['insert'][$table])) {
                            $this->f_tables['insert'][$table] = 1;
                        } else {
                            $this->f_tables['insert'][$table]++;
                        }
                    }
                } elseif ($prefixed_query[1] === 'ALTER TABLE') {
                    if ($this->db->exec($prefixed_query[0]) != false) {
                        if (!isset($this->s_tables['alter'][$table])) {
                            $this->s_tables['alter'][$table] = 1;
                        }
                    } else {
                        $allSucceeded = false;
                        $this->noteReason($table);
                        if (!isset($this->f_tables['alter'][$table])) {
                            $this->f_tables['alter'][$table] = 1;
                        }
                    }
                } elseif ($prefixed_query[1] === 'DROP TABLE') {
                    if ($this->db->exec('DROP TABLE ' . $table) != false) {
                        if (!isset($this->s_tables['drop'][$table])) {
                            $this->s_tables['drop'][$table] = 1;
                        }
                    } else {
                        $allSucceeded = false;
                        $this->noteReason($table);
                        if (!isset($this->f_tables['drop'][$table])) {
                            $this->f_tables['drop'][$table] = 1;
                        }
                    }
                }
            }
        }

        return $allSucceeded;
    }

    public array $successStrings = [
        'create' => TABLE_CREATED,
        'insert' => ROWS_INSERTED,
        'alter'  => TABLE_ALTERED,
        'drop'   => TABLE_DROPPED,
    ];
    public array $failureStrings = [
        'create' => TABLE_NOT_CREATED,
        'insert' => ROWS_FAILED,
        'alter'  => TABLE_NOT_ALTERED,
        'drop'   => TABLE_NOT_DROPPED,
    ];

    /** Keep the first error of a table for the report: the errors after it are often only its result. */
    private function noteReason(string $table): void
    {
        $error = (string) $this->db->error();
        if ('' !== $error) {
            $this->reasons[$table] ??= $error;
        }
    }

    /**
     * @return string
     */
    public function report()
    {
        $commands = ['create', 'insert', 'alter', 'drop'];
        $content  = '<ul class="log">';
        foreach ($commands as $cmd) {
            if (!@empty($this->s_tables[$cmd])) {
                foreach ($this->s_tables[$cmd] as $key => $val) {
                    $content .= '<li class="success">';
                    $content .= ($cmd !== 'insert') ? sprintf($this->successStrings[$cmd], $key) : sprintf($this->successStrings[$cmd], $val, $key);
                    $content .= "</li>\n";
                }
            }
        }
        foreach ($commands as $cmd) {
            if (!@empty($this->f_tables[$cmd])) {
                foreach ($this->f_tables[$cmd] as $key => $val) {
                    $content .= '<li class="failure">';
                    $content .= ($cmd !== 'insert') ? sprintf($this->failureStrings[$cmd], $key) : sprintf($this->failureStrings[$cmd], $val, $key);
                    if ('' !== ($this->reasons[$key] ?? '')) {
                        $content .= ' <code>' . htmlspecialchars($this->reasons[$key], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code>';
                    }
                    $content .= "</li>\n";
                }
            }
        }
        $content .= '</ul>';

        return $content;
    }

    /**
     * @param $sql
     *
     * @return mixed
     */
    public function query($sql)
    {
        $this->ensureConnected();

        return $this->db->query($sql);
    }

    /**
     * @param $table
     *
     * @return mixed
     */
    public function prefix($table)
    {
        return $this->db->prefix($table);
    }

    /**
     * @param $ret
     *
     * @return mixed
     */
    public function fetchArray($ret)
    {
        $this->ensureConnected();

        return $this->db->fetchArray($ret);
    }

    /**
     * @param $table
     * @param $query
     *
     * @return bool
     */
    public function insert($table, $query)
    {
        $this->ensureConnected();
        $table = $this->db->prefix($table);
        $query = 'INSERT INTO ' . $table . ' ' . $query;
        if (!$this->db->exec($query)) {
            $this->noteReason($table);
            if (!isset($this->f_tables['insert'][$table])) {
                $this->f_tables['insert'][$table] = 1;
            } else {
                $this->f_tables['insert'][$table]++;
            }

            return false;
        }
        if (!isset($this->s_tables['insert'][$table])) {
            $this->s_tables['insert'][$table] = 1;
        } else {
            $this->s_tables['insert'][$table]++;
        }

        return $this->db->getInsertId();

    }

    /**
     * @return bool
     */
    public function isError()
    {
        return !empty($this->f_tables);
    }

    /**
     * @param $tables
     *
     * @return array
     */
    public function deleteTables($tables)
    {
        $failedTables = [];
        $this->ensureConnected();
        foreach (array_keys($tables) as $key) {
            if (!$this->db->exec('DROP TABLE ' . $this->db->prefix($key))) {
                $failedTables[] = $this->db->prefix($key);
            }
        }

        return $failedTables;
    }

    /**
     * Drop the tables that queryFromFile() has created, so that a failed step can be repeated.
     *
     * @return bool
     */
    public function dropCreatedTables(): bool
    {
        $this->ensureConnected();
        $allSucceeded = false !== $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_keys($this->s_tables['create'] ?? []) as $table) {
            if ($this->db->exec('DROP TABLE ' . $table)) {
                unset($this->s_tables['create'][$table]);
            } else {
                $allSucceeded                   = false;
                $this->f_tables['drop'][$table] = 1;
                $this->noteReason($table);
            }
        }

        return $this->db->exec('SET FOREIGN_KEY_CHECKS = 1') && $allSucceeded;
    }

    /**
     * Whether all tables that a structure file creates exist and have no rows.
     * The report lists the others as tables that cannot be filled.
     *
     * @param string $structureFile SQL file with the CREATE TABLE statements
     *
     * @return bool
     */
    public function tablesAreEmpty(string $structureFile): bool
    {
        $names    = $this->tableNames($structureFile);
        $allEmpty = [] !== $names;
        foreach ($names as $name) {
            $table  = $this->db->prefix($name);
            $result = $this->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
            if (!$this->db->isResultSet($result) || 0 < $this->db->getRowsNum($result)) {
                $allEmpty                         = false;
                $this->f_tables['insert'][$table] = 1;
                $this->noteReason($table);
            }
        }

        return $allEmpty;
    }

    /** @return list<string> names without prefix of the tables that a structure file creates */
    private function tableNames(string $structureFile): array
    {
        $sql = is_file($structureFile) ? (string) file_get_contents($structureFile) : '';
        preg_match_all('/^\s*CREATE TABLE\s+`?(\w+)`?/mi', $sql, $matches);

        return $matches[1];
    }

    /**
     * Empty the tables that a structure file creates, and restart their numbering.
     *
     * Only for the rows of an incomplete installation: the caller has to know that
     * the tables do not belong to a finished site.
     *
     * @param string $structureFile SQL file with the CREATE TABLE statements
     *
     * @return bool
     */
    public function emptyTables(string $structureFile): bool
    {
        $names = $this->tableNames($structureFile);
        if ([] === $names) {
            return false;
        }
        $this->ensureConnected();
        $allSucceeded = false !== $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($names as $name) {
            $table = $this->db->prefix($name);
            if (!$this->db->exec('TRUNCATE TABLE ' . $table)) {
                $allSucceeded                   = false;
                $this->f_tables['drop'][$table] = 1;
                $this->noteReason($table);
            }
        }

        return $this->db->exec('SET FOREIGN_KEY_CHECKS = 1') && $allSucceeded;
    }

    /**
     * @param $table
     *
     * @return bool
     */
    public function tableExists($table)
    {
        $table = trim((string) $table);
        $ret   = false;
        if ($table != '') {
            $this->ensureConnected();
            $fullTable = $this->db->prefix($table);
            // Probe existence without provoking a logged "table doesn't exist"
            // [1146] error: SHOW TABLES LIKE returns an empty result set (a
            // success, not an error) when the table is absent — unlike
            // SELECT COUNT(*), which errors and is recorded by the DB logger on
            // a fresh install. Escape LIKE wildcards in the identifier so a
            // similarly-named table cannot produce a false match.
            $like   = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $fullTable);
            $result = $this->db->query("SHOW TABLES LIKE '" . $like . "'");
            $ret    = $this->db->isResultSet($result) && $this->db->getRowsNum($result) > 0;
        }

        return $ret;
    }
}
