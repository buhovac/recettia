<?php

use App\Ai\Agents\RecipeAnalysisAgent;
use App\Enums\AiCallOutcome;
use App\Enums\AiProviderMode;
use App\Enums\FakeAiScenario;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiProvider\AiProviderSettings;
use App\Services\AiUsage\AiQuota;

const FAKE_RECIPE_TEXT = 'Risotto aux crevettes pour 4 personnes : 320 g de riz arborio, 400 g de crevettes.';

beforeEach(function () {
    // Any real model call would fail the test: the fake must replace it entirely.
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    config(['services.openrouter.quota_monthly' => 5]);
});

function simulate(FakeAiScenario $scenario): void
{
    app(AiProviderSettings::class)->save(AiProviderMode::Fake, $scenario);
}

test('each simulated scenario runs the real analysis path and is logged as simulated', function (FakeAiScenario $scenario) {
    simulate($scenario);
    $user = User::factory()->create();
    $expected = $scenario->expectedOutcome();

    $this->actingAs($user)
        ->from(route('recipes.analyze'))
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('recipes/Analyze')
            ->where('aiDemoMode', true)
            ->where('analysis.outcome', $expected->value)
            ->where('analysis.error', $expected->userMessage())
            // The quota on the page is untouched: 5 of 5 left.
            ->where('quota.remaining', 5));

    RecipeAnalysisAgent::assertNeverPrompted();

    $log = AiCallLog::sole();
    expect($log->is_fake)->toBeTrue()
        ->and($log->outcome)->toBe($expected)
        ->and($log->provider)->toBe('fake')
        ->and($log->model)->toBe('fake/'.$scenario->value)
        ->and((float) $log->cost_usd)->toBe(0.0)
        ->and($log->tokens_in)->toBe(0)
        ->and($log->tokens_out)->toBe(0)
        ->and(app(AiQuota::class)->usedBy($user))->toBe(0);
})->with(FakeAiScenario::cases());

test('the error messages are the French messages of the real outcomes', function (FakeAiScenario $scenario, string $fragment) {
    simulate($scenario);

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page->where('analysis.error', fn (string $message) => str_contains($message, $fragment)));
})->with([
    'timeout' => [FakeAiScenario::Timeout, 'trop de temps'],
    'provider down' => [FakeAiScenario::ProviderDown, 'indisponible'],
    'credit exhausted' => [FakeAiScenario::CreditExhausted, 'indisponible'],
    'invalid json' => [FakeAiScenario::InvalidJson, "n'a pas pu être utilisée"],
    'no ingredients' => [FakeAiScenario::NoIngredients, 'Aucun ingrédient'],
    'rate limited' => [FakeAiScenario::RateLimited, 'trop de demandes'],
]);

test('the simulated success returns the canned analysis, marked as simulated', function () {
    simulate(FakeAiScenario::Success);

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page
            ->where('analysis.recipe.dish_name', 'Risotto aux crevettes (simulé)')
            ->has('analysis.recipe.ingredients', 5)
            ->has('analysis.recipe.allergens', 4));
});

test('the recipe text is kept by the form: the server never resets it', function () {
    simulate(FakeAiScenario::Timeout);

    // Like the real failures, the server redirects back to the same page with
    // the result only; the text stays in the browser form (preserveState).
    $this->actingAs(User::factory()->create())
        ->from(route('recipes.analyze'))
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertRedirect(route('recipes.analyze'))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('analysis.outcome', 'timeout');

    expect(file_get_contents(resource_path('js/pages/recipes/Analyze.vue')))
        ->toContain('preserveState: true')
        ->toContain('<AiDemoNotice />');
});

test('after a simulated timeout, the same user succeeds once the scenario is switched', function () {
    $user = User::factory()->create();

    simulate(FakeAiScenario::Timeout);
    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'timeout'));

    simulate(FakeAiScenario::Success);
    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', 'success')
            ->where('analysis.error', null));

    expect(AiCallLog::query()->orderBy('id')->pluck('outcome')->all())
        ->toBe([AiCallOutcome::Timeout, AiCallOutcome::Success])
        ->and(app(AiQuota::class)->usedBy($user))->toBe(0);
});

test('with default settings the real provider path is used', function () {
    RecipeAnalysisAgent::fake([[
        'schema_version' => 1,
        'dish' => ['name' => 'Omelette', 'portions' => 1],
        'ingredients' => [['name' => 'oeufs', 'quantity' => 2, 'unit' => 'piece', 'note' => null]],
        'allergens' => [['code' => 'eggs', 'source_ingredients' => ['oeufs']]],
    ]])->preventStrayPrompts();
    $user = User::factory()->create();

    expect(app(AiProviderSettings::class)->activeScenario())->toBeNull();

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => 'Omelette : 2 oeufs, une pincée de sel.'])
        ->assertInertia(fn ($page) => $page
            ->where('aiDemoMode', false)
            ->where('analysis.outcome', 'success'));

    RecipeAnalysisAgent::assertPrompted(fn () => true);
    $log = AiCallLog::sole();
    expect($log->is_fake)->toBeFalse()
        ->and($log->provider)->not->toBe('fake')
        ->and(app(AiQuota::class)->usedBy($user))->toBe(1);
});

test('a blocked attempt in simulated mode is logged as simulated', function () {
    simulate(FakeAiScenario::Success);
    $user = User::factory()->create(['ai_quota_monthly' => 0]);

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'quota_exceeded'));

    expect(AiCallLog::sole()->is_fake)->toBeTrue();
});

test('an exhausted budget does not block a simulated scenario, the quota still applies', function () {
    config(['services.openrouter.budget_usd' => 0.5]);
    AiCallLog::factory()->create(['outcome' => AiCallOutcome::Success, 'cost_usd' => '0.60000000']);
    simulate(FakeAiScenario::Success);

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'success'));

    expect(AiCallLog::query()->where('is_fake', true)->sole()->outcome)->toBe(AiCallOutcome::Success);

    // Back to the real provider, the same budget blocks the call.
    app(AiProviderSettings::class)->save(AiProviderMode::Real, FakeAiScenario::Success);

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), ['recipe_text' => FAKE_RECIPE_TEXT])
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'budget_exhausted'));
});
