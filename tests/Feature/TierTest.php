<?php

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Enums\Tier;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use App\Services\RecipeAnalysis\RecipeAnalyzer;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    config([
        'services.openrouter.budget_usd' => 0.5,
        'services.openrouter.quota_monthly' => 20,
        'services.openrouter.quota_monthly_pro' => 200,
    ]);
});

function tierCalls(User $user, int $count, string $feature = RecipeAnalyzer::FEATURE): void
{
    AiCallLog::factory()->count($count)->create([
        'user_id' => $user->id, 'feature' => $feature, 'cost_usd' => '0.00100000',
        'outcome' => AiCallOutcome::Success, 'error' => null,
    ]);
}

test('the limit is unlimited for admins, then the override, then the tier', function () {
    $quota = app(AiQuota::class);

    expect($quota->limitFor(User::factory()->create()))->toBe(20)
        ->and($quota->limitFor(User::factory()->pro()->create()))->toBe(200)
        ->and($quota->limitFor(User::factory()->pro()->create(['ai_quota_monthly' => 5])))->toBe(5)
        ->and($quota->limitFor(User::factory()->pro()->create(['ai_quota_monthly' => 0])))->toBe(0)
        ->and($quota->limitFor(User::factory()->create(['is_admin' => true, 'ai_quota_monthly' => 5])))->toBeNull();
});

test('a new user is free and cannot choose a tier', function () {
    $user = User::create([
        'name' => 'Test', 'email' => 'test@example.test', 'password' => 'password', 'tier' => 'pro',
    ]);

    expect($user->tier)->toBe(Tier::Free)
        ->and($user->refresh()->tier)->toBe(Tier::Free);

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Test', 'email' => $user->email, 'tier' => 'pro',
    ]);

    expect($user->refresh()->tier)->toBe(Tier::Free);
});

test('the migration makes existing users free', function () {
    $migration = require database_path('migrations/2026_12_27_090000_add_tier_to_users_table.php');
    $migration->down();
    DB::table('users')->insert(['name' => 'Ancien', 'email' => 'ancien@example.test', 'password' => 'x']);
    $migration->up();

    expect(User::sole()->tier)->toBe(Tier::Free);
});

test('recipes and invoices share the 20 calls of a free user, until next month', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create();
    tierCalls($user, 12);
    tierCalls($user, 7, InvoiceAnalyzer::FEATURE);
    $quota = app(AiQuota::class);

    expect($quota->usedBy($user))->toBe(19)
        ->and($quota->exhaustedFor($user))->toBeFalse();

    tierCalls($user, 1, InvoiceAnalyzer::FEATURE);

    expect($quota->exhaustedFor($user))->toBeTrue()
        ->and(app(InvoiceAnalyzer::class)->analyze('Beurre doux 250 g 2,19 €', $user)->outcome)->toBe(AiCallOutcome::QuotaExceeded);
    InvoiceExtractionAgent::assertNeverPrompted();

    $user->tier = Tier::Pro;
    expect($quota->exhaustedFor($user))->toBeFalse();

    $user->tier = Tier::Free;
    $this->travelTo('2026-12-01 00:00:00');
    expect($quota->usedBy($user))->toBe(0);
});

test('usedByEach gives the same counts as usedBy', function () {
    $users = User::factory()->count(3)->create();
    tierCalls($users[0], 2);
    tierCalls($users[1], 1);
    AiCallLog::factory()->create(['user_id' => $users[1]->id, 'outcome' => AiCallOutcome::Timeout]);
    AiCallLog::factory()->create(['user_id' => $users[1]->id, 'outcome' => AiCallOutcome::Success, 'is_fake' => true]);
    AiCallLog::factory()->create(['user_id' => $users[2]->id, 'outcome' => AiCallOutcome::Success, 'created_at' => '2026-10-31 23:59:59']);
    $quota = app(AiQuota::class);
    $each = $quota->usedByEach($users);

    expect($each)->toBe([$users[0]->id => 2, $users[1]->id => 1]);
    $users->each(fn (User $user) => expect($quota->usedBy($user))->toBe($each[$user->id] ?? 0));
});
