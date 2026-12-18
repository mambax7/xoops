<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * RowWriterInterface implementation backed by a XOOPS database connection.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
final readonly class XoopsDbRowWriter implements RowWriterInterface
{
    public function __construct(private object $db)
    {
    }

    /**
     * @return array<string, ColumnInfo>
     */
    public function getTableColumns(string $table): array
    {
        $result = $this->query('SHOW FULL COLUMNS FROM ' . $this->quotedTable($table), "read columns for $table");
        $columns = [];
        try {
            while (\is_array($field = $this->db->fetchArray($result))) {
                /** @var array<string, mixed> $field */
                $info = ColumnInfo::fromShowColumnsRow($field);
                $columns[$info->name] = $info;
            }
            if (\method_exists($this->db, 'errno') && $this->db->errno()) {
                throw new GeneratorException("Failed while reading columns for $table.");
            }
        } finally {
            $this->db->freeRecordSet($result);
        }

        if ([] === $columns) {
            throw new GeneratorException("Table $table returned no columns.");
        }

        return $columns;
    }

    public function getStorageEngine(string $table): ?string
    {
        $name = $this->db->quote($this->db->prefix($table));
        $queries = [
            "SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = $name",
            "SHOW TABLE STATUS WHERE Name = $name",
        ];

        foreach ($queries as $sql) {
            $row = $this->firstRow($sql);
            if (!\is_array($row)) {
                continue;
            }
            $engine = $row['ENGINE'] ?? $row['Engine'] ?? null;
            if (\is_string($engine) && '' !== $engine) {
                return \strtoupper($engine);
            }
        }

        return null;
    }

    /**
     * Refuses when deleting from the table can cascade into another table (ON DELETE CASCADE,
     * SET NULL or SET DEFAULT). Reads the InnoDB catalog, which also shows child tables in
     * schemas the account cannot see but needs the global PROCESS privilege; without it, the
     * referential constraints the account can see. MySQL leaves out of those the child tables the
     * account has no privilege on, so without PROCESS a cascade from such a table, for instance in
     * another schema, is not detected.
     *
     * @return bool false when only partial or no metadata is available
     */
    public function assertNoDeleteCascade(string $table): bool
    {
        $child = $this->cascadingChildFromCatalog($table) ?? $this->cascadingChildFromConstraints($table);
        if ($child === null) {
            return false;
        }
        if ($child !== '') {
            throw new GeneratorException("Sample replacement refused: deleting from $table can change rows in "
                . $child . '. No sample rows were modified.');
        }
        return true;
    }

    /** @return null|string a child table (schema/table), '' for none, null when the catalog cannot be read */
    private function cascadingChildFromCatalog(string $table): ?string
    {
        $catalog = str_contains(strtolower($this->db->getServerVersion()), 'mariadb') ? 'INNODB_SYS_' : 'INNODB_';
        $name = $this->db->quote($this->db->prefix($table));
        // Bits 4/8/32 concern UPDATE; bit 16 is DELETE NO ACTION. Refuse any other action.
        $row = $this->firstRow("SELECT parent.NAME AS parent_name, fk.FOR_NAME AS child_name"
            . " FROM information_schema.{$catalog}TABLES parent"
            . " LEFT JOIN information_schema.{$catalog}FOREIGN fk ON BINARY fk.REF_NAME = BINARY parent.NAME"
            . " AND (fk.TYPE IS NULL OR (fk.TYPE & ~60) <> 0)"
            . " WHERE BINARY parent.NAME = BINARY CONCAT(DATABASE(), '/', $name) LIMIT 1");
        // Without PROCESS the query fails; a catalog that does not list the table answers nothing.
        if (null === $row || !isset($row['parent_name']) || !array_key_exists('child_name', $row)) {
            return null;
        }
        return (string) $row['child_name'];
    }

    /** @return null|string a visible cascading child, or null when absence cannot be verified */
    private function cascadingChildFromConstraints(string $table): ?string
    {
        $name = $this->db->quote($this->db->prefix($table));
        // Always one row (child_name NULL when no key cascades), so a missing row is a failed read,
        // not "none": core's fetchArray() gives false for both.
        $row = $this->firstRow("SELECT (SELECT CONCAT(CONSTRAINT_SCHEMA, '/', TABLE_NAME) FROM information_schema.REFERENTIAL_CONSTRAINTS"
            . " WHERE UNIQUE_CONSTRAINT_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = $name"
            . " AND DELETE_RULE NOT IN ('RESTRICT', 'NO ACTION') LIMIT 1) AS child_name");
        // An empty result here only rules out the children visible to this account.
        return isset($row['child_name']) ? (string) $row['child_name'] : null;
    }

    public function beginTransaction(): void
    {
        $this->execute('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ', 'prepare testdata transaction');
        $this->execute('START TRANSACTION', 'start testdata transaction');
    }

    public function commit(): void
    {
        $this->execute('COMMIT AND NO CHAIN NO RELEASE', 'commit testdata transaction');
    }

    public function rollBack(): bool
    {
        try {
            return (bool) $this->db->exec('ROLLBACK AND NO CHAIN NO RELEASE');
        } catch (\Throwable) {
            return false;
        }
    }

    public function clearTable(string $table): void
    {
        $this->execute('DELETE FROM ' . $this->quotedTable($table), "clear $table");
    }

    /**
     * @param array<string, mixed> $values
     */
    public function insertRow(string $table, array $values): int
    {
        if ([] === $values) {
            throw new GeneratorException("Cannot insert an empty row into $table.");
        }

        $columnsSql = \implode(', ', \array_map($this->quoteIdentifier(...), \array_keys($values)));
        $valuesSql  = \implode(', ', \array_map($this->formatValue(...), $values));
        $sql        = 'INSERT INTO ' . $this->quotedTable($table) . " ($columnsSql) VALUES ($valuesSql)";

        $this->execute($sql, "insert into $table");

        return (int) $this->db->getInsertId();
    }

    /**
     * @param list<string> $candidates
     * @return list<string>
     */
    public function availableValues(string $table, string $column, array $candidates): array
    {
        if ([] === $candidates) {
            return [];
        }
        $from = $this->quotedTable($table) . ' WHERE ' . $this->quoteIdentifier($column) . ' = ';
        $checks = [];
        foreach ($candidates as $value) {
            // Compare the real column with a literal so the database applies its collation and padding.
            $checks[] = 'EXISTS(SELECT 1 FROM ' . $from . $this->db->quote($value) . ') AS c' . \count($checks);
        }
        $row = $this->firstRow('SELECT ' . \implode(', ', $checks));
        $available = [];
        foreach ($candidates as $i => $value) {
            $taken = $row['c' . $i] ?? null;
            if (!\in_array($taken, [0, 1, '0', '1'], true)) {
                throw new GeneratorException("Cannot check existing values for $table.$column.");
            }
            if (0 === (int) $taken) {
                $available[] = $value;
            }
        }

        return $available;
    }

    private function quotedTable(string $table): string
    {
        return $this->quoteIdentifier((string) $this->db->prefix($table));
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`' . \str_replace('`', '``', $identifier) . '`';
    }

    private function formatValue(mixed $value): string
    {
        if (null === $value) {
            return 'NULL';
        }
        if (\is_bool($value)) {
            return (string) $this->db->quote((string) (int) $value);
        }
        if (\is_scalar($value)) {
            return (string) $this->db->quote((string) $value);
        }

        throw new GeneratorException('Generated row values must be scalar or null.');
    }

    /**
     * @return null|array<string, mixed>
     */
    private function firstRow(string $sql): ?array
    {
        try {
            $result = $this->db->query($sql);
        } catch (\Throwable) {
            return null;
        }
        if (false === $result) {
            return null;
        }

        try {
            $row = $this->db->fetchArray($result);
            if (!\is_array($row)) {
                return [];
            }

            /** @var array<string, mixed> $row */
            return $row;
        } finally {
            $this->db->freeRecordSet($result);
        }
    }

    private function query(string $sql, string $operation): mixed
    {
        try {
            $result = $this->db->query($sql);
        } catch (\Throwable $error) {
            throw new GeneratorException("Unable to $operation.", 0, $error);
        }
        if (false === $result) {
            throw new GeneratorException("Unable to $operation.");
        }

        return $result;
    }

    private function execute(string $sql, string $operation): void
    {
        try {
            $ok = (bool) $this->db->exec($sql);
        } catch (\Throwable $error) {
            throw new GeneratorException("Unable to $operation.", 0, $error);
        }
        if (!$ok) {
            throw new GeneratorException("Unable to $operation.");
        }
    }
}
