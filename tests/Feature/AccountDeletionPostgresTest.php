<?php

use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * PostgreSQL checks recipe_items.ingredient_id (no delete rule) before the
 * cascade from dishes reaches the recipe lines, so deleting only the user
 * fails. SQLite accepts it: these tests run only with DB_CONNECTION=pgsql.
 */

pest()->group('postgres');

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Needs DB_CONNECTION=pgsql.');
    }

    $this->user = User::factory()->create();
    $this->ingredient = Ingredient::create([
        'user_id' => $this->user->id, 'name' => 'beurre', 'unit' => 'kg', 'price' => '9.50',
    ]);
    $dish = Dish::create(['user_id' => $this->user->id, 'name' => 'Risotto']);
    RecipeItem::create([
        'dish_id' => $dish->id, 'ingredient_id' => $this->ingredient->id,
        'raw_name' => 'beurre', 'quantity' => '60', 'unit' => 'g',
    ]);
});

test('PostgreSQL deletes an account whose recipe line is linked to a price', function () {
    $this->withoutExceptionHandling()
        ->actingAs($this->user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect(User::count())->toBe(0)
        ->and(Dish::count())->toBe(0)
        ->and(RecipeItem::count())->toBe(0)
        ->and(Ingredient::count())->toBe(0);
});

test('PostgreSQL still refuses to delete an ingredient used in a recipe (BR09)', function () {
    // The savepoint keeps the test transaction usable after the error.
    expect(fn () => DB::transaction(fn () => $this->ingredient->delete()))
        ->toThrow(QueryException::class, 'foreign key constraint');

    expect(Ingredient::count())->toBe(1);
});
