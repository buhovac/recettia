<?php

namespace App\Services\AiUsage;

use App\Models\AiCallLog;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Monthly quota of analyses per user. Months are calendar months in UTC.
 *
 * AiCallOutcome::consumesQuota() decides which calls count. Simulated calls
 * (is_fake) never count.
 */
class AiQuota
{
    /**
     * Null means unlimited (admins).
     */
    public function limitFor(User $user): ?int
    {
        if ($user->is_admin) {
            return null;
        }

        return $user->ai_quota_monthly ?? max(0, config()->integer('services.openrouter.quota_monthly'));
    }

    public function usedBy(User $user): int
    {
        return AiCallLog::query()
            ->whereBelongsTo($user)
            ->real()
            ->consumingQuota()
            ->where('created_at', '>=', CarbonImmutable::now('UTC')->startOfMonth())
            ->where('created_at', '<', self::resetsAt())
            ->count();
    }

    public function exhaustedFor(User $user): bool
    {
        $limit = $this->limitFor($user);

        return $limit !== null && $this->usedBy($user) >= $limit;
    }

    /**
     * Shape sent to the analysis page. Limit and remaining are null when unlimited.
     *
     * @return array{unlimited: bool, limit: int|null, used: int, remaining: int|null, resets_at: string, resets_on: string}
     */
    public function summaryFor(User $user): array
    {
        $limit = $this->limitFor($user);
        $used = $this->usedBy($user);

        return [
            'unlimited' => $limit === null,
            'limit' => $limit,
            'used' => $used,
            'remaining' => $limit === null ? null : max(0, $limit - $used),
            'resets_at' => self::resetsAt()->toIso8601String(),
            'resets_on' => self::resetDateLabel(),
        ];
    }

    /**
     * First day of next month, 00:00 UTC.
     */
    public static function resetsAt(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC')->startOfMonth()->addMonth();
    }

    /**
     * Reset date in French whatever the app locale, e.g. "1er décembre 2026".
     */
    public static function resetDateLabel(): string
    {
        return self::resetsAt()->settings(['locale' => 'fr'])->isoFormat('Do MMMM YYYY');
    }
}
