<?php

namespace App\Services\AiUsage;

use App\Models\AiCallLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Monthly quota of analyses per user. Months are calendar months in UTC.
 *
 * AiCallOutcome::consumesQuota() decides which calls count. Simulated calls
 * (is_fake) never count.
 */
class AiQuota
{
    /**
     * Null means unlimited (admins). Otherwise the user's own limit
     * (user:set-quota) wins over the quota of the tier (D-005).
     */
    public function limitFor(User $user): ?int
    {
        if ($user->is_admin) {
            return null;
        }

        return $user->ai_quota_monthly ?? $user->tier->monthlyQuota();
    }

    public function usedBy(User $user): int
    {
        return $this->countedCalls()->whereBelongsTo($user)->count();
    }

    /**
     * usedBy() for several users in one query. Users without a call are absent.
     *
     * @param  Collection<int, User>  $users
     * @return array<int, int>
     */
    public function usedByEach(Collection $users): array
    {
        return $this->countedCalls()
            ->whereIn('user_id', $users->pluck('id'))
            ->toBase()
            ->selectRaw('user_id, count(*) as calls')
            ->groupBy('user_id')
            ->pluck('calls', 'user_id')
            ->map(fn (mixed $calls): int => (int) $calls)
            ->all();
    }

    public function exhaustedFor(User $user): bool
    {
        $limit = $this->limitFor($user);

        return $limit !== null && $this->usedBy($user) >= $limit;
    }

    /**
     * Shape sent to the analysis page. Limit and remaining are null when unlimited.
     *
     * @return array{unlimited: bool, limit: int|null, used: int, remaining: int|null, resets_at: string, resets_on: string, tier: array{value: string, label: string}}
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
            'tier' => $user->tier->toOption(),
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

    /**
     * Real calls of the current month that use quota, all users together.
     *
     * @return Builder<AiCallLog>
     */
    private function countedCalls(): Builder
    {
        return AiCallLog::query()
            ->real()
            ->consumingQuota()
            ->where('created_at', '>=', CarbonImmutable::now('UTC')->startOfMonth())
            ->where('created_at', '<', self::resetsAt());
    }
}
