<?php

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Models\User;

/**
 * A validated dish for 4 people, without lines.
 *
 * @param  array<string, mixed>  $attributes
 */
function sheetDish(User $user, array $attributes = []): Dish
{
    return $user->dishes()->create([
        'name' => 'Riz au lait',
        'portions' => 4,
        'status' => DishStatus::Validated,
        'allergens_confirmed_at' => now(),
        ...$attributes,
    ]);
}

/** An ingredient of the price list: `$price` euros for `$packSize` of `$unit`. */
function sheetIngredient(User $user, string $name, string $price, string $packSize, string $unit): Ingredient
{
    return $user->ingredients()->create([
        'name' => $name,
        'price' => $price,
        'purchase_quantity' => $packSize,
        'unit' => $unit,
    ]);
}

/** A recipe line, linked to an ingredient of the price list or not. */
function sheetLine(Dish $dish, string $name, string $quantity, string $unit, ?Ingredient $ingredient = null, string $wastePct = '0'): RecipeItem
{
    return $dish->recipeItems()->create([
        'raw_name' => $name,
        'quantity' => $quantity,
        'unit' => $unit,
        'waste_pct' => $wastePct,
        'ingredient_id' => $ingredient?->id,
        'needs_price' => $ingredient === null,
    ]);
}

/**
 * The props the sheet page receives.
 *
 * @return array{dish: array<string, mixed>, lines: list<array<string, mixed>>, cost: array<string, mixed>}
 */
function sheetProps(User $user, Dish $dish): array
{
    $props = [];

    test()->actingAs($user)
        ->get(route('recipes.show', $dish))
        ->assertOk()
        ->assertInertia(function ($page) use (&$props) {
            $props = $page->toArray()['props'];

            return $page->component('recipes/Show');
        });

    return $props;
}

test('guests are sent to the login page', function () {
    $dish = sheetDish(User::factory()->create());

    $this->get(route('recipes.show', $dish))->assertRedirect(route('login'));
});

test('a chef cannot open the sheet of another chef (BR01)', function () {
    $owner = User::factory()->create();
    $dish = sheetDish($owner);
    sheetLine($dish, 'riz', '320', 'g', sheetIngredient($owner, 'Riz', '2.00', '1', 'kg'));

    $this->actingAs(User::factory()->create())
        ->get(route('recipes.show', $dish))
        ->assertForbidden();
});

test('a complete dish shows the known total and the cost per portion', function () {
    $user = User::factory()->create();
    $dish = sheetDish($user);
    // 320 g net with 20 % waste = 400 g gross = 0.4 kg; at 2.00 € per kg = 0.80 €
    sheetLine($dish, 'riz', '320', 'g', sheetIngredient($user, 'Riz rond', '2.00', '1', 'kg'), '20');
    // 500 ml of milk from a 1 l pack at 1.60 € = 0.5 × 1.60 = 0.80 €
    sheetLine($dish, 'lait', '500', 'ml', sheetIngredient($user, 'Lait entier', '1.60', '1', 'l'));
    // 60 g of butter from a 250 g pack at 2.50 € = 0.24 × 2.50 = 0.60 €
    sheetLine($dish, 'beurre', '60', 'g', sheetIngredient($user, 'Beurre doux', '2.50', '250', 'g'));

    // Total 0.80 + 0.80 + 0.60 = 2.20 €; per portion 2.20 / 4 = 0.55 €.
    $props = sheetProps($user, $dish);

    expect($props['cost'])->toBe([
        'known_total' => '2.20',
        'complete' => true,
        'cost_per_portion' => '0.55',
        // No target margin yet: nothing to advise.
        'selling_price' => null,
        'food_cost_ratio' => null,
    ])
        ->and(array_column($props['lines'], 'cost'))->toBe(['0.80', '0.80', '0.60'])
        ->and(array_column($props['lines'], 'status'))->toBe(['priced', 'priced', 'priced'])
        ->and($props['lines'][0])->toMatchArray([
            'name' => 'riz',
            'quantity' => '320',
            'unit' => 'g',
            'waste_pct' => '20',
            'gross_quantity' => '400',
            'status_label' => 'Prix connu',
            'price_text' => "2,00\u{00A0}€ pour 1\u{00A0}kg",
        ])
        ->and($props['lines'][2]['price_text'])->toBe("2,50\u{00A0}€ pour 250\u{00A0}g");
});

test('a complete dish with a target margin gets a selling price and a ratio', function () {
    $user = User::factory()->create();
    $dish = sheetDish($user, ['target_margin' => '75']);
    // 320 g of rice at 2.00 € per kg = 0.64 €, for 4 portions = 0.16 € each.
    sheetLine($dish, 'riz', '320', 'g', sheetIngredient($user, 'Riz rond', '2.00', '1', 'kg'));

    // Selling price 0.16 / (1 - 0.75) = 0.64 €; ratio 0.16 / 0.64 = 0.25.
    $props = sheetProps($user, $dish);

    expect($props['dish']['target_margin'])->toBe('75')
        ->and($props['cost'])->toMatchArray([
            'known_total' => '0.64',
            'cost_per_portion' => '0.16',
            'selling_price' => '0.64',
            'food_cost_ratio' => '0.2500',
        ]);
});

test('a missing price makes the cost incomplete and no selling price is advised (BR13)', function () {
    $user = User::factory()->create();
    $dish = sheetDish($user, ['target_margin' => '75']);
    // 320 g of rice at 2.00 € per kg = 0.64 €; the pepper has no price.
    sheetLine($dish, 'riz', '320', 'g', sheetIngredient($user, 'Riz rond', '2.00', '1', 'kg'));
    sheetLine($dish, 'poivre', '2', 'g');

    $props = sheetProps($user, $dish);

    expect($props['cost'])->toMatchArray([
        'complete' => false,
        // The total only covers the known line.
        'known_total' => '0.64',
        'selling_price' => null,
        'food_cost_ratio' => null,
    ])
        ->and($props['lines'][1])->toMatchArray([
            'name' => 'poivre',
            'status' => 'missing_price',
            'status_label' => 'Prix manquant',
            'cost' => null,
            'price_text' => null,
        ]);
});

test('a recipe and a price in different kinds of unit are reported, not guessed (BR07)', function () {
    $user = User::factory()->create();
    $dish = sheetDish($user);
    // The recipe weighs the oil in grams, the price list sells it by the litre.
    sheetLine($dish, 'huile', '30', 'g', sheetIngredient($user, 'Huile d\'olive', '8.00', '1', 'l'));

    $props = sheetProps($user, $dish);

    expect($props['lines'][0])->toMatchArray([
        'status' => 'unit_mismatch',
        'status_label' => 'Unités incompatibles',
        'cost' => null,
        'price_text' => "8,00\u{00A0}€ pour 1\u{00A0}l",
    ])
        ->and($props['cost'])->toMatchArray(['complete' => false, 'known_total' => '0.00', 'selling_price' => null]);
});

test('a draft has unconfirmed allergens and a validated dish has confirmed ones', function () {
    $user = User::factory()->create();
    $draft = sheetDish($user, ['status' => DishStatus::Draft, 'allergens_confirmed_at' => null]);
    $validated = sheetDish($user);
    $validated->allergens()->create(['allergen_code' => 'milk', 'source_ingredients' => ['lait']]);
    $validated->allergens()->create(['allergen_code' => 'eggs', 'source_ingredients' => ['oeuf']]);

    $draftProps = sheetProps($user, $draft);
    $validatedProps = sheetProps($user, $validated);

    expect($draftProps['dish'])->toMatchArray(['status' => 'draft', 'status_label' => 'Brouillon', 'allergens_confirmed' => false, 'allergens' => []])
        ->and($validatedProps['dish'])->toMatchArray([
            'status' => 'validated',
            'status_label' => 'Validée',
            'allergens_confirmed' => true,
            'allergens' => [
                ['code' => 'milk', 'label' => 'Lait'],
                ['code' => 'eggs', 'label' => 'Œufs'],
            ],
        ]);
});

test('a dish without portions has no cost per portion but the page still loads', function () {
    $user = User::factory()->create();
    $dish = sheetDish($user, ['portions' => null, 'target_margin' => '75']);
    sheetLine($dish, 'riz', '320', 'g', sheetIngredient($user, 'Riz rond', '2.00', '1', 'kg'));

    $props = sheetProps($user, $dish);

    expect($props['dish']['portions'])->toBeNull()
        ->and($props['cost'])->toMatchArray([
            'known_total' => '0.64',
            'complete' => true,
            'cost_per_portion' => null,
            'selling_price' => null,
            'food_cost_ratio' => null,
        ]);
});

test('a dish without any line loads and is reported as incomplete', function () {
    $user = User::factory()->create();

    $props = sheetProps($user, sheetDish($user));

    expect($props['lines'])->toBe([])
        ->and($props['cost'])->toMatchArray(['complete' => false, 'known_total' => '0.00']);
});

test('the lines come in the order they were written', function () {
    $user = User::factory()->create();
    $dish = sheetDish($user);
    foreach (['riz', 'lait', 'sucre', 'vanille'] as $name) {
        sheetLine($dish, $name, '10', 'g');
    }

    $props = sheetProps($user, $dish);

    expect(array_column($props['lines'], 'name'))->toBe(['riz', 'lait', 'sucre', 'vanille']);
});

test('the sheet only holds the lines of its own dish and the list still works', function () {
    $user = User::factory()->create();
    $mine = sheetDish($user, ['name' => 'Riz au lait']);
    sheetLine($mine, 'riz', '320', 'g');
    $other = sheetDish($user, ['name' => 'Tarte']);
    sheetLine($other, 'farine', '250', 'g');
    $stranger = sheetDish(User::factory()->create(), ['name' => 'Soupe']);
    sheetLine($stranger, 'poireau', '400', 'g');

    $props = sheetProps($user, $mine);

    expect(array_column($props['lines'], 'name'))->toBe(['riz']);

    $this->actingAs($user)->get(route('recipes.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('recipes/Index')
            ->has('dishes', 2)
            ->where('dishes.0.lines_count', 1));
});

test('the sheet route does not take over the analysis page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('recipes.analyze'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('recipes/Analyze'));
});
