<?php

use App\Enums\DishStatus;
use App\Models\User;

test('a chef confirms the allergens of their draft and it becomes validated', function () {
    $user = User::factory()->create();
    $dish = $user->dishes()->create(['name' => 'Quiche lorraine']);

    $this->actingAs($user)
        ->post(route('recipes.validation.store', $dish))
        ->assertRedirect(route('recipes.index'));

    $dish->refresh();
    expect($dish->status)->toBe(DishStatus::Validated)
        ->and($dish->allergens_confirmed_at)->not->toBeNull();
});

test('a chef cannot validate another chef\'s dish', function () {
    $dish = User::factory()->create()->dishes()->create(['name' => 'Quiche lorraine']);

    $this->actingAs(User::factory()->create())
        ->post(route('recipes.validation.store', $dish))
        ->assertForbidden();

    expect($dish->refresh()->status)->toBe(DishStatus::Draft);
});

test('my recipes shows the allergens the chef is asked to confirm', function () {
    $user = User::factory()->create();
    $dish = $user->dishes()->create(['name' => 'Quiche lorraine']);
    $dish->allergens()->create(['allergen_code' => 'eggs', 'source_ingredients' => ['œufs']]);

    $this->actingAs($user)
        ->get(route('recipes.index'))
        ->assertInertia(fn ($page) => $page->where('dishes.0.allergens', ['Œufs']));
});
