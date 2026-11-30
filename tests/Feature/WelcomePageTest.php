<?php

use App\Models\User;

test('guests see the landing page with the props it needs', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->where('auth.user', null)
            ->where('canRegister', true)
            ->where('demoAllergens', ['Crustacés', 'Lait', 'Céleri']));
});

test('a logged-in user still sees the landing page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Welcome')
            ->where('auth.user.id', $user->id));
});

test('the page knows when registration is disabled', function () {
    config(['fortify.features' => []]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canRegister', false));
});
