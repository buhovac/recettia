<?php

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\User;
use App\Models\WeeklyMenu;

function menuDish(User $user, string $name, DishStatus $status = DishStatus::Validated): Dish
{
    return $user->dishes()->create([
        'name' => $name,
        'status' => $status,
        'allergens_confirmed_at' => $status === DishStatus::Validated ? now() : null,
    ]);
}

test('guests cannot reach the menus', function () {
    $this->get(route('menus.index'))->assertRedirect(route('login'));
    $this->post(route('menus.store'), ['name' => 'Menu'])->assertRedirect(route('login'));
});

test('a chef creates a private menu with a QR token', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('menus.store'), ['name' => 'Menu de la semaine', 'week_start' => '2026-12-14'])
        ->assertRedirect();

    $menu = WeeklyMenu::sole();
    expect($menu->user_id)->toBe($user->id)
        ->and($menu->is_public)->toBeFalse()
        ->and($menu->qr_token)->toHaveLength(32)
        ->and($menu->week_start->toDateString())->toBe('2026-12-14');
});

test('the menu name is required, with a French message', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('menus.store'), ['name' => ''])
        ->assertSessionHasErrors(['name' => 'Le champ nom est obligatoire.']);
});

test('the menu page shows sections, validated dishes and the QR code', function () {
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Menu']);
    menuDish($user, 'Soupe');
    menuDish($user, 'Brouillon', DishStatus::Draft);

    $this->actingAs($user)
        ->get(route('menus.edit', $menu))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('menus/Edit')
            ->has('validatedDishes', 1)
            ->where('validatedDishes.0.name', 'Soupe')
            ->where('publicUrl', route('menus.public', $menu->qr_token))
            ->where('qrSvg', fn (string $svg) => str_starts_with($svg, '<svg')));
});

test('a chef adds sections and validated dishes, then publishes the menu', function () {
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Menu']);
    $soup = menuDish($user, 'Soupe');
    $stew = menuDish($user, 'Carbonnade');

    $this->actingAs($user)->post(route('menus.sections.store', $menu), ['section_name' => 'Entrées']);
    $this->post(route('menus.sections.store', $menu), ['section_name' => 'Plats']);
    [$starters, $mains] = $menu->sections()->get()->all();

    $this->post(route('menus.sections.dishes.store', [$menu, $starters]), ['dish_id' => $soup->id]);
    $this->post(route('menus.sections.dishes.store', [$menu, $mains]), ['dish_id' => $stew->id]);
    $this->put(route('menus.update', $menu), ['name' => 'Menu de Noël', 'week_start' => null, 'is_public' => true]);

    $menu->refresh()->load('sections.dishes');
    expect($menu->is_public)->toBeTrue()
        ->and($menu->name)->toBe('Menu de Noël')
        ->and($menu->sections->pluck('name')->all())->toBe(['Entrées', 'Plats'])
        ->and($menu->sections->pluck('position')->all())->toBe([1, 2])
        ->and($menu->sections[0]->dishes->pluck('name')->all())->toBe(['Soupe'])
        ->and($menu->sections[1]->dishes->pluck('name')->all())->toBe(['Carbonnade']);
});

test('a draft or another chef\'s dish cannot enter a menu', function () {
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Menu']);
    $section = $menu->sections()->create(['name' => 'Plats']);
    $draft = menuDish($user, 'Brouillon', DishStatus::Draft);
    $foreign = menuDish(User::factory()->create(), 'Plat d\'un autre chef');

    $this->actingAs($user)
        ->post(route('menus.sections.dishes.store', [$menu, $section]), ['dish_id' => $draft->id])
        ->assertSessionHasErrors(['dish_id' => 'Choisissez une de vos recettes validées.']);
    $this->post(route('menus.sections.dishes.store', [$menu, $section]), ['dish_id' => $foreign->id])
        ->assertSessionHasErrors('dish_id');

    expect($section->dishes()->count())->toBe(0);
});

test('a chef cannot see or change another chef\'s menu', function () {
    $menu = User::factory()->create()->weeklyMenus()->create(['name' => 'Menu']);
    $section = $menu->sections()->create(['name' => 'Plats']);

    $this->actingAs(User::factory()->create());
    $this->get(route('menus.edit', $menu))->assertForbidden();
    $this->get(route('menus.qr-code', $menu))->assertForbidden();
    $this->put(route('menus.update', $menu), ['name' => 'Piraté', 'is_public' => true])->assertForbidden();
    $this->post(route('menus.sections.store', $menu), ['section_name' => 'X'])->assertForbidden();
    $this->delete(route('menus.sections.destroy', [$menu, $section]))->assertForbidden();
    $this->delete(route('menus.destroy', $menu))->assertForbidden();

    expect($menu->refresh()->name)->toBe('Menu')->and($menu->is_public)->toBeFalse();
});

test('a section of another menu is not found through this menu', function () {
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Mon menu']);
    $otherSection = User::factory()->create()->weeklyMenus()->create(['name' => 'Autre'])
        ->sections()->create(['name' => 'Plats']);

    $this->actingAs($user)
        ->delete(route('menus.sections.destroy', [$menu, $otherSection]))
        ->assertNotFound();

    expect($otherSection->fresh())->not->toBeNull();
});

test('removing a dish, a section or the menu keeps the dishes', function () {
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Menu']);
    $section = $menu->sections()->create(['name' => 'Plats']);
    $dish = menuDish($user, 'Soupe');
    $section->dishes()->attach($dish->id, ['position' => 1]);

    $this->actingAs($user)->delete(route('menus.sections.dishes.destroy', [$menu, $section, $dish]))->assertRedirect();
    expect($section->dishes()->count())->toBe(0);

    $this->delete(route('menus.sections.destroy', [$menu, $section]))->assertRedirect();
    $this->delete(route('menus.destroy', $menu))->assertRedirect(route('menus.index'));

    expect(WeeklyMenu::count())->toBe(0)->and($dish->fresh())->not->toBeNull();
});

test('the QR code downloads as an SVG file', function () {
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Menu']);

    $response = $this->actingAs($user)->get(route('menus.qr-code', $menu));

    $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    expect($response->headers->get('Content-Disposition'))->toContain('attachment')
        ->and($response->getContent())->toStartWith('<svg');
});
