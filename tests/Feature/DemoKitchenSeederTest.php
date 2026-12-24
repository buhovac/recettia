<?php

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\DishAllergen;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Models\User;
use App\Services\FoodCost\FoodCostCalculator;
use Database\Seeders\DemoKitchenSeeder;

/** The demo chef, once the seeder has run. */
function demoKitchenChef(): User
{
    return User::query()->where('email', DemoKitchenSeeder::CHEF_EMAIL)->sole();
}

/** A dish of the demo chef, by name. */
function demoKitchenDish(string $name): Dish
{
    return demoKitchenChef()->dishes()->where('name', $name)->sole();
}

/**
 * The cost of a demo dish, as the sheet computes it.
 *
 * @return array{lines: list<array<string, mixed>>, known_total: string, complete: bool, cost_per_portion: string|null, selling_price: string|null, food_cost_ratio: string|null}
 */
function demoKitchenCost(string $name): array
{
    $dish = demoKitchenDish($name)->load(['recipeItems' => fn ($query) => $query->orderBy('id'), 'recipeItems.ingredient']);

    return app(FoodCostCalculator::class)->forDish($dish)->toArray();
}

/**
 * How many rows each table holds, to compare two runs.
 *
 * @return array<string, int>
 */
function demoKitchenCounts(): array
{
    return [
        'users' => User::query()->count(),
        'ingredients' => Ingredient::query()->count(),
        'dishes' => Dish::query()->count(),
        'recipe_items' => RecipeItem::query()->count(),
        'dish_allergens' => DishAllergen::query()->count(),
    ];
}

test('the seeder creates the demo chef, a price list and four dishes', function () {
    $this->seed(DemoKitchenSeeder::class);

    $chef = demoKitchenChef();
    $dishes = $chef->dishes()->orderBy('id')->get();

    expect($chef->email_verified_at)->not->toBeNull()
        ->and($chef->ingredients()->count())->toBeGreaterThanOrEqual(10)
        ->and($dishes->mapWithKeys(fn (Dish $dish) => [$dish->name => $dish->status->value])->all())->toBe([
            'Riz au lait' => 'validated',
            'Risotto crémeux' => 'draft',
            'Salade huilée' => 'validated',
            'Crêpes' => 'draft',
        ])
        ->and($dishes->every(fn (Dish $dish) => $dish->ai_generated && $dish->recipe_text !== null))->toBeTrue()
        // BR03: only a validated dish has its allergens confirmed.
        ->and($dishes->every(fn (Dish $dish) => ($dish->status === DishStatus::Validated) === ($dish->allergens_confirmed_at !== null)))->toBeTrue();
});

test('the price list has varied units, sources and invoice details', function () {
    $this->seed(DemoKitchenSeeder::class);

    $ingredients = demoKitchenChef()->ingredients;
    $invoices = $ingredients->filter(fn (Ingredient $ingredient) => $ingredient->price_source->value === 'invoice');

    expect($ingredients->pluck('unit')->unique()->sort()->values()->all())->toBe(['cl', 'g', 'kg', 'l', 'ml', 'piece'])
        ->and($ingredients->pluck('price_source')->map->value->unique()->sort()->values()->all())->toBe(['invoice', 'manual'])
        ->and($ingredients->pluck('purchase_quantity')->unique()->count())->toBeGreaterThan(3)
        ->and($invoices)->not->toBeEmpty()
        ->and($invoices->every(fn (Ingredient $ingredient) => $ingredient->supplier !== null && $ingredient->price_observed_at !== null))->toBeTrue();
});

test('a line needs a price exactly when it is not linked to the price list', function () {
    $this->seed(DemoKitchenSeeder::class);

    $items = RecipeItem::query()->get();

    expect($items)->toHaveCount(18)
        ->and($items->every(fn (RecipeItem $item) => $item->needs_price === ($item->ingredient_id === null)))->toBeTrue()
        ->and($items->whereNull('ingredient_id')->pluck('raw_name')->sort()->values()->all())->toBe(['crème', 'grana padano']);
});

test('running the seeder again resets the demo without duplicates', function () {
    $this->seed(DemoKitchenSeeder::class);
    $counts = demoKitchenCounts();

    // The demo was used: a margin changed, a dish and an ingredient added.
    demoKitchenDish('Riz au lait')->update(['target_margin' => '10']);
    $chef = demoKitchenChef();
    $chef->dishes()->create(['name' => 'Plat ajouté', 'portions' => 2])
        ->recipeItems()->create(['raw_name' => 'poivre', 'quantity' => 1, 'unit' => 'g', 'ingredient_id' => $chef->ingredients()->first()->id]);

    $this->seed(DemoKitchenSeeder::class);
    $this->seed(DemoKitchenSeeder::class);

    expect(demoKitchenCounts())->toBe($counts)
        ->and($counts)->toBe(['users' => 1, 'ingredients' => 12, 'dishes' => 4, 'recipe_items' => 18, 'dish_allergens' => 5])
        ->and(Ingredient::query()->distinct()->count('name'))->toBe(12)
        ->and(Dish::query()->distinct()->count('name'))->toBe(4)
        ->and(demoKitchenDish('Riz au lait')->target_margin)->toBe('65.00');
});

test('the dish costs are the ones computed by hand', function () {
    $this->seed(DemoKitchenSeeder::class);

    // Riz au lait, 4 portions, margin 65 %, every line priced:
    //   rice   200 g from a 5 kg pack at 11.50 €  = 0.2 kg / 5 × 11.50 = 0.46
    //   milk   1 l from a 1 l pack at 1.20 €      = 1 / 1 × 1.20       = 1.20
    //   sugar  80 g from a 1 kg pack at 1.60 €    = 0.08 × 1.60        = 0.128
    //   butter 20 g from a 250 g pack at 2.50 €   = 20 / 250 × 2.50    = 0.20
    // Total 1.988; per portion 1.988 / 4 = 0.497; selling price 0.497 / (1 - 0.65) = 1.42; ratio 0.497 / 1.42 = 0.35.
    $riceMilk = demoKitchenCost('Riz au lait');

    expect($riceMilk)->toMatchArray([
        'known_total' => '1.99',
        'complete' => true,
        'cost_per_portion' => '0.50',
        'selling_price' => '1.42',
        'food_cost_ratio' => '0.3500',
    ])
        ->and(array_column($riceMilk['lines'], 'status'))->toBe(['priced', 'priced', 'priced', 'priced'])
        ->and(array_column($riceMilk['lines'], 'cost'))->toBe(['0.46', '1.20', '0.13', '0.20']);

    // Risotto crémeux, 4 portions, no margin; the cream and the grana have no price (BR07):
    //   rice   320 g = 0.32 kg / 5 × 11.50 = 0.736
    //   butter 40 g = 40 / 250 × 2.50      = 0.40
    //   salt   4 g = 0.004 kg × 2.50       = 0.01
    // Known total 1.146; per portion 1.146 / 4 = 0.2865; no selling price while the cost is incomplete (BR13).
    $risotto = demoKitchenCost('Risotto crémeux');

    expect($risotto)->toMatchArray([
        'known_total' => '1.15',
        'complete' => false,
        'cost_per_portion' => '0.29',
        'selling_price' => null,
        'food_cost_ratio' => null,
    ])
        ->and(array_column($risotto['lines'], 'status'))->toBe(['priced', 'priced', 'missing_price', 'missing_price', 'priced'])
        ->and(array_column($risotto['lines'], 'cost'))->toBe(['0.74', '0.40', null, null, '0.01']);

    // Salade huilée, 2 portions, margin 70 %; the oil is in grams, its price per litre (BR07):
    //   lettuce 1 piece with 20 % waste = 1 / 0.8 = 1.25 pieces × 1.20 = 1.50
    //   lemon   2 cl = 20 ml from a 1000 ml pack at 4.50 € = 0.02 × 4.50 = 0.09
    //   salt    3 g = 0.003 kg × 2.50 = 0.0075
    // Known total 1.5975 (the oil is not counted); per portion 1.5975 / 2 = 0.79875; no selling price.
    $salad = demoKitchenCost('Salade huilée');

    expect($salad)->toMatchArray([
        'known_total' => '1.60',
        'complete' => false,
        'cost_per_portion' => '0.80',
        'selling_price' => null,
        'food_cost_ratio' => null,
    ])
        ->and(array_column($salad['lines'], 'status'))->toBe(['priced', 'priced', 'unit_mismatch', 'priced'])
        ->and(array_column($salad['lines'], 'cost'))->toBe(['1.50', '0.09', null, '0.01'])
        ->and($salad['lines'][0]['gross_quantity'])->toBe('1.250');

    // Crêpes, 6 portions, margin 70 %, every line priced:
    //   flour  250 g = 0.25 kg / 10 × 8.90         = 0.2225
    //   eggs   4 pieces from a pack of 30 at 7.50 € = 4 / 30 × 7.50 = 1.00
    //   milk   50 cl = 0.5 l × 1.20                 = 0.60
    //   butter 50 g = 50 / 250 × 2.50               = 0.50
    //   sugar  30 g = 0.03 kg × 1.60                = 0.048
    // Total 2.3705; per portion 2.3705 / 6 = 0.39508; the margin is set and the cost complete,
    // so a price is advised: 0.39508 / (1 - 0.70) = 1.31694; ratio 0.30.
    $crepes = demoKitchenCost('Crêpes');

    expect($crepes)->toMatchArray([
        'known_total' => '2.37',
        'complete' => true,
        'cost_per_portion' => '0.40',
        'selling_price' => '1.32',
        'food_cost_ratio' => '0.3000',
    ])
        ->and(array_column($crepes['lines'], 'status'))->toBe(['priced', 'priced', 'priced', 'priced', 'priced'])
        ->and(array_column($crepes['lines'], 'cost'))->toBe(['0.22', '1.00', '0.60', '0.50', '0.05']);
});

test('the allergens of the demo dishes are the ones of their lines', function () {
    $this->seed(DemoKitchenSeeder::class);

    $codes = fn (string $name): array => demoKitchenDish($name)->allergens()->orderBy('id')->pluck('allergen_code')->all();

    expect($codes('Riz au lait'))->toBe(['milk'])
        ->and($codes('Risotto crémeux'))->toBe(['milk'])
        ->and($codes('Salade huilée'))->toBe([])
        ->and($codes('Crêpes'))->toBe(['gluten', 'milk', 'eggs'])
        ->and(demoKitchenDish('Crêpes')->allergens()->where('allergen_code', 'milk')->sole()->source_ingredients)->toBe(['lait', 'beurre']);
});

test('the reset keeps the data of another chef and the menus of the demo chef', function () {
    $other = User::factory()->create();
    $otherIngredient = $other->ingredients()->create(['name' => 'Riz rond', 'unit' => 'kg', 'purchase_quantity' => 1, 'price' => 3]);
    $otherDish = $other->dishes()->create(['name' => 'Riz au lait', 'portions' => 4]);
    $otherDish->recipeItems()->create(['raw_name' => 'riz', 'quantity' => 200, 'unit' => 'g', 'ingredient_id' => $otherIngredient->id]);
    $otherDish->allergens()->create(['allergen_code' => 'milk', 'source_ingredients' => ['lait']]);

    $this->seed(DemoKitchenSeeder::class);
    $menu = demoKitchenChef()->weeklyMenus()->create(['name' => 'Menu de la semaine']);
    $this->seed(DemoKitchenSeeder::class);

    expect($other->ingredients()->sole()->is($otherIngredient))->toBeTrue()
        ->and($other->dishes()->sole()->is($otherDish))->toBeTrue()
        ->and($otherDish->recipeItems()->sole()->ingredient_id)->toBe($otherIngredient->id)
        ->and($otherDish->allergens()->count())->toBe(1)
        ->and(demoKitchenChef()->weeklyMenus()->sole()->is($menu))->toBeTrue()
        ->and(User::query()->count())->toBe(2);
});

test('the seeder refuses to run in production', function () {
    $this->app->detectEnvironment(fn () => 'production');

    expect(fn () => app(DemoKitchenSeeder::class)->run())
        ->toThrow(RuntimeException::class, 'must never run in production');

    expect(demoKitchenCounts())->toBe(['users' => 0, 'ingredients' => 0, 'dishes' => 0, 'recipe_items' => 0, 'dish_allergens' => 0]);
});

test('the sheet of each demo dish opens for the demo chef and not for another chef', function () {
    $this->seed(DemoKitchenSeeder::class);
    $chef = demoKitchenChef();
    $stranger = User::factory()->create();

    foreach ($chef->dishes as $dish) {
        $this->actingAs($chef)->get(route('recipes.show', $dish))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('recipes/Show')->where('dish.name', $dish->name));

        $this->actingAs($stranger)->get(route('recipes.show', $dish))->assertForbidden();
    }
});
