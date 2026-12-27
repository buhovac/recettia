<?php

use App\Enums\Tier;
use App\Models\User;

test('the command sets the tier, both ways', function () {
    $user = User::factory()->create(['email' => 'chef@example.test']);

    foreach (['pro' => Tier::Pro, 'free' => Tier::Free] as $value => $tier) {
        $this->artisan('user:set-tier', ['email' => 'chef@example.test', 'tier' => $value])
            ->expectsOutputToContain("chef@example.test now has the {$tier->label()} tier.")
            ->assertSuccessful();

        expect($user->refresh()->tier)->toBe($tier);
    }
});

test('it warns when a custom quota still wins over the tier', function () {
    User::factory()->create(['email' => 'chef@example.test', 'ai_quota_monthly' => 5]);

    $this->artisan('user:set-tier', ['email' => 'chef@example.test', 'tier' => 'pro'])
        ->expectsOutputToContain('A custom quota of 5 per month still applies.')
        ->assertSuccessful();
});

test('an unknown email or tier fails and changes nothing', function () {
    $user = User::factory()->create(['email' => 'chef@example.test']);

    $this->artisan('user:set-tier', ['email' => 'nobody@example.test', 'tier' => 'pro'])
        ->expectsOutputToContain('No user found with the email nobody@example.test')
        ->assertFailed();
    $this->artisan('user:set-tier', ['email' => 'chef@example.test', 'tier' => 'gold'])
        ->expectsOutputToContain('The tier must be one of: free, pro.')
        ->assertFailed();

    expect($user->refresh()->tier)->toBe(Tier::Free);
});
