<?php

use App\Models\User;
use App\Services\AiUsage\AiQuota;

test('the command sets a quota, zero included', function (int $limit) {
    $user = User::factory()->create(['email' => 'chef@example.test']);

    $this->artisan('user:set-quota', ['email' => 'chef@example.test', 'limit' => (string) $limit])
        ->expectsOutputToContain("chef@example.test now has a quota of {$limit} per month.")
        ->assertSuccessful();

    expect($user->refresh()->ai_quota_monthly)->toBe($limit);
})->with([0, 25]);

test('default clears the override', function () {
    config(['services.openrouter.quota_monthly' => 7]);
    $user = User::factory()->create(['email' => 'chef@example.test', 'ai_quota_monthly' => 25]);

    $this->artisan('user:set-quota', ['email' => 'chef@example.test', 'limit' => 'default'])
        ->expectsOutputToContain('chef@example.test now has the default quota.')
        ->assertSuccessful();

    expect($user->refresh()->ai_quota_monthly)->toBeNull()
        ->and(app(AiQuota::class)->limitFor($user))->toBe(7);
});

test('an unknown email fails with a clear message', function () {
    $this->artisan('user:set-quota', ['email' => 'nobody@example.test', 'limit' => '5'])
        ->expectsOutputToContain('No user found with the email nobody@example.test')
        ->assertFailed();
});

test('an invalid limit is rejected and changes nothing', function (string $limit) {
    $user = User::factory()->create(['email' => 'chef@example.test', 'ai_quota_monthly' => 4]);

    $this->artisan('user:set-quota', ['email' => 'chef@example.test', 'limit' => $limit])
        ->expectsOutputToContain('The limit must be a whole number')
        ->assertFailed();

    expect($user->refresh()->ai_quota_monthly)->toBe(4);
})->with(['-1', '1.5', 'many', '', '2147483648']);
