<?php

use App\Models\AiCallLog;
use App\Models\User;

function adminUser(): User
{
    return User::factory()->create(['is_admin' => true]);
}

test('guests are redirected to login', function () {
    $this->get(route('admin.ai-usage'))->assertRedirect(route('login'));
});

test('a verified user who is not an admin gets a 403', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.ai-usage'))
        ->assertForbidden();
});

test('an admin sees the page with every prop, 30 days by default', function () {
    AiCallLog::factory()->create();

    $this->actingAs(adminUser())
        ->get(route('admin.ai-usage'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/AiUsage')
            ->where('period', '30d')
            ->where('auth.user.is_admin', true)
            ->hasAll(['totals', 'budget', 'by_outcome', 'by_model', 'by_feature', 'top_users'])
            ->has('daily', 30)
            ->has('recent', 1));
});

test('the period can be chosen', function (string $period) {
    $this->actingAs(adminUser())
        ->get(route('admin.ai-usage', ['period' => $period]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('period', $period));
})->with(['7d', '30d', 'all']);

test('an unknown period is rejected', function () {
    $this->actingAs(adminUser())
        ->get(route('admin.ai-usage', ['period' => '1y']))
        ->assertSessionHasErrors('period');
});

test('other users receive is_admin as false', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('auth.user.is_admin', false));
});

test('is_admin is not mass assignable', function () {
    $user = User::create([
        'name' => 'Test',
        'email' => 'test@example.test',
        'password' => 'password',
        'is_admin' => true,
    ]);

    expect($user->is_admin)->toBeFalse()
        ->and($user->refresh()->is_admin)->toBeFalse();
});
