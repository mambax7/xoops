<?php

declare(strict_types=1);

namespace Xoops\ModuleTools\Testdata;

/*
 You may not change or alter any portion of this comment or credits
 of supporting developers from this source code or any supporting source code
 which is considered copyrighted (c) material of the original comment or credit authors.
*/

/**
 * Storage abstraction used by Generator so core database writes and in-memory unit tests share
 * the exact same validation, ordering, and transaction behavior.
 *
 * @copyright 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @author    XOOPS Development Team
 */
interface RowWriterInterface
{
    /**
     * Return schema metadata keyed by column name for an unprefixed module table.
     *
     * @return array<string, ColumnInfo>
     */
    public function getTableColumns(string $table): array;

    /**
     * Return the uppercase storage engine name (e.g. 'INNODB', 'MYISAM'), or null if unreadable.
     */
    public function getStorageEngine(string $table): ?string;

    /** Throw for a cascading delete. Return false if full visibility cannot be established. */
    public function assertNoDeleteCascade(string $table): bool;

    public function beginTransaction(): void;

    public function commit(): void;

    public function rollBack(): bool;

    /**
     * Delete every existing row from an unprefixed module table.
     */
    public function clearTable(string $table): void;

    /**
     * Insert one row into an unprefixed module table and return its generated integer key.
     *
     * @param array<string, mixed> $values
     */
    public function insertRow(string $table, array $values): int;

    /**
     * Return only candidates absent under the column's own equality rules, in input order.
     *
     * @param list<string> $candidates
     * @return list<string>
     */
    public function availableValues(string $table, string $column, array $candidates): array;
}
