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
use Illuminate\Support\Facades\Password;
use Laravel\Passkeys\Passkey;

/*
 * The legal page promises that deleting an account deletes the data attached
 * to it, and keeps the AI call log rows without a link to the person. The
 * cascades are database foreign keys, and SQLite checks them more loosely than
 * PostgreSQL: AccountDeletionPostgresTest covers the production database.
 */

const ACCOUNT_TABLES = [
    'users', 'dishes', 'recipe_items', 'dish_allergens', 'ingredients', 'weekly_menus',
    'menu_sections', 'dish_menu_section', 'passkeys', 'password_reset_tokens',
];

/**
 * A chef with one row in every table of ACCOUNT_TABLES, the recipe line being
 * linked to a price, and one AI call log.
 */
function chefWithData(): User
{
    $user = User::factory()->create();
    $ingredient = Ingredient::create([
        'user_id' => $user->id, 'name' => 'beurre', 'unit' => 'kg', 'price' => '9.50',
    ]);
    $dish = Dish::create(['user_id' => $user->id, 'name' => 'Risotto', 'recipe_text' => 'Risotto…']);
    RecipeItem::create([
        'dish_id' => $dish->id, 'ingredient_id' => $ingredient->id,
        'raw_name' => 'beurre', 'quantity' => '60', 'unit' => 'g',
    ]);
    DishAllergen::create([
        'dish_id' => $dish->id, 'allergen_code' => 'milk', 'source_ingredients' => ['beurre'],
    ]);
    $menu = WeeklyMenu::create(['user_id' => $user->id, 'name' => 'Semaine 51']);
    $section = MenuSection::create(['weekly_menu_id' => $menu->id, 'name' => 'Plats']);
    $section->dishes()->attach($dish->id);
    $user->passkeys()->create([
        'name' => 'Téléphone', 'credential_id' => 'credential-'.$user->id, 'credential' => [],
    ]);
    Password::createToken($user);
    AiCallLog::factory()->for($user)->create();

    return $user;
}

/**
 * @return array<string, int>
 */
function accountRowCounts(): array
{
    return collect(ACCOUNT_TABLES)
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
        ->all();
}

test('deleting an account removes all its data, keeps anonymous call logs and logs out', function () {
    // On SQLite this test only means something if foreign keys are enforced.
    if (DB::getDriverName() === 'sqlite') {
        expect(DB::select('PRAGMA foreign_keys')[0]->foreign_keys)->toBe(1);
    }

    $user = chefWithData();
    $log = $user->aiCallLogs()->sole();
    expect(accountRowCounts())->each->toBe(1);

    $this->actingAs($user)
        ->withSession(['pending_draft' => 'recipe'])
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('pending_draft')
        ->assertRedirect(route('home'));

    // users at 0 also proves that logging out did not save the deleted user again.
    $this->assertGuest();
    expect(accountRowCounts())->each->toBe(0);

    $log->refresh();
    expect($log->user_id)->toBeNull()
        ->and($log->cost_usd)->not->toBeNull();
});

test('deleting an account leaves the data of other users alone', function () {
    $user = chefWithData();
    $other = chefWithData();

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('home'));

    expect(accountRowCounts())->each->toBe(1)
        ->and(User::sole()->id)->toBe($other->id)
        ->and(Passkey::sole()->user_id)->toBe($other->id)
        ->and(RecipeItem::sole()->ingredient_id)->not->toBeNull()
        ->and($other->aiCallLogs()->count())->toBe(1);
});

test('a failed deletion changes nothing and keeps the user logged in', function () {
    $user = chefWithData();
    // Thrown after the dishes were deleted, so this proves the rollback too.
    User::deleting(fn () => throw new RuntimeException('SQLSTATE secret detail'));

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['account' => "La suppression du compte a échoué. Rien n'a été supprimé : réessayez plus tard."]);

    $this->assertAuthenticatedAs($user);
    expect(accountRowCounts())->each->toBe(1)
        ->and($user->aiCallLogs()->count())->toBe(1);

    $this->get(route('profile.edit'))->assertOk();
});
