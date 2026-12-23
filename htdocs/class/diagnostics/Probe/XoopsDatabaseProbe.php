<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

/** Reads through the connection XOOPS already holds. */
final class XoopsDatabaseProbe implements DatabaseProbe
{
    public function __construct(private readonly object $db)
    {
    }

    public function scalar(string $sql): ?string
    {
        $rows = $this->rows($sql);
        if ($rows === null || !isset($rows[0]) || !array_key_exists(0, $rows[0])) {
            return null;
        }

        return $rows[0][0];
    }

    public function rows(string $sql): ?array
    {
        try {
            $result = $this->db->query($sql);
            if (!$this->db->isResultSet($result) || !($result instanceof \mysqli_result)) {
                return null;
            }
            $rows = [];
            while (is_array($row = $this->db->fetchRow($result))) {
                $rows[] = array_map(static fn ($value) => $value === null ? null : (string) $value, array_values($row));
            }

            return $rows;
        } catch (\Throwable) {
            return null;
        }
    }

    public function tablePrefix(): string
    {
        if (!method_exists($this->db, 'prefix')) {
            return '';
        }
        // prefix('x') is "<prefix>_x" whatever prefix('') returns.
        $probe = (string) $this->db->prefix('x');

        return str_ends_with($probe, 'x') ? substr($probe, 0, -1) : '';
    }
}
