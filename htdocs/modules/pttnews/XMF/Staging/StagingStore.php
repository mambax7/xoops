<?php declare(strict_types=1);

namespace Xmf\Ptt\Staging;

use XoopsDatabaseFactory;

/**
 * Persists candidate translations before they are approved and written to disk.
 */
final class StagingStore
{
    private \XoopsDatabase $db;
    private string $table;

    public function __construct()
    {
        $this->db    = XoopsDatabaseFactory::getDatabaseConnection();
        $this->table = $this->db->prefix('xmf_i18n_staging');
    }

    public function upsert(
        string $module,
        string $file,
        string $key,
        string $locale,
        string $source,
        string $candidate,
        string $status,
        ?int $actorUserId = null
    ): void {
        $now = time();
        $sql = "INSERT INTO {$this->table}
                (module,file,lang_key,locale,source_text,candidate_text,status,actor_user_id,created_at,updated_at)
                VALUES (%s,%s,%s,%s,%s,%s,%s,%d,%d,%d)
                ON DUPLICATE KEY UPDATE
                    candidate_text=VALUES(candidate_text),
                    status=VALUES(status),
                    actor_user_id=VALUES(actor_user_id),
                    updated_at=VALUES(updated_at)";

        $ok = $this->db->queryF(sprintf(
            $sql,
            $this->q($module),
            $this->q($file),
            $this->q($key),
            $this->q($locale),
            $this->q($source),
            $this->q($candidate),
            $this->q($status),
            (int)($actorUserId ?? 0),
            $now,
            $now
        ));

        if (!$ok) {
            throw new \RuntimeException('Staging upsert failed: ' . $this->db->error());
        }
    }

    /**
     * @param list<string> $statuses
     * @return array<int,array<string,mixed>>
     */
    public function fetchFor(string $module, string $locale, array $statuses): array
    {
        if (!$statuses) {
            return [];
        }

        $in = implode(',', array_map([$this, 'q'], $statuses));
        $sql = "SELECT * FROM {$this->table}
                WHERE module=%s AND locale=%s AND status IN ($in)
                ORDER BY file, lang_key";

        $res = $this->db->query(sprintf($sql, $this->q($module), $this->q($locale)));
        $rows = [];
        while ($res && ($row = $this->db->fetchArray($res))) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function mark(
        string $module,
        string $file,
        string $key,
        string $locale,
        string $status,
        int $actorUserId
    ): void {
        $sql = "UPDATE {$this->table}
                SET status=%s, actor_user_id=%d, updated_at=%d
                WHERE module=%s AND file=%s AND lang_key=%s AND locale=%s";

        $ok = $this->db->queryF(sprintf(
            $sql,
            $this->q($status),
            $actorUserId,
            time(),
            $this->q($module),
            $this->q($file),
            $this->q($key),
            $this->q($locale)
        ));

        if (!$ok) {
            throw new \RuntimeException('Staging mark failed: ' . $this->db->error());
        }
    }

    private function q(?string $s): string
    {
        return $s === null ? 'NULL' : ("'" . $this->db->escape($s) . "'");
    }
}
