<?php declare(strict_types=1);

namespace Xmf\Ptt\History;

use XoopsDatabaseFactory;

/**
 * Appends translation revisions to xmf_i18n_history.
 */
final class HistoryWriter
{
    private \XoopsDatabase $db;
    private string $table;

    public function __construct()
    {
        $this->db    = XoopsDatabaseFactory::getDatabaseConnection();
        $this->table = $this->db->prefix('xmf_i18n_history');
    }

    public function append(
        string $module,
        string $file,
        string $key,
        string $locale,
        string $text,
        string $status,
        ?int $actorUserId,
        string $sourceHash
    ): void {
        $sql = "INSERT INTO {$this->table}
                (module,file,lang_key,locale,text,status,actor_user_id,source_hash,created_at)
                VALUES (%s,%s,%s,%s,%s,%s,%d,%s,%d)";

        $ok = $this->db->queryF(sprintf(
            $sql,
            $this->q($module),
            $this->q($file),
            $this->q($key),
            $this->q($locale),
            $this->q($text),
            $this->q($status),
            (int)($actorUserId ?? 0),
            $this->q($sourceHash),
            time()
        ));

        if (!$ok) {
            throw new \RuntimeException('History insert failed: ' . $this->db->error());
        }
    }

    private function q(?string $s): string
    {
        return $s === null ? 'NULL' : ("'" . $this->db->escape($s) . "'");
    }
}
