<?php

use App\Ai\Agents\RecipeAnalysisAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\AiUsage\AiSpend;

const QUOTA_RECIPE = 'Riz au beurre pour 4 personnes : 320 g de riz, 60 g de beurre.';

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    config([
        'services.openrouter.budget_usd' => 0.5,
        'services.openrouter.quota_monthly' => 3,
    ]);
});

function quotaLog(?User $user, array $attributes = []): AiCallLog
{
    return AiCallLog::factory()->create([
        'user_id' => $user?->id,
        'cost_usd' => '0.00100000',
        'outcome' => AiCallOutcome::Success,
        'error' => null,
        ...$attributes,
    ]);
}

function quotaModelAnswer(): array
{
    return [
        'schema_version' => 1,
        'dish' => ['name' => 'Riz au beurre', 'portions' => 4],
        'ingredients' => [['name' => 'riz', 'quantity' => 320, 'unit' => 'g', 'note' => null]],
        'allergens' => [],
    ];
}

function expectBlockedLog(AiCallOutcome $outcome, ?User $user): void
{
    $log = AiCallLog::query()->latest('id')->firstOrFail();

    expect($log->outcome)->toBe($outcome)
        ->and($log->user_id)->toBe($user?->id)
        ->and($log->tokens_in)->toBe(0)
        ->and($log->tokens_out)->toBe(0)
        ->and($log->cost_usd)->toBe('0.00000000')
        ->and($log->duration_ms)->toBe(0);
}

test('each outcome counts or not toward the quota', function (AiCallOutcome $outcome) {
    $user = User::factory()->create();
    quotaLog($user, ['outcome' => $outcome]);

    expect(app(AiQuota::class)->usedBy($user))->toBe($outcome->consumesQuota() ? 1 : 0);
})->with(AiCallOutcome::cases());

test('only the calls of this user in the current UTC month count', function () {
    $user = User::factory()->create();
    quotaLog($user, ['created_at' => '2026-10-31 23:59:59']);
    quotaLog($user, ['created_at' => '2026-11-01 00:00:00']);
    quotaLog(User::factory()->create());
    quotaLog(null);

    expect(app(AiQuota::class)->usedBy($user))->toBe(1);

    $this->travelTo('2026-12-01 00:00:00');

    expect(app(AiQuota::class)->usedBy($user))->toBe(0);
});

test('the reset date is the first day of next month, in French', function (string $now, string $date, string $label) {
    $this->travelTo($now);

    expect(AiQuota::resetsAt()->toIso8601String())->toBe($date)
        ->and(AiQuota::resetDateLabel())->toBe($label);
})->with([
    'end of a 31-day month' => ['2027-01-31 23:59:59', '2027-02-01T00:00:00+00:00', '1er février 2027'],
    'end of the year' => ['2026-12-31 12:00:00', '2027-01-01T00:00:00+00:00', '1er janvier 2027'],
]);

test('the limit is the default, the override, or unlimited for admins', function () {
    $quota = app(AiQuota::class);
    $user = User::factory()->create();

    expect($quota->limitFor($user))->toBe(3);

    $user->ai_quota_monthly = 0;
    expect($quota->limitFor($user))->toBe(0)
        ->and($quota->exhaustedFor($user))->toBeTrue();

    $admin = User::factory()->create(['is_admin' => true, 'ai_quota_monthly' => 0]);
    expect($quota->limitFor($admin))->toBeNull()
        ->and($quota->exhaustedFor($admin))->toBeFalse();
});

test('the quota is not mass assignable', function () {
    $user = User::create([
        'name' => 'Test',
        'email' => 'test@example.test',
        'password' => 'password',
        'ai_quota_monthly' => 1000,
    ]);

    expect($user->refresh()->ai_quota_monthly)->toBeNull();
});

test('an exhausted quota blocks the call before the model', function () {
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);
    quotaLog($user);

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => QUOTA_RECIPE])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', 'quota_exceeded')
            ->where('analysis.error', "Vous avez atteint votre quota mensuel d'analyses. Il se renouvelle le 1er décembre 2026. Votre recette est conservée.")
            ->where('analysis.recipe', null)
            ->where('quota.used', 1)
            ->where('quota.remaining', 0));

    RecipeAnalysisAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(2);
    expectBlockedLog(AiCallOutcome::QuotaExceeded, $user);
});

test('the last analysis goes through and the next one is blocked', function () {
    RecipeAnalysisAgent::fake([quotaModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);

    foreach (['success', 'quota_exceeded'] as $outcome) {
        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('recipes.analyze.store'), ['recipe_text' => QUOTA_RECIPE])
            ->assertInertia(fn ($page) => $page
                ->where('analysis.outcome', $outcome)
                ->where('quota.used', 1));
    }
});

test('the budget guard blocks everyone, admins included', function (string $spent, bool $isAdmin) {
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['is_admin' => $isAdmin]);
    // All-time spending, whoever made the call and whenever.
    quotaLog(null, ['cost_usd' => '0.10000000', 'created_at' => '2025-01-01 10:00:00']);
    quotaLog(null, ['cost_usd' => $spent]);

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => QUOTA_RECIPE])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', 'budget_exhausted')
            ->where('analysis.error', 'Le budget IA du projet est épuisé. Votre recette est conservée : réessayez plus tard.')
            ->where('quota.used', 0));

    RecipeAnalysisAgent::assertNeverPrompted();
    expectBlockedLog(AiCallOutcome::BudgetExhausted, $user);
})->with([
    'at the cap' => ['0.40000000'],
    'above the cap' => ['0.40000001'],
])->with([
    'user' => [false],
    'admin' => [true],
]);

test('the budget is checked before the quota', function () {
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 0]);
    quotaLog(null, ['cost_usd' => '0.50000000']);

    $this->actingAs($user)->post(route('recipes.analyze.store'), ['recipe_text' => QUOTA_RECIPE]);

    RecipeAnalysisAgent::assertNeverPrompted();
    expectBlockedLog(AiCallOutcome::BudgetExhausted, $user);
});

test('an admin goes past the quota while the budget lasts', function () {
    RecipeAnalysisAgent::fake([quotaModelAnswer()])->preventStrayPrompts();
    $admin = User::factory()->create(['is_admin' => true, 'ai_quota_monthly' => 0]);
    // One unit below the cap.
    quotaLog($admin, ['cost_usd' => '0.49999999']);

    $this->actingAs($admin)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => QUOTA_RECIPE])
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'success'));
});

test('a zero or missing cap disables the guard', function (mixed $cap) {
    RecipeAnalysisAgent::fake([quotaModelAnswer()])->preventStrayPrompts();
    config(['services.openrouter.budget_usd' => $cap]);
    quotaLog(null, ['cost_usd' => '9.00000000']);

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => QUOTA_RECIPE])
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'success'));

    expect(app(AiSpend::class)->cap())->toBe(0);
})->with([
    'float zero' => [0.0],
    'missing' => [null],
]);

test('calls without a reported cost count as zero in the spend', function () {
    quotaLog(null, ['cost_usd' => null]);
    quotaLog(null, ['cost_usd' => '0.00000001']);

    expect(app(AiSpend::class)->spent())->toBe(1);
});

test('env values: empty means the default and an explicit zero is kept', function (string $value, float $budget, int $quota, int $proQuota) {
    $names = ['AI_BUDGET_USD', 'AI_QUOTA_MONTHLY', 'AI_QUOTA_MONTHLY_PRO'];
    $saved = [];

    foreach ($names as $name) {
        $saved[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        $services = require config_path('services.php');
    } finally {
        foreach ($saved as $name => [$env, $server]) {
            unset($_ENV[$name], $_SERVER[$name]);

            if ($env !== null) {
                $_ENV[$name] = $env;
            }

            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
        }
    }

    expect($services['openrouter']['budget_usd'])->toBe($budget)
        ->and($services['openrouter']['quota_monthly'])->toBe($quota)
        ->and($services['openrouter']['quota_monthly_pro'])->toBe($proQuota);
})->with([
    'empty' => ['', 0.5, 20, 200],
    'zero' => ['0', 0.0, 0, 0],
    'value' => ['2', 2.0, 2, 2],
]);

test('recipe:try has no user quota but respects the budget guard', function () {
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    quotaLog(null, ['cost_usd' => '0.50000000']);

    $this->artisan('recipe:try')
        ->expectsOutputToContain('budget_exhausted')
        ->assertFailed();

    RecipeAnalysisAgent::assertNeverPrompted();
    expectBlockedLog(AiCallOutcome::BudgetExhausted, null);
});

test('the analysis page shows the remaining analyses and the reset date', function () {
    $user = User::factory()->create();
    quotaLog($user);

    $this->actingAs($user)
        ->get(route('recipes.analyze'))
        ->assertInertia(fn ($page) => $page->where('quota', [
            'unlimited' => false,
            'limit' => 3,
            'used' => 1,
            'remaining' => 2,
            'resets_at' => '2026-12-01T00:00:00+00:00',
            'resets_on' => '1er décembre 2026',
            'tier' => ['value' => 'free', 'label' => 'Free'],
        ]));
});

test('the remaining analyses never go below zero', function () {
    $user = User::factory()->create(['ai_quota_monthly' => 1]);
    quotaLog($user);
    quotaLog($user);

    expect(app(AiQuota::class)->summaryFor($user)['remaining'])->toBe(0);
});

test('the analysis page says admins are unlimited', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('recipes.analyze'))
        ->assertInertia(fn ($page) => $page
            ->where('quota.unlimited', true)
            ->where('quota.limit', null)
            ->where('quota.remaining', null));
});
