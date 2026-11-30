<?php

use App\Models\User;

test('the command promotes an existing user', function () {
    $user = User::factory()->create(['email' => 'chef@example.test']);

    $this->artisan('user:make-admin', ['email' => 'chef@example.test'])
        ->expectsOutputToContain('chef@example.test is now an admin.')
        ->assertSuccessful();

    expect($user->refresh()->is_admin)->toBeTrue();
});

test('the revoke option removes the role', function () {
    $user = User::factory()->create(['email' => 'chef@example.test', 'is_admin' => true]);

    $this->artisan('user:make-admin', ['email' => 'chef@example.test', '--revoke' => true])
        ->expectsOutputToContain('chef@example.test is no longer an admin.')
        ->assertSuccessful();

    expect($user->refresh()->is_admin)->toBeFalse();
});

test('an unknown email fails with a helpful message', function () {
    $this->artisan('user:make-admin', ['email' => 'nobody@example.test'])
        ->expectsOutputToContain('No user found with the email nobody@example.test')
        ->assertFailed();
});
