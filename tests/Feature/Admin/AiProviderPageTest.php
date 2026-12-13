<?php

use App\Enums\AiProviderMode;
use App\Enums\FakeAiScenario;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\AiProvider\AiProviderSettings;
use Illuminate\Support\Facades\Log;

function freshSettings(): AiProviderSettings
{
    // The service reads the table once per request: start from a clean instance.
    app()->forgetInstance(AiProviderSettings::class);

    return app(AiProviderSettings::class);
}

test('guests are redirected to login', function () {
    $this->get(route('admin.ai-provider'))->assertRedirect(route('login'));
    $this->put(route('admin.ai-provider.update'), ['mode' => 'fake', 'scenario' => 'timeout'])
        ->assertRedirect(route('login'));
});

test('a user who is not an admin gets a 403 and changes nothing', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('admin.ai-provider'))->assertForbidden();
    $this->actingAs($user)
        ->put(route('admin.ai-provider.update'), ['mode' => 'fake', 'scenario' => 'timeout'])
        ->assertForbidden();

    expect(AppSetting::count())->toBe(0)
        ->and(freshSettings()->isFake())->toBeFalse();
});

test('an admin sees the current setting, real by default', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('admin.ai-provider'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/AiProvider')
            ->where('mode', 'real')
            ->where('scenario', 'success')
            ->where('stored', false)
            ->has('modes', 2)
            ->has('scenarios', count(FakeAiScenario::cases()))
            ->where('scenarios.1.value', 'timeout')
            ->where('scenarios.1.description', FakeAiScenario::Timeout->description()));
});

test('an admin can switch to a simulated scenario and back, and each change is logged', function () {
    Log::spy();
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->put(route('admin.ai-provider.update'), ['mode' => 'fake', 'scenario' => 'rate_limited'])
        ->assertRedirect(route('admin.ai-provider'))
        ->assertSessionHasNoErrors();

    $settings = freshSettings();
    expect($settings->mode())->toBe(AiProviderMode::Fake)
        ->and($settings->activeScenario())->toBe(FakeAiScenario::RateLimited)
        ->and($settings->isStored())->toBeTrue();

    Log::shouldHaveReceived('info')->with('AI provider setting changed', [
        'admin_id' => $admin->id,
        'old' => ['mode' => 'real', 'scenario' => 'success'],
        'new' => ['mode' => 'fake', 'scenario' => 'rate_limited'],
    ])->once();

    $this->actingAs($admin)
        ->put(route('admin.ai-provider.update'), ['mode' => 'real', 'scenario' => 'rate_limited'])
        ->assertSessionHasNoErrors();

    expect(freshSettings()->activeScenario())->toBeNull();
});

test('invalid values are rejected', function (array $input, string $field) {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->from(route('admin.ai-provider'))
        ->put(route('admin.ai-provider.update'), $input)
        ->assertSessionHasErrors($field)
        ->assertRedirect(route('admin.ai-provider'));

    expect(AppSetting::count())->toBe(0);
})->with([
    'unknown mode' => [['mode' => 'openrouter', 'scenario' => 'success'], 'mode'],
    'missing mode' => [['scenario' => 'success'], 'mode'],
    'unknown scenario' => [['mode' => 'fake', 'scenario' => 'explode'], 'scenario'],
    'missing scenario' => [['mode' => 'fake'], 'scenario'],
]);

test('unknown stored values fall back to the real provider and a successful scenario', function () {
    AppSetting::create(['key' => AiProviderSettings::MODE_KEY, 'value' => 'FAKE ']);
    AppSetting::create(['key' => AiProviderSettings::SCENARIO_KEY, 'value' => 'explode']);

    $settings = freshSettings();

    expect($settings->mode())->toBe(AiProviderMode::Real)
        ->and($settings->scenario())->toBe(FakeAiScenario::Success)
        ->and($settings->activeScenario())->toBeNull();
});

test('config is only a fallback: a saved value wins', function () {
    config(['services.ai_provider.mode' => 'fake', 'services.ai_provider.fake_scenario' => 'timeout']);

    expect(freshSettings()->activeScenario())->toBe(FakeAiScenario::Timeout);

    freshSettings()->save(AiProviderMode::Real, FakeAiScenario::Timeout);

    expect(freshSettings()->activeScenario())->toBeNull();
});

test('an unknown config value means real', function (?string $value) {
    config(['services.ai_provider.mode' => $value]);

    expect(freshSettings()->isFake())->toBeFalse();
})->with(['empty' => [''], 'null' => [null], 'old example value' => ['openrouter'], 'typo' => ['fak']]);
