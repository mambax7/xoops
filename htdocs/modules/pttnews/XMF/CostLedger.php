<?php

declare(strict_types=1);

namespace Xmf\Ptt;

use XoopsDatabaseFactory;

/**
 * Records translation cost/usage for quota management and reporting.
 */
final class CostLedger
{
    private \XoopsDatabase $db;
    private string         $table;

    public function __construct()
    {
        $this->db    = XoopsDatabaseFactory::getDatabaseConnection();
        $this->table = $this->db->prefix('xmf_i18n_cost_ledger');
    }

    public function record(string $provider, string $locale, int $chars, int $costCents, ?string $jobId = null): void
    {
        $sql = "INSERT INTO {$this->table}
                (provider, locale, job_id, chars, cost_cents, created_at)
                VALUES (%s,%s,%s,%d,%d,%d)";

        $ok = $this->db->queryF(
            sprintf(
                $sql,
                $this->q($provider),
                $this->q($locale),
                $this->q($jobId),
                $chars,
                $costCents,
                time()
            )
        );

        if (!$ok) {
            throw new \RuntimeException('Failed to record translation cost: ' . $this->db->error());
        }
    }

    private function q(?string $s): string
    {
        return $s === null ? 'NULL' : ("'" . $this->db->escape($s) . "'");
    }
}
