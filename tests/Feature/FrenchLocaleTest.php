<?php

use App\Models\User;

/*
 * The product is in French only (AN-004). These tests show that the server
 * answers in French: validation errors, login failures and toasts.
 */

test('the application language is French', function () {
    expect(app()->getLocale())->toBe('fr');
});

test('a failed login returns the French auth message', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'email' => 'Ces identifiants ne correspondent à aucun compte.',
    ]);
});

test('a registration validation error is in French', function () {
    $this->post(route('register.store'), [
        'name' => 'Chef Test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors([
        'email' => 'Le champ adresse e-mail est obligatoire.',
    ]);
});

test('the profile updated toast is in French', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Chef Test',
            'email' => 'chef@example.com',
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Profil mis à jour.');
});

test('the error pages are in French', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('<html lang="fr">', false)
        ->assertSee('Page introuvable');

    $this->actingAs(User::factory()->create())
        ->get(route('admin.ai-usage'))
        ->assertForbidden()
        ->assertSee("Vous n'avez pas accès à cette page.");
});
