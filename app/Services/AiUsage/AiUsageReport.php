<?php

namespace App\Services\AiUsage;

use App\Enums\AiCallOutcome;
use App\Enums\AiUsagePeriod;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use App\Services\RecipeAnalysis\RecipeAnalyzer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aggregates ai_call_logs for the admin cost dashboard.
 *
 * Costs are summed by AiSpend and leave this class as decimal strings. Calls
 * without a reported cost add nothing to totals. Attempts blocked before the
 * call only appear by outcome and in the recent list: they would distort the rest.
 * Simulated calls (is_fake) never enter a cost, total or average: they are only
 * counted apart and flagged in the recent list.
 */
class AiUsageReport
{
    public const DELETED_USER = 'Utilisateur supprimé';

    public const MAX_DAYS = 90;

    private const TOP_USERS = 5;

    private const RECENT_CALLS = 20;

    private const ERROR_LENGTH = 120;

    public function __construct(private AiSpend $spend, private AiQuota $quota) {}

    /**
     * @return array<string, mixed>
     */
    public function build(AiUsagePeriod $period): array
    {
        $from = $period->startsAt();

        $logs = AiCallLog::query()
            ->select(['id', 'user_id', 'feature', 'model', 'tokens_in', 'tokens_out', 'cost_usd', 'duration_ms', 'outcome', 'is_fake', 'created_at'])
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->get()
            ->toBase();

        [$simulated, $logs] = $logs->partition(fn (AiCallLog $log): bool => $log->is_fake);
        $calls = $logs->reject(fn (AiCallLog $log): bool => $log->outcome->isBlocked());

        return [
            'totals' => $this->totals($calls),
            'budget' => $this->budget(),
            'daily' => $this->daily($calls, $from),
            'by_outcome' => $this->byOutcome($logs),
            'by_model' => $this->byModel($calls),
            'by_feature' => $this->byFeature($calls),
            'top_users' => $this->topUsers($calls),
            'simulated' => $this->simulated($simulated),
            'recent' => $this->recent($from),
        ];
    }

    /**
     * Simulated calls, counted apart: they cost nothing and use no quota.
     *
     * @param  Collection<int, AiCallLog>  $logs
     * @return array{calls: int, by_outcome: list<array{outcome: string, label: string, calls: int}>}
     */
    private function simulated(Collection $logs): array
    {
        $byOutcome = [];

        foreach (AiCallOutcome::cases() as $outcome) {
            $count = $logs->filter(fn (AiCallLog $log): bool => $log->outcome === $outcome)->count();

            if ($count > 0) {
                $byOutcome[] = ['outcome' => $outcome->value, 'label' => $outcome->label(), 'calls' => $count];
            }
        }

        return ['calls' => $logs->count(), 'by_outcome' => $byOutcome];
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
            'avg_cost_per_success_usd' => $this->spend->toUsd($billedSuccesses->isEmpty()
                ? 0
                : (int) round($this->spend->sum($billedSuccesses) / $billedSuccesses->count())),
            'avg_duration_ms' => (int) round((float) $logs->avg('duration_ms')),
            'tokens_in' => (int) $logs->sum('tokens_in'),
            'tokens_out' => (int) $logs->sum('tokens_out'),
        ];
    }

    /**
     * All-time spending, whatever the period: the key has no refill. A cap of
     * zero means the budget guard is disabled.
     *
     * @return array{cap_usd: string, spent_usd: string, remaining_usd: string}
     */
    private function budget(): array
    {
        $cap = $this->spend->cap();
        $spent = $this->spend->spent();

        return [
            'cap_usd' => $this->spend->toUsd($cap),
            'spent_usd' => $this->spend->toUsd($spent),
            'remaining_usd' => $this->spend->toUsd(max(0, $cap - $spent)),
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
            ->sortByDesc(fn (Collection $group): int => $this->spend->sum($group))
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
     * What one call of each function costs: the evidence behind D-005. Like the
     * other averages, calls without a reported cost are left out of the average.
     *
     * @param  Collection<int, AiCallLog>  $logs
     * @return list<array{feature: string, label: string, calls: int, cost_usd: string, avg_cost_usd: string|null}>
     */
    private function byFeature(Collection $logs): array
    {
        return array_values($logs
            ->groupBy('feature')
            ->sortByDesc(fn (Collection $group): int => $this->spend->sum($group))
            ->map(function (Collection $group, int|string $feature): array {
                $billed = $group->filter(fn (AiCallLog $log): bool => $log->cost_usd !== null);

                return [
                    'feature' => (string) $feature,
                    'label' => match ($feature) {
                        RecipeAnalyzer::FEATURE => 'Analyse de recette',
                        InvoiceAnalyzer::FEATURE => 'Lecture de facture',
                        default => (string) $feature,
                    },
                    'calls' => $group->count(),
                    'cost_usd' => $this->cost($group),
                    'avg_cost_usd' => $billed->isEmpty()
                        ? null
                        : $this->spend->toUsd((int) round($this->spend->sum($billed) / $billed->count())),
                ];
            })
            ->all());
    }

    /**
     * @param  Collection<int, AiCallLog>  $logs
     * @return list<array{name: string, email: string|null, calls: int, cost_usd: string, quota: array{used: int, limit: int|null}|null}>
     */
    private function topUsers(Collection $logs): array
    {
        // Key 0 holds the calls whose user was deleted.
        $groups = $logs
            ->groupBy(fn (AiCallLog $log): int => $log->user_id ?? 0)
            ->sortByDesc(fn (Collection $group): int => $this->spend->sum($group))
            ->take(self::TOP_USERS);

        $users = User::query()->whereKey($groups->keys()->all())->get(['id', 'name', 'email', 'is_admin', 'ai_quota_monthly', 'tier'])->keyBy('id');

        return array_values($groups
            ->map(function (Collection $group, int|string $userId) use ($users): array {
                $user = $users->get((int) $userId);

                return [
                    'name' => $user->name ?? self::DELETED_USER,
                    'email' => $user?->email,
                    'calls' => $group->count(),
                    'cost_usd' => $this->cost($group),
                    // Always the current month, whatever the period. A null limit means unlimited.
                    'quota' => $user === null ? null : [
                        'used' => $this->quota->usedBy($user),
                        'limit' => $this->quota->limitFor($user),
                    ],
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
                'is_fake' => $log->is_fake,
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
        return $this->spend->toUsd($this->spend->sum($logs));
    }
}
