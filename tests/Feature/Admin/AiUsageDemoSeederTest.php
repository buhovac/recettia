<?php

use App\Enums\AiUsagePeriod;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiUsageReport;
use Database\Seeders\AiUsageDemoSeeder;

test('the demo seeder adds one admin and calls that stay under the budget', function () {
    $this->seed(AiUsageDemoSeeder::class);

    $report = app(AiUsageReport::class)->build(AiUsagePeriod::Month);

    expect(User::query()->where('is_admin', true)->sole()->email)->toBe(AiUsageDemoSeeder::ADMIN_EMAIL)
        ->and(User::query()->count())->toBe(5)
        ->and($report['totals']['calls'])->toBe(AiUsageDemoSeeder::CALLS)
        ->and($report['top_users'])->toHaveCount(5)
        ->and((float) AiCallLog::query()->max('cost_usd'))->toBeLessThanOrEqual(0.004);
});

test('a second run adds nothing', function () {
    $this->seed(AiUsageDemoSeeder::class);
    $this->seed(AiUsageDemoSeeder::class);

    expect(AiCallLog::query()->count())->toBe(AiUsageDemoSeeder::CALLS)
        ->and(User::query()->count())->toBe(5);
});

test('the demo seeder refuses to run in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app(AiUsageDemoSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'must never run in production');

    expect(User::query()->count())->toBe(0);
});
