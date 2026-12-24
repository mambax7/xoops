<?php

declare(strict_types=1);

/**
 * XOOPS Support Snapshot
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

namespace Xoops\Diagnostics\Probe;

/** Own connection for the CLI, where the XOOPS database layer is not loaded. */
final class MysqliDatabaseProbe implements DatabaseProbe
{
    public function __construct(private readonly \mysqli $connection, private readonly string $prefix)
    {
    }

    /** @param string $charset XOOPS_DB_CHARSET; the XOOPS database layer sets it the same way */
    public static function connect(string $host, string $user, string $password, string $name, string $prefix, string $charset = ''): ?self
    {
        if (!class_exists(\mysqli::class)) {
            return null;
        }
        $port   = null;
        $socket = null;
        if (str_contains($host, ':')) {
            [$host, $extra] = explode(':', $host, 2);
            if (ctype_digit($extra)) {
                $port = (int) $extra;
            } else {
                $socket = $extra;
            }
        }
        try {
            mysqli_report(MYSQLI_REPORT_OFF);
            $connection = @new \mysqli($host, $user, $password, $name, $port, $socket);
            if ($connection->connect_errno !== 0) {
                return null;
            }

            // Without it the server's default applies and module versions, site names
            // and other texts could arrive in another encoding than the site stores them in.
            if ($charset !== '' && !$connection->set_charset($charset)) {
                return null;
            }

            return new self($connection, $prefix);
        } catch (\Throwable) {
            return null;
        }
    }

    public function scalar(string $sql): ?string
    {
        $rows = $this->rows($sql);

        return $rows[0][0] ?? null;
    }

    public function rows(string $sql): ?array
    {
        try {
            $result = $this->connection->query($sql);
            if (!($result instanceof \mysqli_result)) {
                return null;
            }
            $rows = [];
            while (is_array($row = $result->fetch_row())) {
                $rows[] = array_map(static fn ($value) => $value === null ? null : (string) $value, $row);
            }
            $result->free();

            return $rows;
        } catch (\Throwable) {
            return null;
        }
    }

    public function tablePrefix(): string
    {
        return $this->prefix === '' ? '' : $this->prefix . '_';
    }
}
