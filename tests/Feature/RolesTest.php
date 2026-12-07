<?php

use App\Models\User;
use App\Services\AiUsage\AiQuota;

/*
 * The app has two roles (README, "Roles"): every registered user is a
 * restaurateur, and an admin is a user with the is_admin flag. These tests
 * show what a guest, a restaurateur and an admin can open.
 */

dataset('restaurateur pages', [
    'dashboard' => 'dashboard',
    'recipe analysis' => 'recipes.analyze',
    'profile settings' => 'profile.edit',
    'appearance settings' => 'appearance.edit',
]);

test('a guest is sent to the login page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with([
    'dashboard' => 'dashboard',
    'recipe analysis' => 'recipes.analyze',
    'profile settings' => 'profile.edit',
    'appearance settings' => 'appearance.edit',
    'admin cost dashboard' => 'admin.ai-usage',
]);

test('a restaurateur opens the restaurateur pages', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk();
})->with('restaurateur pages');

test('a restaurateur cannot open the admin cost dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.ai-usage'))
        ->assertForbidden();
});

test('an admin opens the restaurateur pages too', function (string $route) {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route($route))
        ->assertOk();
})->with('restaurateur pages');

test('an admin opens the admin cost dashboard', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('admin.ai-usage'))
        ->assertOk();
});

test('a restaurateur has a monthly quota, an admin has none', function () {
    $quota = app(AiQuota::class);

    expect($quota->limitFor(User::factory()->create()))->toBeInt()
        ->and($quota->limitFor(User::factory()->create(['is_admin' => true])))->toBeNull();
});

test('a user cannot make themselves admin through a form', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('profile.update'), [
        'name' => 'Chef',
        'email' => $user->email,
        'is_admin' => true,
    ]);

    expect($user->fresh()->is_admin)->toBeFalse();
});
