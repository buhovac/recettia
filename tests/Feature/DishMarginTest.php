<?php

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\RecipeItem;
use App\Models\User;
use Illuminate\Support\Carbon;

const MARGIN_ERROR = 'La marge doit être un nombre de 0 à 99,99 %, avec 2 décimales au plus.';

/**
 * A validated dish for 4 people, without lines.
 *
 * @param  array<string, mixed>  $attributes
 */
function marginDish(User $user, array $attributes = []): Dish
{
    return $user->dishes()->create([
        'name' => 'Riz au lait',
        'portions' => 4,
        'status' => DishStatus::Validated,
        'allergens_confirmed_at' => Carbon::parse('2026-12-01 10:00:00'),
        ...$attributes,
    ]);
}

/** A priced line: `$quantity` grams of rice, the price list sells 1 kg at `$price` euros. */
function marginRiceLine(User $user, Dish $dish, string $quantity = '320', string $price = '2.00'): RecipeItem
{
    $ingredient = $user->ingredients()->create([
        'name' => 'Riz rond',
        'price' => $price,
        'purchase_quantity' => '1',
        'unit' => 'kg',
    ]);

    return $dish->recipeItems()->create([
        'raw_name' => 'riz',
        'quantity' => $quantity,
        'unit' => 'g',
        'waste_pct' => '0',
        'ingredient_id' => $ingredient->id,
        'needs_price' => false,
    ]);
}

/** A line with no price in the list: the cost of the dish is incomplete. */
function marginUnpricedLine(Dish $dish): RecipeItem
{
    return $dish->recipeItems()->create([
        'raw_name' => 'poivre',
        'quantity' => '2',
        'unit' => 'g',
        'waste_pct' => '0',
        'needs_price' => true,
    ]);
}

/**
 * The props of the sheet of a dish, as the chef sees it after the save.
 *
 * @return array{dish: array<string, mixed>, cost: array<string, mixed>}
 */
function marginSheetProps(User $user, Dish $dish): array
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
    $dish = marginDish(User::factory()->create(), ['target_margin' => '60']);

    $this->put(route('recipes.margin.update', $dish), ['target_margin' => '75'])
        ->assertRedirect(route('login'));

    expect($dish->refresh()->target_margin)->toBe('60.00');
});

test('a chef cannot change the margin of another chef (BR01)', function () {
    $dish = marginDish(User::factory()->create(), ['target_margin' => '60']);

    $this->actingAs(User::factory()->create())
        ->put(route('recipes.margin.update', $dish), ['target_margin' => '75'])
        ->assertForbidden();

    expect($dish->refresh()->target_margin)->toBe('60.00');
});

test('a valid margin is saved, with a comma or a dot', function (string $typed, string $stored) {
    $user = User::factory()->create();
    $dish = marginDish($user);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => $typed])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('recipes.show', $dish))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Marge cible enregistrée.');

    expect($dish->refresh()->target_margin)->toBe($stored);
})->with([
    'whole number' => ['75', '75.00'],
    'decimal comma' => ['72,5', '72.50'],
    'decimal dot' => ['72.5', '72.50'],
    'zero' => ['0', '0.00'],
    'highest value' => ['99.99', '99.99'],
    'highest value with a comma' => ['99,99', '99.99'],
]);

test('a wrong margin is refused with a clear message and nothing is saved', function (mixed $typed) {
    $user = User::factory()->create();
    $dish = marginDish($user, ['target_margin' => '60']);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => $typed])
        ->assertSessionHasErrors(['target_margin' => MARGIN_ERROR]);

    expect($dish->refresh()->target_margin)->toBe('60.00');
})->with([
    '100' => ['100'],
    'above 100' => ['150'],
    'negative' => ['-1'],
    'three decimals' => ['99.999'],
    'three decimals with a comma' => ['72,555'],
    'text' => ['abc'],
    'a percent sign' => ['70 %'],
    'two commas' => ['7,2,5'],
    'an array' => [['70']],
]);

test('a request without the field does not erase the margin', function () {
    $user = User::factory()->create();
    $dish = marginDish($user, ['target_margin' => '60']);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), [])
        ->assertSessionHasErrors('target_margin');

    expect($dish->refresh()->target_margin)->toBe('60.00');
});

test('an empty field removes the margin', function (?string $typed) {
    $user = User::factory()->create();
    $dish = marginDish($user, ['target_margin' => '60']);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => $typed])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('recipes.show', $dish))
        ->assertInertiaFlash('toast.message', 'Marge cible retirée.');

    expect($dish->refresh()->target_margin)->toBeNull();
})->with([
    'empty text' => [''],
    'null' => [null],
]);

test('a validated dish stays validated and keeps its lines and allergens (BR04 does not apply)', function () {
    $user = User::factory()->create();
    $dish = marginDish($user);
    marginRiceLine($user, $dish);
    marginUnpricedLine($dish);
    $dish->allergens()->create(['allergen_code' => 'milk', 'source_ingredients' => ['lait']]);

    $lines = $dish->recipeItems()->orderBy('id')->get()->toArray();
    $allergens = $dish->allergens()->orderBy('id')->get()->toArray();

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => '75'])
        ->assertSessionHasNoErrors();

    $dish->refresh();
    expect($dish->status)->toBe(DishStatus::Validated)
        ->and($dish->allergens_confirmed_at?->toDateTimeString())->toBe('2026-12-01 10:00:00')
        ->and($dish->recipeItems()->orderBy('id')->get()->toArray())->toBe($lines)
        ->and($dish->allergens()->orderBy('id')->get()->toArray())->toBe($allergens);
});

test('the sheet gives the selling price and the ratio of the saved margin', function () {
    $user = User::factory()->create();
    $dish = marginDish($user);
    // 320 g of rice at 2.00 € per kg = 0.64 €, for 4 portions = 0.16 € each.
    marginRiceLine($user, $dish);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => '75'])
        ->assertSessionHasNoErrors();

    // Selling price 0.16 / (1 - 0.75) = 0.64 €; ratio 0.16 / 0.64 = 0.25.
    $props = marginSheetProps($user, $dish);

    expect($props['dish']['target_margin'])->toBe('75')
        ->and($props['cost'])->toMatchArray([
            'cost_per_portion' => '0.16',
            'selling_price' => '0.64',
            'food_cost_ratio' => '0.2500',
        ]);

    // Another margin moves the price at once: 0.16 / (1 - 0.5) = 0.32 €, ratio 0.5.
    $this->put(route('recipes.margin.update', $dish), ['target_margin' => '50'])
        ->assertSessionHasNoErrors();

    expect(marginSheetProps($user, $dish)['cost'])->toMatchArray([
        'selling_price' => '0.32',
        'food_cost_ratio' => '0.5000',
    ]);
});

test('a margin of zero gives a selling price equal to the cost', function () {
    $user = User::factory()->create();
    $dish = marginDish($user);
    // 0.16 € per portion; with no margin the price is 0.16 / (1 - 0) = 0.16 €, ratio 1.
    marginRiceLine($user, $dish);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => '0'])
        ->assertSessionHasNoErrors();

    $props = marginSheetProps($user, $dish);

    expect($props['dish']['target_margin'])->toBe('0')
        ->and($props['cost'])->toMatchArray(['selling_price' => '0.16', 'food_cost_ratio' => '1.0000']);
});

test('a dish with an incomplete cost saves its margin but gets no selling price (BR13)', function () {
    $user = User::factory()->create();
    $dish = marginDish($user);
    marginRiceLine($user, $dish);
    marginUnpricedLine($dish);

    $this->actingAs($user)
        ->put(route('recipes.margin.update', $dish), ['target_margin' => '75'])
        ->assertSessionHasNoErrors();

    expect($dish->refresh()->target_margin)->toBe('75.00');

    $props = marginSheetProps($user, $dish);

    expect($props['dish']['target_margin'])->toBe('75')
        ->and($props['cost'])->toMatchArray([
            'complete' => false,
            'selling_price' => null,
            'food_cost_ratio' => null,
        ]);
});

test('the margin route only takes a numeric dish id', function () {
    $this->actingAs(User::factory()->create())
        ->put('/recipes/analyze/margin', ['target_margin' => '75'])
        ->assertNotFound();
});
