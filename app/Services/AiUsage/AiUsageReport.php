<?php

namespace App\Services\AiUsage;

use App\Enums\AiCallOutcome;
use App\Enums\AiUsagePeriod;
use App\Models\AiCallLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aggregates ai_call_logs for the admin cost dashboard.
 *
 * Costs are summed in PHP as whole units of 0.00000001 USD (the scale of the
 * cost_usd column), because SQLite would sum decimals as floats. They leave this
 * class as decimal strings. Calls without a reported cost add nothing to totals.
 */
class AiUsageReport
{
    public const DELETED_USER = 'Utilisateur supprimé';

    public const MAX_DAYS = 90;

    private const UNITS_PER_USD = 100_000_000;

    private const TOP_USERS = 5;

    private const RECENT_CALLS = 20;

    private const ERROR_LENGTH = 120;

    /**
     * @return array<string, mixed>
     */
    public function build(AiUsagePeriod $period): array
    {
        $from = $period->startsAt();

        $logs = AiCallLog::query()
            ->select(['id', 'user_id', 'model', 'tokens_in', 'tokens_out', 'cost_usd', 'duration_ms', 'outcome', 'created_at'])
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->get()
            ->toBase();

        return [
            'totals' => $this->totals($logs),
            'budget' => $this->budget(),
            'daily' => $this->daily($logs, $from),
            'by_outcome' => $this->byOutcome($logs),
            'by_model' => $this->byModel($logs),
            'top_users' => $this->topUsers($logs),
            'recent' => $this->recent($from),
        ];
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     * @return array<string, mixed>
     */
    private function totals(Collection $logs): array
    {
        $calls = $logs->count();
        $successes = $logs->filter(fn (AiCallLog $log): bool => $log->outcome === AiCallOutcome::Success);
        $billedSuccesses = $successes->filter(fn (AiCallLog $log): bool => $log->cost_usd !== null);

        return [
            'cost_usd' => $this->cost($logs),
            'calls' => $calls,
            'success_rate' => $calls === 0 ? 0.0 : $successes->count() / $calls,
            // Like SQL avg(): calls without a reported cost are left out.
            'avg_cost_per_success_usd' => $this->toUsd($billedSuccesses->isEmpty()
                ? 0
                : (int) round($this->units($billedSuccesses) / $billedSuccesses->count())),
            'avg_duration_ms' => (int) round((float) $logs->avg('duration_ms')),
            'tokens_in' => (int) $logs->sum('tokens_in'),
            'tokens_out' => (int) $logs->sum('tokens_out'),
        ];
    }

    /**
     * All-time spending, whatever the period: the key has no refill.
     *
     * @return array{cap_usd: string, spent_usd: string, remaining_usd: string}
     */
    private function budget(): array
    {
        $cap = (int) round(config()->float('services.openrouter.budget_usd') * self::UNITS_PER_USD);
        $spent = $this->units(AiCallLog::query()->select(['id', 'cost_usd'])->whereNotNull('cost_usd')->get()->toBase());

        return [
            'cap_usd' => $this->toUsd($cap),
            'spent_usd' => $this->toUsd($spent),
            'remaining_usd' => $this->toUsd(max(0, $cap - $spent)),
        ];
    }

    /**
     * One entry per day up to today, zeros included.
     *
     * @param  Collection<int, AiCallLog>  $logs
     * @return list<array{date: string, calls: int, cost_usd: string}>
     */
    private function daily(Collection $logs, ?CarbonImmutable $from): array
    {
        $today = CarbonImmutable::today();
        $byDay = $logs->groupBy(fn (AiCallLog $log): string => (string) $log->created_at?->toDateString());

        if ($from === null) {
            $firstDay = $byDay->keys()->filter()->min();

            if ($firstDay === null) {
                return [];
            }

            $from = CarbonImmutable::parse((string) $firstDay)->max($today->subDays(self::MAX_DAYS - 1));
        }

        $days = [];

        for ($day = $from; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $date = $day->toDateString();
            $dayLogs = $byDay->get($date) ?? collect();

            $days[] = ['date' => $date, 'calls' => $dayLogs->count(), 'cost_usd' => $this->cost($dayLogs)];
        }

        return $days;
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     * @return list<array{outcome: string, label: string, calls: int, cost_usd: string}>
     */
    private function byOutcome(Collection $logs): array
    {
        return array_map(function (AiCallOutcome $outcome) use ($logs): array {
            $group = $logs->filter(fn (AiCallLog $log): bool => $log->outcome === $outcome);

            return [
                'outcome' => $outcome->value,
                'label' => $outcome->label(),
                'calls' => $group->count(),
                'cost_usd' => $this->cost($group),
            ];
        }, AiCallOutcome::cases());
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     * @return list<array{model: string, calls: int, cost_usd: string, tokens_in: int, tokens_out: int}>
     */
    private function byModel(Collection $logs): array
    {
        return array_values($logs
            ->groupBy('model')
            ->sortByDesc(fn (Collection $group): int => $this->units($group))
            ->map(fn (Collection $group, int|string $model): array => [
                'model' => (string) $model,
                'calls' => $group->count(),
                'cost_usd' => $this->cost($group),
                'tokens_in' => (int) $group->sum('tokens_in'),
                'tokens_out' => (int) $group->sum('tokens_out'),
            ])
            ->all());
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     * @return list<array{name: string, email: string|null, calls: int, cost_usd: string}>
     */
    private function topUsers(Collection $logs): array
    {
        // Key 0 holds the calls whose user was deleted.
        $groups = $logs
            ->groupBy(fn (AiCallLog $log): int => $log->user_id ?? 0)
            ->sortByDesc(fn (Collection $group): int => $this->units($group))
            ->take(self::TOP_USERS);

        $users = User::query()->whereKey($groups->keys()->all())->get(['id', 'name', 'email'])->keyBy('id');

        return array_values($groups
            ->map(function (Collection $group, int|string $userId) use ($users): array {
                $user = $users->get((int) $userId);

                return [
                    'name' => $user->name ?? self::DELETED_USER,
                    'email' => $user?->email,
                    'calls' => $group->count(),
                    'cost_usd' => $this->cost($group),
                ];
            })
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recent(?CarbonImmutable $from): array
    {
        return array_values(AiCallLog::query()
            ->with('user:id,name')
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->latest()
            ->latest('id')
            ->limit(self::RECENT_CALLS)
            ->get()
            ->map(fn (AiCallLog $log): array => [
                'id' => $log->id,
                'created_at' => $log->created_at?->toIso8601String(),
                'user' => $log->user->name ?? self::DELETED_USER,
                'model' => $log->model,
                'outcome' => $log->outcome->value,
                'outcome_label' => $log->outcome->label(),
                'tokens_in' => $log->tokens_in,
                'tokens_out' => $log->tokens_out,
                'cost_usd' => $log->cost_usd,
                'duration_ms' => $log->duration_ms,
                'error' => $this->shorten($log->error),
            ])
            ->all());
    }

    /**
     * At most ERROR_LENGTH characters, ellipsis included.
     */
    private function shorten(?string $error): ?string
    {
        return $error !== null && Str::length($error) > self::ERROR_LENGTH
            ? Str::substr($error, 0, self::ERROR_LENGTH - 1).'…'
            : $error;
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     */
    private function cost(Collection $logs): string
    {
        return $this->toUsd($this->units($logs));
    }

    /**
     * A decimal(12,8) has at most 12 digits: a float holds it exactly enough for
     * round() to give the right integer, and the sum itself is integer-only.
     *
     * @param  Collection<int, AiCallLog>  $logs
     */
    private function units(Collection $logs): int
    {
        return $logs->reduce(
            fn (int $sum, AiCallLog $log): int => $sum + (int) round((float) $log->cost_usd * self::UNITS_PER_USD),
            0,
        );
    }

    private function toUsd(int $units): string
    {
        return sprintf('%d.%08d', intdiv($units, self::UNITS_PER_USD), $units % self::UNITS_PER_USD);
    }
}
