<?php

use App\Enums\AiCallOutcome;
use App\Enums\AiUsagePeriod;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiUsageReport;

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    config([
        'services.openrouter.budget_usd' => 0.5,
        'services.openrouter.quota_monthly' => 10,
    ]);
});

function dashboardLog(?User $user, AiCallOutcome $outcome, array $attributes = []): AiCallLog
{
    return AiCallLog::factory()->create([
        'user_id' => $user?->id,
        'outcome' => $outcome,
        'duration_ms' => $outcome->isBlocked() ? 0 : 1000,
        'cost_usd' => $outcome->isBlocked() ? '0' : '0.00100000',
        ...$attributes,
    ]);
}

test('blocked attempts appear by outcome and in recent, and nowhere else', function () {
    $user = User::factory()->create();
    dashboardLog($user, AiCallOutcome::Success);
    dashboardLog($user, AiCallOutcome::QuotaExceeded, ['model' => 'blocked-model']);
    dashboardLog(User::factory()->create(), AiCallOutcome::BudgetExhausted, ['model' => 'blocked-model']);

    $report = app(AiUsageReport::class)->build(AiUsagePeriod::Month);
    $outcomes = collect($report['by_outcome'])->keyBy('outcome');

    expect($outcomes['quota_exceeded'])->toBe(['outcome' => 'quota_exceeded', 'label' => 'Quota atteint', 'calls' => 1, 'cost_usd' => '0.00000000'])
        ->and($outcomes['budget_exhausted'])->toBe(['outcome' => 'budget_exhausted', 'label' => 'Budget épuisé', 'calls' => 1, 'cost_usd' => '0.00000000'])
        ->and(array_column($report['recent'], 'outcome_label'))->toContain('Quota atteint', 'Budget épuisé')
        ->and($report['totals']['calls'])->toBe(1)
        ->and($report['totals']['success_rate'])->toBe(1)
        ->and($report['totals']['avg_duration_ms'])->toBe(1000)
        ->and(array_sum(array_column($report['daily'], 'calls')))->toBe(1)
        ->and(array_column($report['by_model'], 'model'))->not->toContain('blocked-model')
        ->and($report['top_users'])->toHaveCount(1)
        ->and($report['top_users'][0]['calls'])->toBe(1);
});

test('blocked attempts alone still reach the page', function () {
    dashboardLog(null, AiCallOutcome::BudgetExhausted);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('admin.ai-usage'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('totals.calls', 0)
            ->where('top_users', [])
            ->has('recent', 1));
});

test('the quota column covers the current month, overrides, admins and deleted users', function () {
    $quiet = User::factory()->create(['ai_quota_monthly' => 4]);
    $admin = User::factory()->create(['is_admin' => true]);
    // No call this month for this user: last month and a failure do not count.
    dashboardLog($quiet, AiCallOutcome::Success, ['created_at' => '2026-10-31 23:59:59', 'cost_usd' => '0.03000000']);
    dashboardLog($quiet, AiCallOutcome::Timeout);
    dashboardLog($admin, AiCallOutcome::Success, ['cost_usd' => '0.02000000']);
    dashboardLog(null, AiCallOutcome::Success);

    $report = app(AiUsageReport::class)->build(AiUsagePeriod::All);

    expect(array_column($report['top_users'], 'quota'))->toBe([
        ['used' => 0, 'limit' => 4],
        ['used' => 1, 'limit' => null],
        null,
    ]);
});

test('users without any call do not break the report', function () {
    User::factory()->count(2)->create();

    expect(app(AiUsageReport::class)->build(AiUsagePeriod::Month)['top_users'])->toBe([]);
});

test('a zero cap is sent as zero, so the page can say the guard is off', function () {
    config(['services.openrouter.budget_usd' => 0.0]);

    expect(app(AiUsageReport::class)->build(AiUsagePeriod::Month)['budget']['cap_usd'])->toBe('0.00000000');
});
