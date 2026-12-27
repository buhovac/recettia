<?php

use App\Enums\AiCallOutcome;
use App\Enums\AiUsagePeriod;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiUsageReport;

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    config(['services.openrouter.budget_usd' => 0.5]);
});

function aiLog(array $attributes = []): AiCallLog
{
    return AiCallLog::factory()->create([
        'model' => 'model-a',
        'tokens_in' => 100,
        'tokens_out' => 50,
        'cost_usd' => '0.00100000',
        'duration_ms' => 1000,
        'outcome' => AiCallOutcome::Success,
        'error' => null,
        ...$attributes,
    ]);
}

function aiReport(AiUsagePeriod $period = AiUsagePeriod::Month): array
{
    return app(AiUsageReport::class)->build($period);
}

test('totals, success rate and averages', function () {
    aiLog(['cost_usd' => '0.00100000', 'duration_ms' => 1000]);
    aiLog(['cost_usd' => '0.00200000', 'duration_ms' => 2000]);
    // No reported cost: left out of the average, like SQL avg().
    aiLog(['cost_usd' => null, 'duration_ms' => 3000]);
    // Failed but billed: counts in the total, not in the average per success.
    aiLog(['cost_usd' => '0.00400000', 'duration_ms' => 6000, 'outcome' => AiCallOutcome::InvalidResponse]);

    expect(aiReport()['totals'])->toBe([
        'cost_usd' => '0.00700000',
        'calls' => 4,
        'success_rate' => 0.75,
        'avg_cost_per_success_usd' => '0.00150000',
        'avg_duration_ms' => 3000,
        'tokens_in' => 400,
        'tokens_out' => 200,
    ]);
});

test('sums keep all 8 decimals', function () {
    $user = User::factory()->create();

    foreach (range(1, 30) as $i) {
        aiLog(['user_id' => $user->id, 'cost_usd' => '0.00000001']);
    }
    aiLog(['user_id' => $user->id, 'cost_usd' => '0.10000000']);
    aiLog(['user_id' => $user->id, 'cost_usd' => '0.20000000']);

    expect(aiReport()['totals']['cost_usd'])->toBe('0.30000030');
});

test('the daily series has every day of the period, zeros included', function () {
    aiLog(['created_at' => '2026-11-30 00:00:00']);
    aiLog(['created_at' => '2026-11-28 23:59:59']);
    aiLog(['created_at' => '2026-11-28 08:00:00']);

    expect(aiReport(AiUsagePeriod::Week)['daily'])->toBe([
        ['date' => '2026-11-24', 'calls' => 0, 'cost_usd' => '0.00000000'],
        ['date' => '2026-11-25', 'calls' => 0, 'cost_usd' => '0.00000000'],
        ['date' => '2026-11-26', 'calls' => 0, 'cost_usd' => '0.00000000'],
        ['date' => '2026-11-27', 'calls' => 0, 'cost_usd' => '0.00000000'],
        ['date' => '2026-11-28', 'calls' => 2, 'cost_usd' => '0.00200000'],
        ['date' => '2026-11-29', 'calls' => 0, 'cost_usd' => '0.00000000'],
        ['date' => '2026-11-30', 'calls' => 1, 'cost_usd' => '0.00100000'],
    ]);
});

test('each period leaves out older calls', function () {
    aiLog(['created_at' => '2026-11-24 00:00:00']);
    aiLog(['created_at' => '2026-11-23 23:59:59']);
    aiLog(['created_at' => '2026-10-31 23:59:59']);

    $week = aiReport(AiUsagePeriod::Week);

    expect($week['totals']['calls'])->toBe(1)
        ->and($week['recent'])->toHaveCount(1)
        ->and(aiReport(AiUsagePeriod::Month)['totals']['calls'])->toBe(2)
        ->and(aiReport(AiUsagePeriod::All)['totals']['calls'])->toBe(3);
});

test('the all period starts at the first call', function () {
    aiLog(['created_at' => '2026-11-27 10:00:00']);

    expect(array_column(aiReport(AiUsagePeriod::All)['daily'], 'date'))
        ->toBe(['2026-11-27', '2026-11-28', '2026-11-29', '2026-11-30']);
});

test('the all period shows at most 90 days but counts every call', function () {
    aiLog(['created_at' => '2025-01-01 10:00:00']);
    aiLog();

    $report = aiReport(AiUsagePeriod::All);

    expect($report['daily'])->toHaveCount(90)
        ->and($report['daily'][89]['date'])->toBe('2026-11-30')
        ->and($report['totals']['calls'])->toBe(2);
});

test('the budget covers all calls whatever the period', function () {
    aiLog(['cost_usd' => '0.20000000', 'created_at' => '2025-01-01 10:00:00']);
    aiLog(['cost_usd' => '0.10000000']);

    expect(aiReport(AiUsagePeriod::Week)['budget'])->toBe([
        'cap_usd' => '0.50000000',
        'spent_usd' => '0.30000000',
        'remaining_usd' => '0.20000000',
    ]);
});

test('the remaining budget never goes below zero', function () {
    aiLog(['cost_usd' => '0.60000000']);

    expect(aiReport()['budget']['remaining_usd'])->toBe('0.00000000');
});

test('calls and costs are grouped by outcome', function () {
    aiLog();
    aiLog();
    aiLog(['outcome' => AiCallOutcome::Timeout, 'cost_usd' => null]);

    $rows = collect(aiReport()['by_outcome'])->keyBy('outcome');

    expect($rows)->toHaveCount(count(AiCallOutcome::cases()))
        ->and($rows['success'])->toBe(['outcome' => 'success', 'label' => 'Succès', 'calls' => 2, 'cost_usd' => '0.00200000'])
        ->and($rows['timeout'])->toBe(['outcome' => 'timeout', 'label' => 'Délai dépassé', 'calls' => 1, 'cost_usd' => '0.00000000'])
        ->and($rows['credit_exhausted']['calls'])->toBe(0);
});

test('calls, costs and tokens are grouped by model, most expensive first', function () {
    aiLog();
    aiLog(['model' => 'model-b', 'cost_usd' => '0.00500000']);
    aiLog(['model' => 'model-b', 'cost_usd' => '0.00500000']);

    expect(aiReport()['by_model'])->toBe([
        ['model' => 'model-b', 'calls' => 2, 'cost_usd' => '0.01000000', 'tokens_in' => 200, 'tokens_out' => 100],
        ['model' => 'model-a', 'calls' => 1, 'cost_usd' => '0.00100000', 'tokens_in' => 100, 'tokens_out' => 50],
    ]);
});

test('calls without a user are grouped as one deleted user', function () {
    $user = User::factory()->create(['name' => 'Alex', 'email' => 'alex@example.test']);
    aiLog(['user_id' => $user->id, 'cost_usd' => '0.00300000']);
    aiLog(['user_id' => null]);
    aiLog(['user_id' => null]);

    $report = aiReport();

    expect($report['top_users'])->toBe([
        ['name' => 'Alex', 'email' => 'alex@example.test', 'calls' => 1, 'cost_usd' => '0.00300000', 'quota' => ['used' => 1, 'limit' => config('services.openrouter.quota_monthly')]],
        ['name' => 'Utilisateur supprimé', 'email' => null, 'calls' => 2, 'cost_usd' => '0.00200000', 'quota' => null],
    ])->and($report['recent'][0]['user'])->toBe('Utilisateur supprimé');
});

test('only the 5 most expensive users are listed', function () {
    foreach (range(1, 6) as $i) {
        aiLog(['cost_usd' => "0.0{$i}000000"]);
    }

    expect(array_column(aiReport()['top_users'], 'cost_usd'))
        ->toBe(['0.06000000', '0.05000000', '0.04000000', '0.03000000', '0.02000000']);
});

test('recent lists the 20 latest calls, newest first', function () {
    $user = User::factory()->create();
    $oldest = aiLog(['user_id' => $user->id, 'created_at' => now()->subDay()]);
    foreach (range(1, 20) as $minutes) {
        aiLog(['user_id' => $user->id, 'created_at' => now()->subMinutes($minutes)]);
    }

    $recent = aiReport()['recent'];

    expect($recent)->toHaveCount(20)
        ->and($recent[0]['created_at'])->toStartWith('2026-11-30T11:59:00')
        ->and(array_column($recent, 'id'))->not->toContain($oldest->id);
});

test('long errors are cut to 120 characters and short ones are kept', function () {
    aiLog(['error' => str_repeat('é', 300), 'created_at' => now()]);
    aiLog(['error' => str_repeat('a', 120), 'created_at' => now()->subMinute()]);
    aiLog(['error' => 'Short error', 'created_at' => now()->subMinutes(2)]);

    $errors = array_column(aiReport()['recent'], 'error');

    expect(mb_strlen($errors[0]))->toBe(120)
        ->and($errors[0])->toEndWith('…')
        ->and($errors[1])->toBe(str_repeat('a', 120))
        ->and($errors[2])->toBe('Short error');
});

test('an empty table gives zeros', function (AiUsagePeriod $period, int $days) {
    $report = aiReport($period);

    expect($report['totals'])->toBe([
        'cost_usd' => '0.00000000',
        'calls' => 0,
        'success_rate' => 0.0,
        'avg_cost_per_success_usd' => '0.00000000',
        'avg_duration_ms' => 0,
        'tokens_in' => 0,
        'tokens_out' => 0,
    ])
        ->and($report['budget']['spent_usd'])->toBe('0.00000000')
        ->and($report['daily'])->toHaveCount($days)
        ->and($report['by_model'])->toBe([])
        ->and($report['top_users'])->toBe([])
        ->and($report['recent'])->toBe([]);
})->with([
    '7d' => [AiUsagePeriod::Week, 7],
    '30d' => [AiUsagePeriod::Month, 30],
    'all' => [AiUsagePeriod::All, 0],
]);

test('the breakdown by function counts real calls and averages the reported costs', function () {
    aiLog(['feature' => 'recipe_analysis', 'cost_usd' => '0.00010000']);
    aiLog(['feature' => 'recipe_analysis', 'cost_usd' => '0.00020000', 'outcome' => AiCallOutcome::InvalidResponse]);
    aiLog(['feature' => 'recipe_analysis', 'cost_usd' => null, 'outcome' => AiCallOutcome::Timeout]);
    aiLog(['feature' => 'invoice_extraction', 'cost_usd' => '0.00200000']);
    // Neither simulated calls nor blocked attempts are calls to the model.
    aiLog(['feature' => 'recipe_analysis', 'cost_usd' => '0.90000000', 'is_fake' => true]);
    aiLog(['feature' => 'invoice_extraction', 'cost_usd' => '0', 'outcome' => AiCallOutcome::QuotaExceeded]);

    $report = aiReport();

    expect($report['by_feature'])->toBe([
        ['feature' => 'invoice_extraction', 'label' => 'Lecture de facture', 'calls' => 1, 'cost_usd' => '0.00200000', 'avg_cost_usd' => '0.00200000'],
        ['feature' => 'recipe_analysis', 'label' => 'Analyse de recette', 'calls' => 3, 'cost_usd' => '0.00030000', 'avg_cost_usd' => '0.00015000'],
    ])->and($report['totals']['cost_usd'])->toBe('0.00230000')
        ->and($report['totals']['calls'])->toBe(4);
});

test('a function without any reported cost has no average', function () {
    aiLog(['cost_usd' => null, 'outcome' => AiCallOutcome::Timeout]);

    expect(aiReport()['by_feature'][0]['avg_cost_usd'])->toBeNull();
});
