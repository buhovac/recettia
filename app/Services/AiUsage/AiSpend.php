<?php

namespace App\Services\AiUsage;

use App\Models\AiCallLog;
use Illuminate\Support\Collection;

/**
 * Money arithmetic for ai_call_logs, shared by the dashboard and the budget guard.
 *
 * Costs are summed in PHP as whole units of 0.00000001 USD (the scale of the
 * cost_usd column), because SQLite would sum decimals as floats.
 */
class AiSpend
{
    private const UNITS_PER_USD = 100_000_000;

    /**
     * Budget cap in units. Zero means there is no cap: the guard is disabled.
     */
    public function cap(): int
    {
        $cap = config('services.openrouter.budget_usd');

        return is_numeric($cap) ? max(0, $this->toUnits($cap)) : 0;
    }

    /**
     * All-time spending in units: the key has no refill. Calls without a reported
     * cost count as zero. Free rows, blocked attempts included, are not loaded,
     * and neither are simulated calls (is_fake), whatever their recorded cost.
     */
    public function spent(): int
    {
        return $this->sum(AiCallLog::query()->real()->select(['id', 'cost_usd'])->where('cost_usd', '>', 0)->get()->toBase());
    }

    public function budgetExhausted(): bool
    {
        $cap = $this->cap();

        return $cap > 0 && $this->spent() >= $cap;
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     */
    public function sum(Collection $logs): int
    {
        return $logs->reduce(
            fn (int $sum, AiCallLog $log): int => $sum + $this->toUnits($log->cost_usd ?? 0),
            0,
        );
    }

    public function toUsd(int $units): string
    {
        return sprintf('%d.%08d', intdiv($units, self::UNITS_PER_USD), $units % self::UNITS_PER_USD);
    }

    /**
     * A decimal(12,8) has at most 12 digits: a float holds it exactly enough for
     * round() to give the right integer, and the sum itself is integer-only.
     */
    private function toUnits(string|int|float $usd): int
    {
        return (int) round((float) $usd * self::UNITS_PER_USD);
    }
}
