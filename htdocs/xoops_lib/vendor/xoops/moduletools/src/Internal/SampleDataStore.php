<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Internal;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */

use Xmf\Yaml;
use Xoops\ModuleTools\Testdata\FieldMap;
use Xoops\ModuleTools\Testdata\GenerationMode;
use Xoops\ModuleTools\Testdata\GenerationRequest;
use Xoops\ModuleTools\Testdata\GenerationResult;
use Xoops\ModuleTools\Testdata\Generator;
use Xoops\ModuleTools\Testdata\XoopsDbRowWriter;
use Xmf\Permissions\CoreGroupPermissionGateway;
use Xoops\Helpers\Utility\Filesystem;

/**
 * @internal Sample-data import/export for one installed module.
 * @phpstan-type ImportResult array{tables: list<string>, grants: 'replaced'|'absent'|'empty'|'mixed', skippedGrants: int, untransacted: array<string, null|string>, unverifiedForeignKeys: list<string>}
 */
final readonly class SampleDataStore
{
    // Override completion_type so the caller keeps its session without starting another transaction.
    private const ROLLBACK = 'ROLLBACK AND NO CHAIN NO RELEASE';

    /** @var list<string> */
    private array $tables;

    private XoopsDbRowWriter $writer;

    /** @param array<int|string, mixed> $tables the manifest's table names; its keys are ignored */
    public function __construct(
        private object $db,
        private int $moduleId,
        array $tables,
        private ?string $varPath = null,
    ) {
        $this->writer = new XoopsDbRowWriter($db);
        if ($moduleId < 1) {
            throw new \RuntimeException('The module has no valid sample-data manifest.');
        }
        $names = [];
        foreach ($tables as $table) {
            if (!self::moduleTable($table)) {
                throw new \RuntimeException('The module sample-data manifest contains an invalid table.');
            }
            $names[] = $table;
        }
        if (count($names) !== count(array_unique(array_map(strtolower(...), $names)))) {
            throw new \RuntimeException('The module sample-data manifest contains duplicate tables.');
        }
        $this->tables = $names;
    }

    private static function receiptDirectory(?string $varPath): string
    {
        $varPath ??= defined('XOOPS_VAR_PATH') ? constant('XOOPS_VAR_PATH') : null;
        if (!is_string($varPath) || trim($varPath) === '') {
            throw new \RuntimeException('Sample data requires an injected variable directory or XOOPS_VAR_PATH.');
        }
        $directory = rtrim($varPath, '/\\') . '/data';
        if (
            !is_dir($varPath) || PathContainment::isLink($directory)
            || (file_exists($directory) && (!is_dir($directory) || !Filesystem::isWithin($directory, $varPath)))
        ) {
            throw new \RuntimeException('The sample export receipt directory is missing or invalid.');
        }

        return $directory;
    }

    public static function catalog(string $root, ?string $varPath = null): SampleSets
    {
        return new SampleSets($root, self::receiptDirectory($varPath));
    }

    /**
     * The module's fixtures and, when the module ships one, its permission fixture. A permission
     * row that is not a grant group_permission can store (see validGrant()) is left out and
     * counted. The permission fixture is left out whole when it holds no valid grant, or valid
     * grants of more than one source module (invalid rows are still counted).
     *
     * @return array{fixtures: array<string, list<array<string, mixed>>>, grants: 'replaced'|'absent'|'empty'|'mixed', skipped: int}
     */
    private function readFixtures(string $directory): array
    {
        $files = SampleSets::fixtureFiles($directory);
        $fixtures = [];
        foreach ($this->tables as $table) {
            $rows = $this->fixtureRows($directory, $table, $files[$table] ?? null) ?? throw new \RuntimeException("Missing sample fixture for $table.");
            foreach ($rows as $row) {
                if (!self::validRow($row)) {
                    throw new \RuntimeException("Invalid row in $table.");
                }
            }
            /** @var list<array<string, mixed>> $rows */
            $fixtures[$table] = $rows;
        }
        $rows = $this->fixtureRows($directory, 'group_permission', $files['group_permission'] ?? null);
        if ($rows === null) {
            // Without a permission fixture the module's grants stay as they are.
            return ['fixtures' => $fixtures, 'grants' => 'absent', 'skipped' => 0];
        }
        $columns = $rows === [] ? [] : $this->columns('group_permission');
        $grants = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                unset($row['gperm_id']);
            }
            if (self::validGrant($row, $columns)) {
                /** @var array<string, mixed> $row */
                $grants[] = $row;
            }
        }
        $skipped = count($rows) - count($grants);
        if ($grants === []) {
            // Replacing the grants with none would only delete them: they stay as they are.
            return ['fixtures' => $fixtures, 'grants' => 'empty', 'skipped' => $skipped];
        }
        $sources = array_unique(array_map(intval(...), array_column($grants, 'gperm_modid')));
        if (count($sources) > 1) {
            // Which module's grants are meant is unknown: the grants stay as they are.
            return ['fixtures' => $fixtures, 'grants' => 'mixed', 'skipped' => $skipped];
        }
        $fixtures['group_permission'] = array_map(function (array $row): array {
            $row['gperm_modid'] = $this->moduleId;
            return $row;
        }, $grants);
        return ['fixtures' => $fixtures, 'grants' => 'replaced', 'skipped' => $skipped];
    }

    /**
     * A fixture's rows, without its keys (a list, or rows keyed by any integers). An empty
     * permission fixture holds no rows.
     *
     * @return null|list<mixed> null when the file does not exist
     */
    private function fixtureRows(string $directory, string $table, ?string $file): ?array
    {
        if (null === $file) {
            return null;
        }
        if (PathContainment::isLink($file)) {
            throw new \RuntimeException("Linked sample fixture for $table.");
        }
        $real = realpath($file);
        if ($real === false || !PathContainment::isInside($real, $directory) || !is_file($real)) {
            throw new \RuntimeException("Missing sample fixture for $table.");
        }
        $rows = Yaml::readWrapped($real);
        if ($rows === null && $table === 'group_permission') {
            return [];
        }
        if (!is_array($rows) || count(array_filter(array_keys($rows), is_int(...))) !== count($rows)) {
            throw new \RuntimeException("Invalid sample fixture for $table. Use [] for an empty table.");
        }
        return array_values($rows);
    }

    private static function validRow(mixed $row): bool
    {
        if (!is_array($row) || $row === []) {
            return false;
        }
        foreach ($row as $column => $value) {
            if (!is_string($column) || !self::identifier($column) || (!is_scalar($value) && $value !== null)) {
                return false;
            }
        }
        return true;
    }

    /**
     * A grant group_permission can store: a name, a group id of at least 1, an item id of at
     * least 0, a source module id (when given) of at least 1; only columns the table has, every
     * value within its column's range (integer range, character length, NULL only where allowed),
     * and every required column but gperm_modid given. gperm_id is dropped before.
     *
     * @param array<string, array{type: string, nullable: bool, autoIncrement: bool, generated: bool, required: bool}> $columns
     */
    private static function validGrant(mixed $row, array $columns): bool
    {
        $grant = self::validRow($row)
            && isset($row['gperm_name']) && is_string($row['gperm_name']) && $row['gperm_name'] !== ''
            && filter_var($row['gperm_groupid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            && filter_var($row['gperm_itemid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) !== false
            && (!array_key_exists('gperm_modid', $row)
                || filter_var($row['gperm_modid'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false);
        if (!$grant) {
            return false;
        }
        foreach ($row as $column => $value) {
            if (!isset($columns[$column]) || !self::fits($columns[$column], $value)) {
                return false;
            }
        }
        // gperm_modid is filled in for every grant later.
        foreach ($columns as $column => $field) {
            if ($field['required'] && $column !== 'gperm_modid' && !array_key_exists($column, $row)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether a fixture value can be stored in a column without being refused, clamped or cut:
     * integer columns by their range, CHAR/VARCHAR by length, NULL only in a nullable column.
     * Other types are not checked.
     *
     * @param array{type: string, nullable: bool, autoIncrement: bool, generated: bool, required: bool} $column
     */
    private static function fits(array $column, mixed $value): bool
    {
        if ($value === null) {
            return $column['nullable'];
        }
        if (preg_match('/^(tinyint|smallint|mediumint|int|integer|bigint)\b(?:\(\d+\))?( unsigned)?/', $column['type'], $m) === 1) {
            $bits = 8 * ['tinyint' => 1, 'smallint' => 2, 'mediumint' => 3, 'int' => 4, 'integer' => 4, 'bigint' => 8][$m[1]];
            $unsigned = ($m[2] ?? '') !== '';
            $max = $bits === 64 ? PHP_INT_MAX : ($unsigned ? (1 << $bits) - 1 : (1 << ($bits - 1)) - 1);
            $min = $unsigned ? 0 : ($bits === 64 ? PHP_INT_MIN : -(1 << ($bits - 1)));
            return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) !== false;
        }
        if (preg_match('/^(?:var)?char\((\d+)\)/', $column['type'], $m) === 1) {
            return mb_strlen((string) $value, 'UTF-8') <= (int) $m[1];
        }
        return true;
    }

    /**
     * The table's columns, as SHOW COLUMNS gives them; a column without a type is not range-checked.
     * autoIncrement: MySQL fills in a NULL written to it. generated: a VIRTUAL or STORED generated
     * column, which refuses any written value (not DEFAULT_GENERATED, an expression default).
     * required: a row must give it, as a NOT NULL column without a default that MySQL does not
     * fill in (not AUTO_INCREMENT, generated or ENUM); in strict SQL mode an INSERT that leaves it
     * out is refused.
     *
     * @return array<string, array{type: string, nullable: bool, autoIncrement: bool, generated: bool, required: bool}>
     */
    private function columns(string $table): array
    {
        $result = $this->query('SHOW COLUMNS FROM ' . $this->quotedTable($table), "read columns for $table");
        $columns = [];
        try {
            while (is_array($field = $this->db->fetchArray($result))) {
                $extra = strtolower((string) ($field['Extra'] ?? ''));
                $nullable = ($field['Null'] ?? 'YES') !== 'NO';
                $autoIncrement = str_contains($extra, 'auto_increment');
                $generated = preg_match('/\b(virtual|stored|persistent) generated\b/', $extra) === 1;
                $type = strtolower((string) ($field['Type'] ?? ''));
                $columns[(string) $field['Field']] = [
                    'type' => $type,
                    'nullable' => $nullable,
                    'autoIncrement' => $autoIncrement,
                    'generated' => $generated,
                    // SHOW COLUMNS gives Default NULL for a column without a default. An ENUM
                    // without one takes its first member, in strict SQL mode too.
                    'required' => !$nullable && ($field['Default'] ?? null) === null && !$autoIncrement && !$generated
                        && !str_starts_with($type, 'enum('),
                ];
            }
            // A fetch that fails part way would leave columns out of the list.
            if (method_exists($this->db, 'errno') && $this->db->errno()) {
                throw new \RuntimeException("Failed while reading columns for $table.");
            }
        } finally {
            $this->db->freeRecordSet($result);
        }
        return $columns;
    }

    /**
     * Replaces the module's tables and, when a permission fixture with valid grants of one source
     * module exists, its grants.
     *
     * @return ImportResult
     *         the replaced tables; what became of the grants (replaced; left as they are because
     *         the module has no permission fixture, because it holds no valid grant, or because it
     *         holds grants of more than one source module); the permission rows left out as
     *         invalid; and what replaceLocked() reports
     */
    public function load(string $directory, object $permissionHandler): array
    {
        return $this->withModuleLock(fn () => $this->loadLocked($directory, $permissionHandler));
    }

    /** @return ImportResult */
    public function loadLocked(string $directory, object $permissionHandler, ?callable $copyUploads = null): array
    {
        ['fixtures' => $fixtures, 'grants' => $grants, 'skipped' => $skipped] = $this->readFixtures($directory);
        $report = static fn (array $outcome): array => [
            'tables' => array_keys($fixtures),
            'grants' => $grants,
            'skippedGrants' => $skipped,
            ...$outcome,
        ];
        if (!isset($fixtures['group_permission'])) {
            return $report($this->replaceLocked($fixtures, [], $copyUploads));
        }
        if (($permissionHandler->db ?? null) !== $this->db) {
            throw new \RuntimeException('Permission locks and sample writes require the same connection.');
        }
        $gateway = new CoreGroupPermissionGateway($permissionHandler);
        $items = $this->permissionItems(false);
        foreach ($fixtures['group_permission'] as $row) {
            $items[(int) $row['gperm_itemid']] = true;
        }
        ksort($items, SORT_NUMERIC);
        $outcome = [];
        $operation = function () use ($fixtures, $items, $copyUploads, &$outcome): void {
            $outcome = $this->replaceLocked($fixtures, $items, $copyUploads);
        };
        // Build from the end so locks are acquired in ascending order and released in reverse.
        foreach (array_reverse(array_keys($items)) as $itemId) {
            $operation = function () use ($gateway, $itemId, $operation): void {
                ['locked' => $acquired] = $gateway->withItemLock($this->moduleId, $itemId, $operation);
                if (!$acquired) {
                    throw new \RuntimeException('Unable to lock module permissions for sample import. Retry the import.');
                }
            };
        }
        $operation();
        return $report($outcome);
    }

    /** @return array<int, true> */
    private function permissionItems(bool $forUpdate): array
    {
        $sql = 'SELECT gperm_itemid FROM ' . $this->quotedTable('group_permission') . $this->scope('group_permission');
        $result = $this->query($sql . ($forUpdate ? ' FOR UPDATE' : ''), 'read permission item ids');
        $items = [];
        try {
            while (is_array($row = $this->db->fetchArray($result))) {
                $id = filter_var($row['gperm_itemid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($id === false) {
                    throw new \RuntimeException('Invalid permission item id during sample import.');
                }
                $items[$id] = true;
            }
            if (method_exists($this->db, 'errno') && $this->db->errno()) {
                throw new \RuntimeException('Failed while reading permission item ids.');
            }
        } finally {
            $this->db->freeRecordSet($result);
        }
        return $items;
    }

    /**
     * @return array{untransacted: array<string, null|string>, unverifiedForeignKeys: list<string>}
     *         what replaceLocked() reports
     */
    public function clear(): array
    {
        // Clearing module tables has historically preserved the module's permissions.
        return $this->withModuleLock(fn () => $this->replaceLocked(array_fill_keys($this->tables, [])));
    }

    /** @param array<string, ?string> $confirmedEngines */
    public function checkReplacement(FieldMap $map, array $confirmedEngines): void
    {
        foreach ($map->replaceableTables() as $target) {
            $table = $target->name();
            $engine = $this->storageEngine($table);
            $expected = array_key_exists($table, $confirmedEngines) ? $confirmedEngines[$table] : 'INNODB';
            if ($expected !== $engine) {
                throw new \RuntimeException("The storage engine for $table changed. Review the replacement again.");
            }
            if ($engine !== 'MYISAM' && !$this->writer->assertNoDeleteCascade($table)) {
                throw new \RuntimeException("Cannot verify incoming foreign keys for $table. Replace requires access to the full InnoDB catalog (PROCESS). No data was changed.");
            }
        }
    }

    /** @param array<string, ?string> $confirmedEngines */
    public function generate(FieldMap $map, GenerationRequest $request, array $confirmedEngines = []): GenerationResult
    {
        return $this->withModuleLock(function () use ($map, $request, $confirmedEngines): GenerationResult {
            if ($request->mode === GenerationMode::Replace) {
                $this->checkReplacement($map, $confirmedEngines);
            }

            return (new Generator($this->writer))->generate($map, $request, $confirmedEngines);
        });
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function withModuleLock(callable $operation): mixed
    {
        $scope = $this->db->prefix('modules') . ':samples:' . $this->moduleId;
        $name = "SHA2(CONCAT(DATABASE(), '/', " . $this->db->quote($scope) . "), 256)";
        // Never release a caller's existing hold if the server's next answer is lost.
        $owner = $this->firstRow("SELECT IS_USED_LOCK($name) <=> CONNECTION_ID() AS already_held");
        if ((int) ($owner['already_held'] ?? 1) !== 0) {
            throw new \RuntimeException('Unable to establish ownership of the sample lock.');
        }
        $release = true;
        try {
            $lock = $this->firstRow("SELECT GET_LOCK($name, 5) AS sample_lock");
            $release = !isset($lock['sample_lock']) || (int) $lock['sample_lock'] === 1;
            if (!isset($lock['sample_lock']) || (int) $lock['sample_lock'] !== 1) {
                throw new \RuntimeException('Unable to lock the module for sample replacement. Retry later.');
            }
            return $operation();
        } finally {
            if ($release) {
                try {
                    $released = $this->firstRow("SELECT RELEASE_LOCK($name) AS sample_lock");
                } catch (\Throwable) {
                    $released = false;
                }
                if ((int) ($released['sample_lock'] ?? 0) !== 1) {
                    error_log('ModuleTools could not confirm sample lock release. Close this database session.');
                }
            }
        }
    }

    /**
     * Runs in one transaction when every table written is known to be InnoDB. Otherwise it runs
     * without one, after the same checks, and a failure after the first write is reported as not
     * rolled back. Needs no global privilege: an engine or foreign keys the account cannot read
     * are reported, not refused. It refuses, before the first write, a cascading foreign key it
     * can see, an unknown column, NULL in a column that requires a value, a row that leaves out a
     * NOT NULL column without a default, a grant item that was not locked, and, in a transaction,
     * a table whose engine is no longer InnoDB (or can no longer be read) under the lock. The module lock does not provide rollback.
     *
     * @param array<string, list<array<string, mixed>>> $fixtures
     * @param array<int, true> $lockedItems
     *
     * @return array{untransacted: array<string, null|string>, unverifiedForeignKeys: list<string>}
     *         the tables that kept it out of a transaction, with their storage engines (null: the
     *         engine could not be read), empty when it ran in one; and the tables whose incoming
     *         foreign keys could not be read in full
     */
    private function replaceLocked(array $fixtures, array $lockedItems = [], ?callable $copyUploads = null): array
    {
        if ($fixtures === []) {
            if (null !== $copyUploads) {
                $copyUploads();
            }
            return ['untransacted' => [], 'unverifiedForeignKeys' => []];
        }
        $db = $this->db;
        $untransacted = [];
        $unverified = [];
        foreach (array_keys($fixtures) as $table) {
            $engine = $this->storageEngine($table);
            if ($engine !== 'INNODB') {
                $untransacted[$table] = $engine;
            }
        }
        $transaction = $untransacted === [];
        if ($transaction) {
            // MySQL refuses SET TRANSACTION inside an active transaction. Avoid the
            // implicit commit START TRANSACTION would otherwise cause for the caller.
            $this->execute('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'start an independent sample replacement');
            $this->execute('START TRANSACTION', 'begin sample replacement');
        }
        $touched = [];
        try {
            foreach ($fixtures as $table => $rows) {
                // In a transaction, take the metadata lock and look at the engine again under it.
                if ($transaction && $this->storageEngine($table, true) !== 'INNODB') {
                    throw new \RuntimeException("The storage engine of $table changed during the sample replacement. No rows were modified.");
                }
                // Only InnoDB tables have foreign keys; a table of unknown engine is checked too.
                // Foreign keys that cannot be read keep the transaction: an InnoDB cascade inside it
                // is rolled back with it, so leaving it would only lose that protection.
                if (!isset($untransacted[$table]) && !$this->writer->assertNoDeleteCascade($table)) {
                    $unverified[] = $table;
                }
                $fields = $this->columns($table);
                foreach ($rows as $row) {
                    if (array_diff_key($row, $fields)) {
                        throw new \RuntimeException("Unknown column in $table.");
                    }
                    // Refused before the first write: without a transaction the DELETE would stay.
                    foreach ($row as $column => $value) {
                        if ($fields[$column]['generated']) {
                            throw new \RuntimeException("The generated column $column of $table cannot be written. No sample rows were modified.");
                        }
                        if ($value === null && !$fields[$column]['nullable'] && !$fields[$column]['autoIncrement']) {
                            throw new \RuntimeException("NULL in the required column $column of $table. No sample rows were modified.");
                        }
                    }
                    foreach ($fields as $column => $field) {
                        if ($field['required'] && !array_key_exists($column, $row)) {
                            throw new \RuntimeException("The required column $column of $table is missing from a row. No sample rows were modified.");
                        }
                    }
                }
            }
            // In a transaction this locking read covers module rows and gaps until commit; without
            // one, only the item locks held around this call guard the grants, against writers that take them too.
            if (isset($fixtures['group_permission']) && array_diff_key($this->permissionItems(true), $lockedItems)) {
                throw new \RuntimeException('Module permissions changed during sample import. Retry the import.');
            }
            // Finish uploads after schema checks, before even a nontransactional DELETE.
            if (null !== $copyUploads) {
                $copyUploads();
            }
            foreach ($fixtures as $table => $rows) {
                $name = $this->quotedTable($table);
                $touched[] = $table;
                $scope = $this->scope($table);
                if ($table === 'group_permission') {
                    // A new item can appear after the census on non-transactional tables.
                    $scope .= ' AND gperm_itemid IN (' . implode(',', array_keys($lockedItems)) . ')';
                }
                $this->execute("DELETE FROM $name" . $scope, "clear $table");
                foreach ($rows as $row) {
                    $keys = implode('`, `', array_keys($row));
                    // A YAML true/false is 1/0, as for a boolean column; (string) false would be ''.
                    $values = array_map(fn ($v) => $v === null ? 'NULL' : $db->quote(is_bool($v) ? (string) (int) $v : (string) $v), $row);
                    $this->execute("INSERT INTO $name (`$keys`) VALUES (" . implode(', ', $values) . ')', "insert into $table");
                }
            }
            if ($transaction) {
                $this->execute('COMMIT AND NO CHAIN NO RELEASE', 'commit sample replacement');
            }
        } catch (\Throwable $failure) {
            if (!$transaction) {
                if ($touched === []) {
                    throw $failure;
                }
                throw new \RuntimeException(sprintf(
                    'Sample replacement failed and could not be rolled back, because %s. These tables may be partly replaced: %s. Restore them from your backup. Cause: %s',
                    self::engineList($untransacted),
                    implode(', ', $touched),
                    $failure->getMessage(),
                ), 0, $failure);
            }
            try {
                $rolledBack = (bool) $db->exec(self::ROLLBACK);
            } catch (\Throwable) {
                $rolledBack = false;
            }
            if (!$rolledBack) {
                throw new \RuntimeException('Unable to confirm rollback. Verify the tables against the backup: ' . implode(', ', array_keys($fixtures)), 0, $failure);
            }
            if ($touched === []) {
                throw $failure;
            }
            // Writes of triggers into non-transactional tables are not rolled back, so no more is claimed.
            throw new \RuntimeException('Sample replacement failed and its transaction was rolled back. Cause: ' . $failure->getMessage(), 0, $failure);
        }
        return ['untransacted' => $untransacted, 'unverifiedForeignKeys' => $unverified];
    }

    /**
     * "group_permission uses MYISAM", for the tables that kept a replacement out of a transaction;
     * "the storage engine of items could not be read" for one whose engine is unknown.
     *
     * @param array<string, null|string> $engines
     */
    public static function engineList(array $engines): string
    {
        return implode(', ', array_map(
            static fn (string $table, ?string $engine): string => $engine === null ? "the storage engine of $table could not be read" : "$table uses $engine",
            array_keys($engines),
            $engines,
        ));
    }

    /**
     * Exports the module's tables and grants, read from one snapshot (or, with a table that is not
     * InnoDB, under read locks on all of them), into a new Exports-<date>-<random> folder of
     * $directory. The files are written to a .partial- folder first, which is removed when the
     * export fails, and renamed only when every file is complete.
     *
     * @param array<string, array<string, string>> $uploads
     * @return string the published folder
     */
    public function export(string $directory, string $label = '', string $version = '', array $uploads = []): string
    {
        $catalog = self::catalog(dirname($directory), $this->varPath);
        $suffix = date('Y-m-d-H-i-s') . '-' . bin2hex(random_bytes(4));
        $staging = $directory . '/.partial-' . $suffix;
        $published = $directory . '/Exports-' . $suffix;
        if (!@mkdir($staging, 0755)) {
            throw new \RuntimeException('Unable to create a sample export directory.');
        }
        try {
            $capture = function (array $tables) use ($catalog, $staging, $label, $version, $uploads): string {
                $this->writeFixtures($staging, $tables);
                return $catalog->stageManifest($staging, $label, $version, $uploads);
            };
            $fingerprint = $this->exportSnapshot($capture);
            $catalog->publish($staging, $published, $fingerprint);
        } catch (\Throwable $failure) {
            // Only this call's staging folder; a published folder no longer has that name.
            if (!Filesystem::deleteDirectory($staging) && is_dir($staging)) {
                throw new \RuntimeException($failure->getMessage() . ' The unfinished export folder '
                    . basename($staging) . ' could not be removed from the sample-data folder. Delete it.', 0, $failure);
            }
            throw $failure;
        }
        return $published;
    }

    /** @param callable(list<string>): string $capture */
    private function exportSnapshot(callable $capture): string
    {
        $tables = [...$this->tables, 'group_permission'];
        $this->startExportSnapshot();
        $transactional = true;
        try {
            foreach ($tables as $table) {
                if ($this->storageEngine($table) !== 'INNODB') {
                    $transactional = false;
                }
            }
            if ($transactional) {
                return $capture($tables);
            }
        } finally {
            $this->execute(self::ROLLBACK, 'close the sample export snapshot');
        }

        // A consistent read does not cover MyISAM. Lock every table together.
        $locks = array_map(fn (string $table): string => $this->quotedTable($table) . ' READ', $tables);
        $this->execute('LOCK TABLES ' . implode(', ', $locks), 'lock legacy tables for a consistent export');
        try {
            return $capture($tables);
        } finally {
            $this->execute('UNLOCK TABLES', 'unlock legacy sample tables');
        }
    }

    private function startExportSnapshot(): void
    {
        // SET TRANSACTION refuses an existing caller-owned transaction before START can commit it.
        $this->execute('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'prepare an independent sample export');
        $this->execute('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY', 'open a consistent sample export snapshot');
    }

    /** @param list<string> $tables */
    private function writeFixtures(string $staging, array $tables): void
    {
        foreach ($tables as $table) {
            $name = $this->quotedTable($table);
            // Left out: gperm_id, and generated columns, which an import cannot write.
            $omitted = $table === 'group_permission' ? ['gperm_id' => true] : [];
            foreach ($this->columns($table) as $column => $field) {
                if ($field['generated']) {
                    $omitted[$column] = true;
                }
            }
            $result = $this->query("SELECT * FROM $name" . $this->scope($table), "export $table");
            $rows = [];
            try {
                while ($row = $this->db->fetchArray($result)) {
                    $rows[] = array_diff_key($row, $omitted);
                }
                if (method_exists($this->db, 'errno') && $this->db->errno()) {
                    throw new \RuntimeException("Failed while reading sample data for $table.");
                }
            } finally {
                $this->db->freeRecordSet($result);
            }
            $yaml = Yaml::dump($rows);
            if (!is_string($yaml) || strlen($yaml) > 2097152 || file_put_contents("$staging/$table.yml", $yaml) !== strlen($yaml)) {
                throw new \RuntimeException("Unable to write an importable fixture for $table. Nothing was exported.");
            }
        }
    }

    private function quotedTable(string $table): string
    {
        return '`' . str_replace('`', '``', $this->db->prefix($table)) . '`';
    }

    /**
     * The table's storage engine, upper case; null when the account can read it from neither
     * information_schema.TABLES nor SHOW TABLE STATUS.
     */
    private function storageEngine(string $table, bool $forReplacement = false): ?string
    {
        // Hold a metadata lock for the duration of the transaction.
        $sql = 'SELECT * FROM ' . $this->quotedTable($table) . ' LIMIT 0' . ($forReplacement ? ' FOR UPDATE' : '');
        $columns = $this->query($sql, "open $table");
        $this->db->freeRecordSet($columns);
        $name = $this->db->quote($this->db->prefix($table));
        $sources = [
            "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = $name",
            "SHOW TABLE STATUS WHERE Name = $name",
        ];
        foreach ($sources as $sql) {
            $row = $this->firstRow($sql) ?: [];
            $engine = $row['ENGINE'] ?? $row['Engine'] ?? null;
            if (is_string($engine) && $engine !== '') {
                return strtoupper($engine);
            }
        }
        return null;
    }

    /**
     * The first row of a metadata query: [] when it returns none, false when it fails (for
     * instance for want of a privilege).
     *
     * @return array<string, mixed>|false
     */
    private function firstRow(string $sql): array|false
    {
        try {
            $result = $this->db->query($sql);
        } catch (\Throwable) {
            return false;
        }
        if ($result === false) {
            return false;
        }
        try {
            $row = $this->db->fetchArray($result);
            return is_array($row) ? $row : [];
        } finally {
            $this->db->freeRecordSet($result);
        }
    }

    private function scope(string $table): string
    {
        return $table === 'group_permission' ? ' WHERE gperm_modid = ' . $this->moduleId : '';
    }

    /**
     * A table name a manifest may list: an identifier other than group_permission, and not one such
     * as '42', which would become an integer key of the replacement plan.
     *
     * @phpstan-assert-if-true string $table
     */
    private static function moduleTable(mixed $table): bool
    {
        return is_string($table) && self::identifier($table) && is_string(array_key_first([$table => true]))
            && strtolower($table) !== 'group_permission';
    }

    private static function identifier(string $name): bool
    {
        return preg_match('/^[A-Za-z0-9_]{1,64}$/D', $name) === 1;
    }

    private function query(string $sql, string $operation): mixed
    {
        try {
            $result = $this->db->query($sql);
        } catch (\Throwable $error) {
            throw new \RuntimeException("Unable to $operation.", 0, $error);
        }
        if ($result === false) {
            throw new \RuntimeException("Unable to $operation.");
        }
        return $result;
    }

    private function execute(string $sql, string $operation): void
    {
        if (!$this->db->exec($sql)) {
            throw new \RuntimeException("Unable to $operation.");
        }
    }
}
