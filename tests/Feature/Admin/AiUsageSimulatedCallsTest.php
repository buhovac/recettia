<?php

use App\Enums\AiCallOutcome;
use App\Enums\AiUsagePeriod;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\AiUsage\AiSpend;
use App\Services\AiUsage\AiUsageReport;

test('simulated calls are counted apart and never enter spending figures', function () {
    $user = User::factory()->create();
    AiCallLog::factory()->for($user)->create([
        'outcome' => AiCallOutcome::Success, 'cost_usd' => '0.01000000', 'tokens_in' => 100, 'tokens_out' => 50, 'duration_ms' => 1000,
    ]);
    // A cost on a simulated row must still be ignored, whatever wrote it.
    AiCallLog::factory()->for($user)->simulated()->create(['outcome' => AiCallOutcome::Success, 'cost_usd' => '9.00000000', 'duration_ms' => 1]);
    AiCallLog::factory()->for($user)->simulated()->create(['outcome' => AiCallOutcome::Timeout, 'duration_ms' => 1]);

    $report = app(AiUsageReport::class)->build(AiUsagePeriod::Month);
    $outcomes = collect($report['by_outcome'])->keyBy('outcome');

    expect($report['totals']['calls'])->toBe(1)
        ->and($report['totals']['cost_usd'])->toBe('0.01000000')
        ->and($report['totals']['avg_cost_per_success_usd'])->toBe('0.01000000')
        ->and($report['totals']['avg_duration_ms'])->toBe(1000)
        ->and($report['totals']['tokens_in'])->toBe(100)
        ->and($report['budget']['spent_usd'])->toBe('0.01000000')
        ->and($outcomes['success']['calls'])->toBe(1)
        ->and($outcomes['timeout']['calls'])->toBe(0)
        ->and($report['by_model'])->toHaveCount(1)
        ->and($report['top_users'][0]['calls'])->toBe(1)
        ->and($report['top_users'][0]['quota']['used'])->toBe(1)
        ->and(collect($report['daily'])->sum('calls'))->toBe(1)
        ->and($report['simulated'])->toBe([
            'calls' => 2,
            'by_outcome' => [
                ['outcome' => 'success', 'label' => 'Succès', 'calls' => 1],
                ['outcome' => 'timeout', 'label' => 'Délai dépassé', 'calls' => 1],
            ],
        ])
        ->and(collect($report['recent'])->where('is_fake', true))->toHaveCount(2)
        ->and(collect($report['recent'])->where('is_fake', false))->toHaveCount(1);
});

test('simulated calls never trip the budget guard nor use quota', function () {
    config(['services.openrouter.budget_usd' => 0.5, 'services.openrouter.quota_monthly' => 1]);
    $user = User::factory()->create();
    AiCallLog::factory()->for($user)->simulated()->count(3)->create(['outcome' => AiCallOutcome::Success, 'cost_usd' => '1.00000000']);

    expect(app(AiSpend::class)->spent())->toBe(0)
        ->and(app(AiSpend::class)->budgetExhausted())->toBeFalse()
        ->and(app(AiQuota::class)->usedBy($user))->toBe(0)
        ->and(app(AiQuota::class)->exhaustedFor($user))->toBeFalse();

    // Real calls still count as before.
    AiCallLog::factory()->for($user)->create(['outcome' => AiCallOutcome::Success, 'cost_usd' => '0.60000000']);

    expect(app(AiSpend::class)->budgetExhausted())->toBeTrue()
        ->and(app(AiQuota::class)->exhaustedFor($user))->toBeTrue();
});

test('the dashboard page sends the simulated count and flags simulated calls', function () {
    AiCallLog::factory()->simulated()->create();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('admin.ai-usage'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('simulated.calls', 1)
            ->where('recent.0.is_fake', true)
            ->where('totals.calls', 0));
});
