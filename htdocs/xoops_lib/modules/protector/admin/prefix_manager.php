<?php

use Xmf\Request;

const PREFIX_INVALID_CHAR_PATTERN = '/[^0-9A-Za-z_-]/';

/**
 * Validate a DB prefix: reject if it contains characters outside [A-Za-z0-9_-].
 * Returns the validated prefix unchanged.
 *
 * @throws InvalidArgumentException if the prefix contains invalid characters
 */
function validatePrefix(string $raw): string
{
    if (preg_match(PREFIX_INVALID_CHAR_PATTERN, $raw)) {
        throw new InvalidArgumentException('Invalid prefix: contains disallowed characters');
    }
    return $raw;
}

/**
 * Tables of a prefix that extends the working one, or that the working one
 * extends (xoops_backup while the site runs on xoops, or xoops while it runs
 * on xoops_test), cannot be told apart from working tables by name: a module
 * table backup_items under xoops is also items under xoops_backup. Such a
 * prefix is neither created nor dropped here.
 *
 * @param string $prefix candidate prefix
 * @param string $fold   'strval' or 'strtolower', as the server compares names
 */
function prefixOverlapsWorkingPrefix(string $prefix, string $fold): bool
{
    $candidate = $fold($prefix . '_');
    $working   = $fold(XOOPS_DB_PREFIX . '_');

    return str_starts_with($candidate, $working) || str_starts_with($working, $candidate);
}

function prefixManagerQuoteIdentifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

/**
 * Copying or deleting a large site takes longer than a normal page, and must not
 * stop halfway because the browser was closed.
 */
function prefixManagerAllowLongRequest(): void
{
    if (function_exists('set_time_limit')) {
        set_time_limit(0);
    }
    if (function_exists('ignore_user_abort')) {
        ignore_user_abort(true);
    }
}

/**
 * Point the foreign keys of a CREATE TABLE statement to the copied tables. A key to
 * a table that is not copied keeps its target. The names of the keys are unique in
 * the database, so every copied key gets a new one.
 *
 * @param list<string> $copied names of the tables that are copied, with the old prefix
 * @param string       $fold   'strval' or 'strtolower', as the server compares names
 */
function prefixManagerRewriteForeignKeys(string $sql, string $oldPrefix, string $newPrefix, array $copied, string $fold): string
{
    $copied = array_map($fold, $copied);
    // Match the foreign-key clauses emitted by SHOW CREATE TABLE, including quoted names.
    $identifier = '`(?:``|[^`])+`';
    $pattern = '/^(\h*CONSTRAINT\h+)(' . $identifier . ')(\h+FOREIGN KEY\h+.*?\h+REFERENCES\h+)'
        . '(?:(' . $identifier . ')\.)?(' . $identifier . ')(?=\h*\()/im';
    $unquote = static fn(string $quoted): string => str_replace('``', '`', substr($quoted, 1, -1));
    $newKey  = static function (string $name) use ($oldPrefix, $newPrefix, $fold): string {
        $new = str_starts_with($fold($name), $fold($oldPrefix . '_'))
            ? $newPrefix . substr($name, strlen($oldPrefix))
            // old_fk and fk may exist side by side, so both cannot become new_fk.
            : $newPrefix . '_' . $name . '_' . substr(hash('sha256', $name), 0, 8);
        // The server allows 64 characters.
        return mb_strlen($new, 'UTF-8') <= 64 ? $new : mb_substr($new, 0, 47, 'UTF-8') . '_' . substr(hash('sha256', $new), 0, 16);
    };

    return preg_replace_callback($pattern, static function (array $match) use ($unquote, $newKey, $oldPrefix, $newPrefix, $copied, $fold): string {
        $schema = $match[4];
        $target = $unquote($match[5]);
        $table  = ($schema === '' || $fold($unquote($schema)) === $fold(XOOPS_DB_NAME)) && in_array($fold($target), $copied, true)
            ? prefixManagerQuoteIdentifier($newPrefix . substr($target, strlen($oldPrefix)))
            : $match[5];

        return $match[1] . prefixManagerQuoteIdentifier($newKey($unquote($match[2]))) . $match[3] . ($schema === '' ? '' : $schema . '.') . $table;
    }, $sql) ?? $sql;
}

/**
 * Whether a table belongs to a prefix. The tables of foo_bar start with foo_ as
 * well: they belong to foo_bar if that is a site of its own, with its own table
 * of users and of comments.
 *
 * @param list<string> $tables all table names of the database
 * @param string       $fold   'strval' or 'strtolower', as the server compares names
 */
function prefixManagerOwnsTable(string $table, string $prefix, array $tables, string $fold): bool
{
    $table = $fold($table);
    $start = $fold($prefix . '_');
    if (!str_starts_with($table, $start)) {
        return false;
    }
    $names = array_map($fold, $tables);
    foreach ($names as $name) {
        if (!str_starts_with($name, $start) || !str_ends_with($name, '_xoopscomments')) {
            continue;
        }
        $other = substr($name, 0, -strlen('xoopscomments'));
        if (strlen($other) > strlen($start) && str_starts_with($table, $other) && in_array($other . 'users', $names, true)) {
            return false;
        }
    }

    return true;
}

/**
 * Tables that point to one of the given tables but are not among them.
 *
 * @param list<string> $tables
 * @return list<string> descriptions for the message
 */
function prefixManagerOutsideReferences(XoopsMySQLDatabase $db, array $tables, string $fold): array
{
    $sql = 'SELECT DISTINCT TABLE_SCHEMA AS child_schema, TABLE_NAME AS child, REFERENCED_TABLE_NAME AS parent'
        . ' FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = ' . $db->quote(XOOPS_DB_NAME);
    $result = $db->query($sql);
    if (!$result instanceof \mysqli_result) {
        throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
    }
    $own     = array_map($fold, $tables);
    $outside = [];
    while (false !== ($row = $db->fetchArray($result))) {
        $sameSchema = $fold($row['child_schema']) === $fold(XOOPS_DB_NAME);
        if (in_array($fold($row['parent']), $own, true) && !($sameSchema && in_array($fold($row['child']), $own, true))) {
            $outside[] = $row['child'] . ' -> ' . $row['parent'];
        }
    }

    return $outside;
}

/**
 * Run an operation without foreign key checks and with a mode that keeps rows
 * with the ID 0 and dates of the form 0000-00-00. Restores both settings.
 */
function prefixManagerWithoutForeignKeyChecks(XoopsMySQLDatabase $db, callable $operation): mixed
{
    $sql = 'SET @protector_fk_checks = @@SESSION.FOREIGN_KEY_CHECKS, @protector_sql_mode = @@SESSION.SQL_MODE,'
        . " SESSION FOREIGN_KEY_CHECKS = 0, SESSION SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'";
    if (!$db->exec($sql)) {
        throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
    }

    try {
        return $operation();
    } finally {
        $sql = 'SET SESSION FOREIGN_KEY_CHECKS = @protector_fk_checks, SESSION SQL_MODE = @protector_sql_mode';
        if (!$db->exec($sql)) {
            throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
        }
    }
}

include XOOPS_ROOT_PATH . '/include/cp_header.php';
include __DIR__ . '/admin_header.php';
unset($_SESSION['protector_logger']);
/** @var XoopsMySQLDatabase $db */
$db = XoopsDatabaseFactory::getDatabaseConnection();

// Table names compare without case only where the server stores them so
// (lower_case_table_names 1 or 2); with 0, XOOPS_TEST_x is not xoops_x.
// Unreadable setting: fold case anyway, the direction that skips more.
$result = $db->query('SELECT @@lower_case_table_names');
$row    = ($db->isResultSet($result) && $result instanceof \mysqli_result) ? $db->fetchRow($result) : false;
$fold   = (false !== $row && 0 === (int) $row[0]) ? 'strval' : 'strtolower';

// COPY TABLES
if (Request::hasVar('copy', 'POST') && Request::hasVar('old_prefix', 'POST')) {
    try {
        $new_prefix = validatePrefix(Request::getString('new_prefix', '', 'POST'));
        $old_prefix = validatePrefix(Request::getString('old_prefix', '', 'POST'));
    } catch (InvalidArgumentException $e) {
        redirect_header(XOOPS_URL . '/modules/' . $mydirname . '/admin/prefix_manager.php', 3, $e->getMessage());
    }

    // Ticket check
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header(XOOPS_URL . '/', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
    }

    $new_prefix = empty($new_prefix) ? 'x' . substr(bin2hex(random_bytes(4)), -5) : $new_prefix;
    if (prefixOverlapsWorkingPrefix($new_prefix, $fold)) {
        die("A prefix that overlaps the working prefix '" . htmlspecialchars(XOOPS_DB_PREFIX, ENT_QUOTES | ENT_HTML5) . "' cannot be created here: its tables could not be deleted again");
    }

    $sql = 'SHOW TABLE STATUS FROM `' . XOOPS_DB_NAME . '`';
    $srs = $db->query($sql);
    if (!$db->isResultSet($srs) || !($srs instanceof \mysqli_result)) {
        throw new RuntimeException(
            \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
            E_USER_ERROR,
        );
    }

    if (!$db->getRowsNum($srs)) {
        die('You are not allowed to copy tables');
    }

    // A child table can appear before its parent in the table list.
    $rows = [];
    while (false !== ($row_table = $db->fetchArray($srs))) {
        $rows[] = $row_table;
    }
    prefixManagerAllowLongRequest();
    $tables     = array_column($rows, 'Name');
    $copyTables = array_values(array_filter($tables, static fn(string $table): bool => prefixManagerOwnsTable($table, $old_prefix, $tables, $fold)));
    $copyErrors = prefixManagerWithoutForeignKeyChecks($db, static function () use ($db, $copyTables, $old_prefix, $new_prefix, $fold): array {
        $errors  = [];
        $created = [];
        $done    = false;
        try {
            foreach ($copyTables as $old_table) {
                $new_table = $new_prefix . substr($old_table, strlen($old_prefix));

                $oldIdentifier = prefixManagerQuoteIdentifier($old_table);
                $newIdentifier = prefixManagerQuoteIdentifier($new_table);
                $sql = "SHOW CREATE TABLE $oldIdentifier";
                $crs = $db->query($sql);
                if (!$db->isResultSet($crs) || !($crs instanceof \mysqli_result) || !$db->getRowsNum($crs)) {
                    $errors[] = htmlspecialchars("error: SHOW CREATE TABLE ($old_table)", ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    continue;
                }
                $row_create = $db->fetchArray($crs);
                if (isset($row_create['Create View'])) {
                    continue;
                }
                $create_old = "CREATE TABLE $oldIdentifier";
                $create_sql = (string) ($row_create['Create Table'] ?? '');
                if (!str_starts_with($create_sql, $create_old)) {
                    $errors[] = htmlspecialchars("error: SHOW CREATE TABLE ($old_table)", ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    continue;
                }
                $create_sql = "CREATE TABLE $newIdentifier" . substr($create_sql, strlen($create_old));
                $create_sql = prefixManagerRewriteForeignKeys($create_sql, $old_prefix, $new_prefix, $copyTables, $fold);

                $crs = $db->exec($create_sql);
                if (!$crs) {
                    $errors[] = htmlspecialchars("error: CREATE TABLE ($new_table)", ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    continue;
                }

                $created[] = $newIdentifier;

                $irs = $db->exec("INSERT INTO $newIdentifier SELECT * FROM $oldIdentifier");
                if (!$irs) {
                    $errors[] = htmlspecialchars("error: INSERT INTO ($new_table)", ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
            $done = !$errors;
        } finally {
            // All or nothing: a part of a site is of no use, and its keys could point to missing tables.
            if (!$done) {
                foreach ($created as $newIdentifier) {
                    if (!$db->exec("DROP TABLE $newIdentifier")) {
                        $errors[] = htmlspecialchars("error: DROP TABLE ($newIdentifier) " . $db->error(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                }
            }
        }

        return $errors;
    });

    redirect_header(XOOPS_URL . '/modules/' . $mydirname . '/admin/prefix_manager.php', $copyErrors ? 10 : 1, $copyErrors ? implode('<br>', $copyErrors) : _AM_MSG_DBUPDATED);
    exit;

    // DUMP INTO A LOCAL FILE
} elseif (Request::hasVar('backup', 'POST') && Request::hasVar('prefix', 'POST')) {
    try {
        $prefix = validatePrefix(Request::getString('prefix', '', 'POST'));
    } catch (InvalidArgumentException $e) {
        redirect_header(XOOPS_URL . '/modules/' . $mydirname . '/admin/prefix_manager.php', 3, $e->getMessage());
    }

    // Ticket check
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header(XOOPS_URL . '/', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
    }

    // get table list
    $sql = 'SHOW TABLE STATUS FROM `' . XOOPS_DB_NAME . '`';
    $srs = $db->query($sql);
    if (!$db->isResultSet($srs) || !($srs instanceof \mysqli_result)) {
        throw new RuntimeException(
            \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
            E_USER_ERROR,
        );
    }
    if (!$db->getRowsNum($srs)) {
        die('You are not allowed to delete tables');
    }

    // Read the tables in the mode in which the file is imported, so that
    // names and backslashes are quoted the way the import expects. The
    // transaction shows all InnoDB tables as they are at this moment.
    prefixManagerAllowLongRequest();
    foreach ([
        "SET @protector_sql_mode = @@SESSION.SQL_MODE, SESSION SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO'",
        'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ',
        'START TRANSACTION WITH CONSISTENT SNAPSHOT',
    ] as $sql) {
        if (!$db->exec($sql)) {
            throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
        }
    }
    $sql = 'SELECT @@SESSION.character_set_connection';
    $charsetResult = $db->query($sql);
    if (!$charsetResult instanceof \mysqli_result) {
        throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
    }
    $charset = $db->fetchRow($charsetResult)[0] ?? '';
    $db->freeRecordSet($charsetResult);
    if (!preg_match('/\A[a-zA-Z0-9_]+\z/', $charset)) {
        throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql));
    }

    $exportString = "SET @protector_fk_checks = @@SESSION.FOREIGN_KEY_CHECKS;\n"
        . "SET @protector_sql_mode = @@SESSION.SQL_MODE;\n"
        . "SET @protector_charset_client = @@SESSION.CHARACTER_SET_CLIENT;\n"
        . "SET @protector_charset_results = @@SESSION.CHARACTER_SET_RESULTS;\n"
        . "SET @protector_collation = @@SESSION.COLLATION_CONNECTION;\n"
        . "SET NAMES $charset;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n";
    // All tables go before the first one comes back: an existing child table with
    // newer column types would refuse the older parent table of this file.
    $dropString = '';
    $dumpString = '';
    $rowLimit = 100;

    $tables = [];
    while (false !== ($row_table = $db->fetchArray($srs))) {
        $tables[] = $row_table['Name'];
    }
    foreach ($tables as $table) {
        if (!prefixManagerOwnsTable($table, $prefix, $tables, $fold)) {
            continue;
        }
        $identifier = prefixManagerQuoteIdentifier($table);
        $sql = "SHOW CREATE TABLE $identifier";
        $drawCreate = $db->query($sql);
        if (!$db->isResultSet($drawCreate) || !($drawCreate instanceof \mysqli_result)) {
            throw new RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
                E_USER_ERROR,
            );
        }

        $create = $db->fetchArray($drawCreate);
        $db->freeRecordSet($drawCreate);
        if (isset($create['Create View'])) {
            continue;
        }
        if (empty($create['Create Table'])) {
            throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql));
        }

        $dropString .= "DROP TABLE IF EXISTS $identifier;\n";
        $dumpString .= "\n{$create['Create Table']};\n\n";
        $sql      = "SELECT * FROM $identifier";
        $result = $db->query($sql);
        if (!$db->isResultSet($result) || !($result instanceof \mysqli_result)) {
            throw new RuntimeException(
                \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
                E_USER_ERROR,
            );
        }
        $fieldCount  = $db->getFieldsNum($result);

        $insertValues = '';

        if ($db->getRowsNum($result) > 0) {
            $fieldInfo = [];
            $insertNames = "INSERT INTO $identifier (";
            for ($j = 0; $j < $fieldCount; ++$j) {
                $field = $result->fetch_field_direct($j);
                $fieldInfo[$field->name] = $field;
                $insertNames .= ((0 === $j) ? '' : ', ') . prefixManagerQuoteIdentifier($field->name);
            }
            $insertNames .= ")\nVALUES\n";

            $rowCount = 0;
            $insertValues = $insertNames;
            while (false !== ($row = $db->fetchArray($result))) {
                if ($rowCount >= $rowLimit) {
                    $insertValues .= ");\n\n" . $insertNames;
                    $rowCount = 0;
                }
                $insertValues .= (0 === $rowCount++) ? '(' : "),\n(";
                $firstField = true;
                foreach ($fieldInfo as $name => $field) {
                    if (null === $row[$name]) {
                        $value = 'null';
                    } else {
                        switch ($field->type) {
                            case MYSQLI_TYPE_NULL:
                                $value = 'NULL';
                                break;
                            case MYSQLI_TYPE_DECIMAL:
                            case MYSQLI_TYPE_NEWDECIMAL:
                            case MYSQLI_TYPE_BIT:
                            case MYSQLI_TYPE_TINY:
                            case MYSQLI_TYPE_SHORT:
                            case MYSQLI_TYPE_LONG:
                            case MYSQLI_TYPE_FLOAT:
                            case MYSQLI_TYPE_DOUBLE:
                            case MYSQLI_TYPE_LONGLONG:
                            case MYSQLI_TYPE_INT24:
                                $value = $row[$name];
                                break;
                            default:
                                $value = $db->quote($row[$name]);
                                break;
                        }
                    }
                    $insertValues .= ($firstField ? '' : ', ') . $value;
                    $firstField = false;
                }
            }
            $insertValues .= ");\n\n";
        }

        $dumpString .= $insertValues;
        if ($db->isResultSet($result) && $result instanceof \mysqli_result) {
            $db->freeRecordSet($result);
        }
    }
    // The session of this request is still written after the download.
    $db->exec('COMMIT');
    $db->exec('SET SESSION SQL_MODE = @protector_sql_mode');

    // The dump can be large: send the parts without joining them in memory.
    $exportString .= $dropString;
    $footer = "SET CHARACTER_SET_CLIENT = @protector_charset_client;\n"
        . "SET CHARACTER_SET_RESULTS = @protector_charset_results;\n"
        . "SET COLLATION_CONNECTION = @protector_collation;\n"
        . "SET SQL_MODE = @protector_sql_mode;\n"
        . "SET FOREIGN_KEY_CHECKS = @protector_fk_checks;\n";

    $GLOBALS['xoopsLogger']->activated = false;
    while (ob_get_level() > 0 && ob_end_clean()) {
        // Discard debug output before sending the SQL.
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $prefix . '_' . date('YmdHis') . '.sql"');
    header('Content-Length: ' . (strlen($exportString) + strlen($dumpString) + strlen($footer)));
    echo $exportString;
    echo $dumpString;
    echo $footer;
    exit;

    // DROP TABLES
} elseif (Request::hasVar('delete', 'POST') && Request::hasVar('prefix', 'POST')) {
    try {
        $prefix = validatePrefix(Request::getString('prefix', '', 'POST'));
    } catch (InvalidArgumentException $e) {
        redirect_header(XOOPS_URL . '/modules/' . $mydirname . '/admin/prefix_manager.php', 3, $e->getMessage());
    }

    // Ticket check
    if (!$GLOBALS['xoopsSecurity']->check()) {
        redirect_header(XOOPS_URL . '/', 3, implode('<br>', $GLOBALS['xoopsSecurity']->getErrors()));
    }

    // check if prefix is working, compared as the server compares table names
    if ($fold($prefix) === $fold(XOOPS_DB_PREFIX)) {
        die("You can't drop working tables");
    }
    if (prefixOverlapsWorkingPrefix($prefix, $fold)) {
        die("Tables of the prefix '" . htmlspecialchars($prefix, ENT_QUOTES | ENT_HTML5) . "' cannot be told apart from the working tables by name: drop them manually");
    }

    // check if prefix_xoopscomments exists
    $check_rs = $db->query("SELECT 1 FROM `{$prefix}_xoopscomments` LIMIT 1");
    if (!$db->isResultSet($check_rs) || !($check_rs instanceof \mysqli_result)) {
        die('This is not a prefix for XOOPS');
    }
    $db->freeRecordSet($check_rs);

    // get table list
    $sql = 'SHOW TABLE STATUS FROM `' . XOOPS_DB_NAME . '`';
    $srs = $db->query($sql);
    if (!$db->isResultSet($srs) || !($srs instanceof \mysqli_result)) {
        throw new RuntimeException(
            \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
            E_USER_ERROR,
        );
    }
    if (!$db->getRowsNum($srs)) {
        die('You are not allowed to delete tables');
    }

    $rows = [];
    while (false !== ($row_table = $db->fetchArray($srs))) {
        $rows[] = $row_table;
    }
    $tables     = array_column($rows, 'Name');
    $dropTables = [];
    foreach ($rows as $row_table) {
        $table = $row_table['Name'];
        if (!prefixManagerOwnsTable($table, $prefix, $tables, $fold)) {
            continue;
        }
        // A shorter prefix can still match the working tables (prefix "xoops"
        // against working prefix "xoops_test"): never drop one of those.
        if (str_starts_with($fold($table), $fold(XOOPS_DB_PREFIX . '_'))) {
            continue;
        }
        if ($row_table['Engine'] === null && $row_table['Comment'] === 'VIEW') {
            continue;
        }
        $dropTables[] = $table;
    }

    prefixManagerAllowLongRequest();
    // Say so before the first table is gone.
    $outside = prefixManagerOutsideReferences($db, $dropTables, $fold);
    if ($outside) {
        $message = 'error: nothing was deleted, because other tables refer to this prefix: ' . implode(', ', $outside);
        redirect_header(XOOPS_URL . '/modules/' . $mydirname . '/admin/prefix_manager.php', 10, htmlspecialchars($message, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    // The server keeps checking the foreign keys, also those of other databases that
    // this account cannot see. A table goes only after the tables that refer to it,
    // so try again as long as something goes.
    $dropAll = static function (array $names) use ($db): array {
        do {
            $errors = [];
            $failed = [];
            foreach ($names as $table) {
                if (!$db->exec('DROP TABLE ' . prefixManagerQuoteIdentifier($table))) {
                    $errors[] = htmlspecialchars("error: DROP TABLE ($table) " . $db->error(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $failed[] = $table;
                }
            }
            $progress = count($failed) < count($names);
            $names    = $failed;
        } while ($failed && $progress);

        return $errors;
    };

    // The tables of users and of comments go last, and only if all others are gone.
    // The page finds a prefix by its comments, so a delete that failed can be repeated.
    // If they refer to other tables themselves, they must go before those.
    $sql = 'SELECT DISTINCT TABLE_NAME AS child FROM information_schema.KEY_COLUMN_USAGE'
        . ' WHERE REFERENCED_TABLE_NAME IS NOT NULL AND TABLE_SCHEMA = ' . $db->quote(XOOPS_DB_NAME);
    $result = $db->query($sql);
    if (!$result instanceof \mysqli_result) {
        throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
    }
    $children = [];
    while (false !== ($row = $db->fetchArray($result))) {
        $children[] = $fold($row['child']);
    }
    $users      = [];
    $comments   = [];
    $others     = [];
    foreach ($dropTables as $table) {
        match (in_array($fold($table), $children, true) ? '' : $fold($table)) {
            $fold($prefix . '_users')         => $users[]    = $table,
            $fold($prefix . '_xoopscomments') => $comments[] = $table,
            default                           => $others[]   = $table,
        };
    }
    $dropErrors = $dropAll($others) ?: $dropAll($users) ?: $dropAll($comments);

    redirect_header(XOOPS_URL . '/modules/' . $mydirname . '/admin/prefix_manager.php', $dropErrors ? 10 : 1, $dropErrors ? implode('<br>', $dropErrors) : _AM_MSG_DBUPDATED);
    exit;
}

// begin of Output
$moduleWorkspace->header();
include __DIR__ . '/mymenu.php';

// query
$sql = 'SHOW TABLE STATUS FROM `' . XOOPS_DB_NAME . '`';
$srs = $db->query($sql);
if (!$db->isResultSet($srs) || !($srs instanceof \mysqli_result)) {
    throw new RuntimeException(
        \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
        E_USER_ERROR,
    );
}
if (!$db->getRowsNum($srs)) {
    die('You are not allowed to copy tables');
    $moduleWorkspace->footer();
    exit;
}

// search prefixes
$tables   = [];
$prefixes = [];
$updated  = [];
while (false !== ($row_table = $db->fetchArray($srs))) {
    if (str_ends_with($row_table['Name'], '_xoopscomments')) {
        $prefixes[] = [
            'name'    => substr($row_table['Name'], 0, -strlen('_xoopscomments')),
            'updated' => $row_table['Update_time'],
        ];
    }
    if (str_ends_with($row_table['Name'], '_users')) {
        $updated[substr($row_table['Name'], 0, -strlen('_users'))] = $row_table['Update_time'];
    }
    $tables[] = $row_table['Name'];
}

// table
echo '
<h3>' . _AM_H3_PREFIXMAN . "</h3>
<table class='outer' width='95%'>
    <tr>
        <th>" . _AM_PROTECTOR_PREFIX . '</th>
        <th>' . _AM_PROTECTOR_TABLES . '</th>
        <th>' . _AM_PROTECTOR_UPDATED . '</th>
        <th>' . _AM_PROTECTOR_COPY . '</th>
        <th>' . _AM_PROTECTOR_ACTIONS . '</th>
    </tr>
';

foreach ($prefixes as $prefix) {

    // count the number of tables with the prefix
    $table_count       = 0;
    $has_xoopscomments = false;
    foreach ($tables as $table) {
        if ($table == $prefix['name'] . '_xoopscomments') {
            $has_xoopscomments = true;
        }
        if (prefixManagerOwnsTable($table, $prefix['name'], $tables, $fold)) {
            ++$table_count;
        }
    }

    // check if prefix_xoopscomments exists
    if (!$has_xoopscomments) {
        continue;
    }

    $prefix['updated'] = $updated[$prefix['name']] ?? $prefix['updated'];
    $prefix4disp  = htmlspecialchars($prefix['name'], ENT_QUOTES | ENT_HTML5);
    $ticket_input = $GLOBALS['xoopsSecurity']->getTokenHTML();

    if ($prefix['name'] == XOOPS_DB_PREFIX || prefixOverlapsWorkingPrefix($prefix['name'], $fold)) {
        $del_button   = '';
        $style_append = 'font-weight:bold';
    } else {
        $del_button   = "<input type='submit' name='delete' value='delete' onclick='return confirm(\"" . _AM_CONFIRM_DELETE . "\")' />";
        $style_append = '';
    }

    echo "
    <tr>
        <td class='odd' style='$style_append;'>$prefix4disp</td>
        <td class='odd' style='text-align:end;$style_append;'>$table_count</td>
        <td class='odd' style='text-align:end;$style_append;'>{$prefix['updated']}</td>
        <td class='odd' style='text-align:center;$style_append;' nowrap='nowrap'>
            <form action='?page=prefix_manager' method='POST' style='margin:0;'>
                $ticket_input
                <input type='hidden' name='old_prefix' value='$prefix4disp' />
                <input type='text' name='new_prefix' size='8' maxlength='16' />
                <input type='submit' name='copy' value='copy' />
            </form>
        </td>
        <td class='odd' style='text-align:center;$style_append;'>
            <form action='?page=prefix_manager' method='POST' style='margin:0;'>
                $ticket_input
                <input type='hidden' name='prefix' value='$prefix4disp' />
                $del_button
                <input type='submit' name='backup' value='backup' onclick='this.form.target=\"_blank\"' />
            </form>
        </td>
    </tr>\n";
}

echo '
</table>
<p>' . sprintf(_AM_TXT_HOWTOCHANGEDB, XOOPS_VAR_PATH, XOOPS_DB_PREFIX) . '</p>

';

$moduleWorkspace->footer();
