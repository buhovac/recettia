<?php

use App\Ai\Agents\RecipeAnalysisAgent;
use App\Enums\DishStatus;
use App\Models\AiCallLog;
use App\Models\User;
use App\Models\WeeklyMenu;

/**
 * A public menu with two sections: a soup with celery, a stew with gluten and
 * sulphites, and a draft that must never show.
 */
function publicMenu(bool $isPublic = true): WeeklyMenu
{
    $user = User::factory()->create();
    $menu = $user->weeklyMenus()->create(['name' => 'Menu de la semaine', 'is_public' => $isPublic]);
    $starters = $menu->sections()->create(['name' => 'Entrées', 'position' => 1]);
    $mains = $menu->sections()->create(['name' => 'Plats', 'position' => 2]);

    $soup = $user->dishes()->create(['name' => 'Soupe de légumes', 'status' => DishStatus::Validated, 'allergens_confirmed_at' => now()]);
    $soup->allergens()->create(['allergen_code' => 'celery', 'source_ingredients' => ['céleri']]);

    $stew = $user->dishes()->create(['name' => 'Carbonnade flamande', 'status' => DishStatus::Validated, 'allergens_confirmed_at' => now()]);
    $stew->allergens()->create(['allergen_code' => 'gluten', 'source_ingredients' => ['bière']]);
    $stew->allergens()->create(['allergen_code' => 'sulphites', 'source_ingredients' => ['bière']]);

    $draft = $user->dishes()->create(['name' => 'Plat pas encore vérifié']);

    $starters->dishes()->attach($soup->id, ['position' => 1]);
    $mains->dishes()->attach([$stew->id => ['position' => 1], $draft->id => ['position' => 2]]);

    return $menu;
}

test('a public menu shows its sections, validated dishes and allergens', function () {
    $menu = publicMenu();

    $this->get(route('menus.public', $menu->qr_token))
        ->assertOk()
        ->assertSeeInOrder(['Menu de la semaine', 'Entrées', 'Soupe de légumes', 'Céleri', 'Plats', 'Carbonnade flamande'])
        ->assertSee('Céréales contenant du gluten, Anhydride sulfureux et sulfites')
        ->assertDontSee('Plat pas encore vérifié');
});

test('the public menu sets no cookie at all', function () {
    $menu = publicMenu();

    $response = $this->get(route('menus.public', $menu->qr_token));

    $response->assertOk();
    expect($response->headers->getCookies())->toBe([])
        ->and($response->headers->has('Set-Cookie'))->toBeFalse();
});

test('the public menu never calls the AI', function () {
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    $menu = publicMenu();

    $this->get(route('menus.public', $menu->qr_token))->assertOk();
    $this->get(route('menus.public', $menu->qr_token).'?sans[]=gluten')->assertOk();

    RecipeAnalysisAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);

    $source = file_get_contents(app_path('Http/Controllers/PublicMenuController.php'));
    expect($source)->not->toContain('App\\Ai')->and($source)->not->toContain('RecipeAnalyzer');
});

test('the page has no script and loads nothing from another site', function () {
    $html = $this->get(route('menus.public', publicMenu()->qr_token))->getContent();

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('<link rel="stylesheet"')
        ->and($html)->toContain('<meta name="robots" content="noindex">');
});

test('diners can hide the dishes that contain an allergen', function () {
    $menu = publicMenu();

    $this->get(route('menus.public', $menu->qr_token).'?sans[]=gluten')
        ->assertOk()
        ->assertSee('Soupe de légumes')
        ->assertDontSee('Carbonnade flamande')
        ->assertSee('Plats sans : céréales contenant du gluten.');

    $this->get(route('menus.public', $menu->qr_token).'?sans[]=gluten&sans[]=celery')
        ->assertDontSee('Soupe de légumes')
        ->assertDontSee('Carbonnade flamande');
});

test('an unknown allergen code in the filter is ignored', function () {
    $menu = publicMenu();

    $this->get(route('menus.public', $menu->qr_token).'?sans[]=tomate&sans[][]=x')
        ->assertOk()
        ->assertSee('Carbonnade flamande');
});

test('a private or unknown menu is not found', function () {
    $this->get(route('menus.public', publicMenu(isPublic: false)->qr_token))->assertNotFound();
    $this->get(route('menus.public', 'not-a-real-token'))->assertNotFound();
});

test('dish names are escaped, never rendered as HTML', function () {
    $menu = publicMenu();
    $dish = $menu->user->dishes()->create(['name' => '<script>alert(1)</script>', 'status' => DishStatus::Validated, 'allergens_confirmed_at' => now()]);
    $menu->sections()->first()->dishes()->attach($dish->id, ['position' => 9]);

    $this->get(route('menus.public', $menu->qr_token))
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', escape: false)
        ->assertDontSee('<script>alert(1)</script>', escape: false);
});
