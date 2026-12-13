<?php

use App\Models\AiCallLog;
use App\Models\Dish;
use App\Models\DishAllergen;
use App\Models\Ingredient;
use App\Models\MenuSection;
use App\Models\RecipeItem;
use App\Models\User;
use App\Models\WeeklyMenu;
use Illuminate\Support\Facades\DB;

/*
 * The legal page promises that deleting an account deletes the data attached
 * to it, and keeps the AI call log rows without a link to the person. The
 * cascades are database foreign keys: this test only means something if
 * SQLite enforces them, which the first assertion checks.
 */

test('deleting an account removes its business data and keeps anonymous call logs', function () {
    expect(DB::select('PRAGMA foreign_keys')[0]->foreign_keys)->toBe(1);

    $user = User::factory()->create();
    $ingredient = Ingredient::create([
        'user_id' => $user->id, 'name' => 'beurre', 'unit' => 'kg', 'price' => '9.50',
    ]);
    $dish = Dish::create(['user_id' => $user->id, 'name' => 'Risotto', 'recipe_text' => 'Risotto…']);
    $item = RecipeItem::create([
        'dish_id' => $dish->id, 'ingredient_id' => $ingredient->id,
        'raw_name' => 'beurre', 'quantity' => '60', 'unit' => 'g',
    ]);
    $allergen = DishAllergen::create([
        'dish_id' => $dish->id, 'allergen_code' => 'milk', 'source_ingredients' => ['beurre'],
    ]);
    $menu = WeeklyMenu::create(['user_id' => $user->id, 'name' => 'Semaine 51']);
    $section = MenuSection::create(['weekly_menu_id' => $menu->id, 'name' => 'Plats']);
    $section->dishes()->attach($dish->id);
    $log = AiCallLog::factory()->for($user)->create();

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect(User::find($user->id))->toBeNull()
        ->and(Dish::find($dish->id))->toBeNull()
        ->and(RecipeItem::find($item->id))->toBeNull()
        ->and(DishAllergen::find($allergen->id))->toBeNull()
        ->and(Ingredient::find($ingredient->id))->toBeNull()
        ->and(WeeklyMenu::find($menu->id))->toBeNull()
        ->and(MenuSection::find($section->id))->toBeNull()
        ->and(DB::table('dish_menu_section')->count())->toBe(0);

    $log->refresh();
    expect($log->user_id)->toBeNull()
        ->and($log->cost_usd)->not->toBeNull();
});
