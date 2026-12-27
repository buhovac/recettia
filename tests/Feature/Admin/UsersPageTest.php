<?php

use App\Enums\Tier;
use App\Models\User;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config(['services.openrouter.quota_monthly' => 20, 'services.openrouter.quota_monthly_pro' => 200]);
});

test('guests are sent to the login page', function () {
    $user = User::factory()->create();

    $this->get(route('admin.users'))->assertRedirect(route('login'));
    $this->patch(route('admin.users.tier.update', $user), ['tier' => 'pro'])->assertRedirect(route('login'));

    expect($user->refresh()->tier)->toBe(Tier::Free);
});

test('a user who is not an admin gets a 403, even for their own tier', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('admin.users'))->assertForbidden();
    $this->patch(route('admin.users.tier.update', $user), ['tier' => 'pro'])->assertForbidden();

    expect($user->refresh()->tier)->toBe(Tier::Free);
});

test('an admin sees every user with role, tier, usage and limit', function () {
    $admin = User::factory()->create(['name' => 'A admin', 'is_admin' => true]);
    $free = User::factory()->create(['name' => 'B free']);
    User::factory()->pro()->create(['name' => 'C custom', 'ai_quota_monthly' => 5]);

    $this->actingAs($admin)
        ->get(route('admin.users'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/Users')
            ->has('users', 3)
            ->where('users.0.limit', null)
            ->where('users.0.is_admin', true)
            ->where('users.1', [
                'id' => $free->id, 'name' => 'B free', 'email' => $free->email, 'is_admin' => false,
                'tier' => 'free', 'used' => 0, 'limit' => 20, 'has_custom_limit' => false,
            ])
            ->where('users.2.tier', 'pro')
            ->where('users.2.limit', 5)
            ->where('users.2.has_custom_limit', true)
            ->where('pagination.total', 3)
            ->has('tiers', 2));
});

test('the list is paginated', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    User::factory()->count(50)->create();

    $this->actingAs($admin)
        ->get(route('admin.users', ['page' => 2]))
        ->assertInertia(fn ($page) => $page->has('users', 1)->where('pagination.last_page', 2));
});

test('an admin switches a tier and the user sees the new quota', function () {
    $user = User::factory()->create(['name' => 'Alex']);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->from(route('admin.users', ['page' => 2]))
        ->patch(route('admin.users.tier.update', $user), ['tier' => 'pro'])
        ->assertRedirect(route('admin.users', ['page' => 2]))
        ->assertInertiaFlash('toast.message', 'Offre Pro enregistrée pour Alex.');

    $this->actingAs($user->refresh())
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('quota.limit', 200)
            ->where('quota.tier', ['value' => 'pro', 'label' => 'Pro']));
});

test('an unknown tier is rejected', function (mixed $tier) {
    $user = User::factory()->pro()->create();

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->patch(route('admin.users.tier.update', $user), ['tier' => $tier])
        ->assertSessionHasErrors(['tier' => 'Choisissez une offre de la liste.']);

    expect($user->refresh()->tier)->toBe(Tier::Pro);
})->with(['gold', 'Pro', '', null, [['pro']]]);

test('an admin who changes their own tier stays an unlimited admin', function () {
    $admin = User::factory()->pro()->create(['is_admin' => true]);

    $this->actingAs($admin)
        ->patch(route('admin.users.tier.update', $admin), ['tier' => 'free', 'is_admin' => false])
        ->assertSessionHasNoErrors();

    expect($admin->refresh()->is_admin)->toBeTrue();
    $this->get(route('admin.users'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('users.0.limit', null));
});

test('a tier change is logged at the level production keeps, without name or email', function () {
    Log::spy();
    $admin = User::factory()->create(['is_admin' => true]);
    $user = User::factory()->create();

    $this->actingAs($admin)->patch(route('admin.users.tier.update', $user), ['tier' => 'pro']);

    Log::shouldHaveReceived('warning')->once()->with('User tier changed', [
        'admin_id' => $admin->id, 'user_id' => $user->id, 'old' => 'free', 'new' => 'pro',
    ]);
});
