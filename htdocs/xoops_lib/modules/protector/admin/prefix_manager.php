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

function prefixManagerRewriteForeignKeys(string $sql, string $oldPrefix, string $newPrefix): string
{
    // Match the foreign-key clauses emitted by SHOW CREATE TABLE, including quoted names.
    $identifier = '`(?:``|[^`])+`';
    $pattern = '/^(\h*CONSTRAINT\h+)(' . $identifier . ')(\h+FOREIGN KEY\h+.*?\h+REFERENCES\h+)'
        . '(?:(' . $identifier . ')\.)?(' . $identifier . ')(?=\h*\()/im';
    $rename = static function (string $quoted) use ($oldPrefix, $newPrefix): string {
        $name = str_replace('``', '`', substr($quoted, 1, -1));
        return str_starts_with($name, $oldPrefix . '_')
            ? prefixManagerQuoteIdentifier($newPrefix . substr($name, strlen($oldPrefix)))
            : $quoted;
    };

    return preg_replace_callback($pattern, static function (array $match) use ($rename): string {
        $schema = $match[4];
        $table = $schema === '' || $schema === prefixManagerQuoteIdentifier(XOOPS_DB_NAME)
            ? $rename($match[5])
            : $match[5];

        return $match[1] . $rename($match[2]) . $match[3] . ($schema === '' ? '' : $schema . '.') . $table;
    }, $sql) ?? $sql;
}

function prefixManagerWithoutForeignKeyChecks(XoopsMySQLDatabase $db, callable $operation): mixed
{
    $sql = 'SET @protector_fk_checks = @@SESSION.FOREIGN_KEY_CHECKS, SESSION FOREIGN_KEY_CHECKS = 0';
    if (!$db->exec($sql)) {
        throw new RuntimeException(sprintf(_DB_QUERY_ERROR, $sql) . $db->error());
    }

    try {
        return $operation();
    } finally {
        $sql = 'SET SESSION FOREIGN_KEY_CHECKS = @protector_fk_checks';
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
        redirect_header(XOOPS_URL . '/modules/protector/admin/prefix_manager.php', 3, $e->getMessage());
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
    $copyErrors = prefixManagerWithoutForeignKeyChecks($db, static function () use ($db, $srs, $old_prefix, $new_prefix): array {
        $errors = [];
        while (false !== ($row_table = $db->fetchArray($srs))) {
            $old_table = $row_table['Name'];
            if (substr($old_table, 0, strlen($old_prefix) + 1) !== $old_prefix . '_') {
                continue;
            }

            $new_table = $new_prefix . substr($old_table, strlen($old_prefix));

            $oldIdentifier = prefixManagerQuoteIdentifier($old_table);
            $newIdentifier = prefixManagerQuoteIdentifier($new_table);
            $sql = "SHOW CREATE TABLE $oldIdentifier";
            $crs = $db->query($sql);
            if (!$db->isResultSet($crs) || !($crs instanceof \mysqli_result)) {
                throw new RuntimeException(
                    \sprintf(_DB_QUERY_ERROR, $sql) . $db->error(),
                    E_USER_ERROR,
                );
            }

            if (!$db->getRowsNum($crs)) {
                $errors[] = htmlspecialchars("error: SHOW CREATE TABLE ($old_table)", ENT_QUOTES | ENT_HTML5);
                continue;
            }
            $row_create = $db->fetchArray($crs);
            if (isset($row_create['Create View'])) {
                continue;
            }
            $create_old = "CREATE TABLE $oldIdentifier";
            $create_sql = (string) ($row_create['Create Table'] ?? '');
            if (!str_starts_with($create_sql, $create_old)) {
                $errors[] = htmlspecialchars("error: SHOW CREATE TABLE ($old_table)", ENT_QUOTES | ENT_HTML5);
                continue;
            }
            $create_sql = "CREATE TABLE $newIdentifier" . substr($create_sql, strlen($create_old));
            $create_sql = prefixManagerRewriteForeignKeys($create_sql, $old_prefix, $new_prefix);

            $crs = $db->exec($create_sql);
            if (!$crs) {
                $errors[] = htmlspecialchars("error: CREATE TABLE ($new_table)", ENT_QUOTES | ENT_HTML5);
                continue;
            }

            $irs = $db->exec("INSERT INTO $newIdentifier SELECT * FROM $oldIdentifier");
            if (!$irs) {
                $errors[] = htmlspecialchars("error: INSERT INTO ($new_table)", ENT_QUOTES | ENT_HTML5);
                continue;
            }
        }

        return $errors;
    });

    redirect_header('index.php?page=prefix_manager', 1, $copyErrors ? implode('<br>', $copyErrors) : _AM_MSG_DBUPDATED);
    exit;

    // DUMP INTO A LOCAL FILE
} elseif (Request::hasVar('backup', 'POST') && Request::hasVar('prefix', 'POST')) {
    try {
        $prefix = validatePrefix(Request::getString('prefix', '', 'POST'));
    } catch (InvalidArgumentException $e) {
        redirect_header(XOOPS_URL . '/modules/protector/admin/prefix_manager.php', 3, $e->getMessage());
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
        . "SET NAMES $charset;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n";
    $rowLimit = 100;

    while (false !== ($row_table = $db->fetchArray($srs))) {
        $table = $row_table['Name'];
        if (substr($table, 0, strlen($prefix) + 1) !== $prefix . '_') {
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

        $exportString .= "\nDROP TABLE IF EXISTS $identifier;\n{$create['Create Table']};\n\n";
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

        $exportString .= $insertValues;
        if ($db->isResultSet($result) && $result instanceof \mysqli_result) {
            $db->freeRecordSet($result);
        }
    }
    $exportString .= "SET CHARACTER_SET_CLIENT = @protector_charset_client;\n"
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
    header('Content-Length: ' . strlen($exportString));
    set_time_limit(0);
    echo $exportString;
    exit;

    // DROP TABLES
} elseif (Request::hasVar('delete', 'POST') && Request::hasVar('prefix', 'POST')) {
    try {
        $prefix = validatePrefix(Request::getString('prefix', '', 'POST'));
    } catch (InvalidArgumentException $e) {
        redirect_header(XOOPS_URL . '/modules/protector/admin/prefix_manager.php', 3, $e->getMessage());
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

    $dropErrors = prefixManagerWithoutForeignKeyChecks($db, static function () use ($db, $srs, $prefix, $fold): array {
        $errors = [];
        while (false !== ($row_table = $db->fetchArray($srs))) {
            $table = $row_table['Name'];
            if (substr($table, 0, strlen($prefix) + 1) !== $prefix . '_') {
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
            if (!$db->exec('DROP TABLE ' . prefixManagerQuoteIdentifier($table))) {
                $errors[] = htmlspecialchars("error: DROP TABLE ($table) " . $db->error(), ENT_QUOTES | ENT_HTML5);
            }
        }

        return $errors;
    });

    redirect_header('index.php?page=prefix_manager', 1, $dropErrors ? implode('<br>', $dropErrors) : _AM_MSG_DBUPDATED);
    exit;
}

// begin of Output
xoops_cp_header();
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
    xoops_cp_footer();
    exit;
}

// search prefixes
$tables   = [];
$prefixes = [];
while (false !== ($row_table = $db->fetchArray($srs))) {
    if (substr($row_table['Name'], -6) === '_users') {
        $prefixes[] = [
            'name'    => substr($row_table['Name'], 0, -6),
            'updated' => $row_table['Update_time'],
        ];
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
        if (substr($table, 0, strlen($prefix['name']) + 1) === $prefix['name'] . '_') {
            ++$table_count;
        }
    }

    // check if prefix_xoopscomments exists
    if (!$has_xoopscomments) {
        continue;
    }

    $prefix4disp  = htmlspecialchars($prefix['name'], ENT_QUOTES | ENT_HTML5);
    $ticket_input = $GLOBALS['xoopsSecurity']->getTokenHTML();

    if ($prefix['name'] == XOOPS_DB_PREFIX || prefixOverlapsWorkingPrefix($prefix['name'], $fold)) {
        $del_button   = '';
        $style_append = 'background-color:#FFFFFF';
    } else {
        $del_button   = "<input type='submit' name='delete' value='delete' onclick='return confirm(\"" . _AM_CONFIRM_DELETE . "\")' />";
        $style_append = '';
    }

    echo "
    <tr>
        <td class='odd' style='$style_append;'>$prefix4disp</td>
        <td class='odd' style='text-align:right;$style_append;'>$table_count</td>
        <td class='odd' style='text-align:right;$style_append;'>{$prefix['updated']}</td>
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

xoops_cp_footer();
