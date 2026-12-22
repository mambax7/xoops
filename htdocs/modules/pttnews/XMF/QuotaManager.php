<?php declare(strict_types=1);

namespace Xmf\Ptt;

/**
 * Simple quota manager based on total characters per provider per day.
 * Backed indirectly by CostLedger; here we keep a minimal stub.
 */
final class QuotaManager
{
    public function __construct(private int $dailyCharCap)
    {
    }

    public function allow(string $provider, int $chars): bool
    {
        return ($this->todayUsed($provider) + $chars) <= $this->dailyCharCap;
    }

    public function consume(string $provider, int $chars): void
    {
        // In a full implementation, record into CostLedger and/or a counter table.
        // Stub no-op here; CostLedger will still record usage.
    }

    private function todayUsed(string $provider): int
    {
        // Minimal stub; real implementation would query CostLedger by date.
        return 0;
    }
}
