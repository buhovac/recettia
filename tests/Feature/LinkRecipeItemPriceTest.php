<?php

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Models\User;
use Illuminate\Support\Carbon;

const LINK_NOT_IN_LIST = 'Cet ingrédient n\'est pas dans votre liste de prix.';

/**
 * A validated dish for 4 people, without lines.
 *
 * @param  array<string, mixed>  $attributes
 */
function linkDish(User $user, array $attributes = []): Dish
{
    return $user->dishes()->create([
        'name' => 'Riz au lait',
        'portions' => 4,
        'status' => DishStatus::Validated,
        'allergens_confirmed_at' => Carbon::parse('2026-12-01 10:00:00'),
        ...$attributes,
    ]);
}

/** An ingredient of the price list: `$price` euros for `$packSize` of `$unit`. */
function linkIngredient(User $user, string $name, string $price, string $packSize, string $unit): Ingredient
{
    return $user->ingredients()->create([
        'name' => $name,
        'price' => $price,
        'purchase_quantity' => $packSize,
        'unit' => $unit,
    ]);
}

/** A recipe line, linked to an ingredient of the price list or not. */
function linkLine(Dish $dish, string $name, string $quantity, string $unit, ?Ingredient $ingredient = null): RecipeItem
{
    return $dish->recipeItems()->create([
        'raw_name' => $name,
        'quantity' => $quantity,
        'unit' => $unit,
        'waste_pct' => '0',
        'ingredient_id' => $ingredient?->id,
        'needs_price' => $ingredient === null,
    ]);
}

/**
 * The props the sheet page receives.
 *
 * @return array{dish: array<string, mixed>, lines: list<array<string, mixed>>, cost: array<string, mixed>, price_list: list<array<string, mixed>>}
 */
function linkSheetProps(User $user, Dish $dish): array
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

/**
 * What the edit page sends when the chef changes nothing.
 *
 * @return array<string, mixed>
 */
function linkEditPayload(Dish $dish): array
{
    return [
        'name' => $dish->name,
        'portions' => $dish->portions,
        'lines' => $dish->recipeItems()->orderBy('id')->get()->map(fn (RecipeItem $item): array => [
            'id' => $item->id,
            'name' => $item->raw_name,
            'quantity' => $item->quantity,
            'unit' => $item->unit,
            'waste_pct' => $item->waste_pct,
        ])->all(),
        'allergens' => $dish->allergens()->pluck('allergen_code')->all(),
    ];
}

test('guests are sent to the login page', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'riz', '320', 'g');
    $rice = linkIngredient($user, 'Riz rond', '2.00', '1', 'kg');

    $this->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $rice->id])
        ->assertRedirect(route('login'));

    expect($line->refresh()->ingredient_id)->toBeNull();
});

test('a chef cannot link a line of another chef (BR01)', function () {
    $owner = User::factory()->create();
    $dish = linkDish($owner);
    $line = linkLine($dish, 'riz', '320', 'g');
    $intruder = User::factory()->create();
    $intruderPrice = linkIngredient($intruder, 'Riz rond', '2.00', '1', 'kg');

    $this->actingAs($intruder)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $intruderPrice->id])
        ->assertForbidden();

    expect($line->refresh()->ingredient_id)->toBeNull()
        ->and($line->needs_price)->toBeTrue();
});

test('linking a line with a missing price gives its cost and updates the total', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $riceLine = linkLine($dish, 'riz', '320', 'g');
    // 500 ml of milk from a 1 l pack at 1.60 € = 0.5 × 1.60 = 0.80 €
    linkLine($dish, 'lait', '500', 'ml', linkIngredient($user, 'Lait entier', '1.60', '1', 'l'));
    // The name does not match, so only the chef can link it: "Riz rond" is not "riz".
    $ricePrice = linkIngredient($user, 'Riz rond', '2.00', '1', 'kg');

    $before = linkSheetProps($user, $dish);
    expect($before['lines'][0])->toMatchArray(['status' => 'missing_price', 'cost' => null, 'ingredient_id' => null])
        ->and($before['cost'])->toMatchArray(['known_total' => '0.80', 'complete' => false]);

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $riceLine]), ['ingredient_id' => $ricePrice->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('recipes.show', $dish))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Prix relié à la ligne « riz ».');

    $riceLine->refresh();
    expect($riceLine->ingredient_id)->toBe($ricePrice->id)
        ->and($riceLine->needs_price)->toBeFalse();

    // 320 g of rice from a 1 kg pack at 2.00 € = 0.32 × 2.00 = 0.64 €.
    // Total 0.64 + 0.80 = 1.44 €; per portion 1.44 / 4 = 0.36 €.
    $after = linkSheetProps($user, $dish);

    expect($after['lines'][0])->toMatchArray([
        'status' => 'priced',
        'cost' => '0.64',
        'ingredient_id' => $ricePrice->id,
    ])
        ->and($after['cost'])->toMatchArray([
            'known_total' => '1.44',
            'complete' => true,
            'cost_per_portion' => '0.36',
        ]);
});

test('a price in another kind of unit is linked but the cost stays incomplete', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'riz', '320', 'g');
    // A price per litre cannot price grams.
    $milk = linkIngredient($user, 'Lait entier', '1.60', '1', 'l');

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $milk->id])
        ->assertSessionHasNoErrors();

    expect($line->refresh()->ingredient_id)->toBe($milk->id)
        ->and($line->needs_price)->toBeFalse();

    $props = linkSheetProps($user, $dish);

    expect($props['lines'][0])->toMatchArray([
        'status' => 'unit_mismatch',
        'cost' => null,
        'ingredient_id' => $milk->id,
    ])
        ->and($props['cost'])->toMatchArray(['complete' => false, 'cost_per_portion' => '0.00']);
});

test('a price of another chef or an unknown price is refused (BR01)', function (string $case) {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'riz', '320', 'g');
    $foreignPrice = linkIngredient(User::factory()->create(), 'Riz rond', '2.00', '1', 'kg');

    $id = match ($case) {
        'another chef' => $foreignPrice->id,
        'unknown id' => $foreignPrice->id + 1000,
        'text' => 'riz',
    };

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $id])
        ->assertSessionHasErrors(['ingredient_id' => LINK_NOT_IN_LIST]);

    expect($line->refresh()->ingredient_id)->toBeNull()
        ->and($line->needs_price)->toBeTrue();
})->with(['another chef', 'unknown id', 'text']);

test('a line of another dish of the same chef is not found', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $otherDish = linkDish($user, ['name' => 'Gratin']);
    $otherLine = linkLine($otherDish, 'pommes de terre', '800', 'g');
    $price = linkIngredient($user, 'Pommes de terre', '1.50', '1', 'kg');

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $otherLine]), ['ingredient_id' => $price->id])
        ->assertNotFound();

    expect($otherLine->refresh()->ingredient_id)->toBeNull();
});

test('unlinking a line gives its price back as missing', function (?string $sent) {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'riz', '320', 'g', linkIngredient($user, 'Riz rond', '2.00', '1', 'kg'));

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $sent])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('recipes.show', $dish))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', 'Prix délié de la ligne « riz ».');

    expect($line->refresh()->ingredient_id)->toBeNull()
        ->and($line->needs_price)->toBeTrue();

    expect(linkSheetProps($user, $dish)['lines'][0])->toMatchArray([
        'status' => 'missing_price',
        'cost' => null,
        'ingredient_id' => null,
    ]);
})->with([
    'null' => [null],
    'empty text' => [''],
]);

test('a line can be moved from one price to another', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'riz', '320', 'g', linkIngredient($user, 'Riz rond', '2.00', '1', 'kg'));
    $basmati = linkIngredient($user, 'Riz basmati', '4.00', '1', 'kg');

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $basmati->id])
        ->assertSessionHasNoErrors();

    // 320 g from a 1 kg pack at 4.00 € = 0.32 × 4.00 = 1.28 €.
    expect($line->refresh()->ingredient_id)->toBe($basmati->id)
        ->and($line->needs_price)->toBeFalse()
        ->and(linkSheetProps($user, $dish)['lines'][0]['cost'])->toBe('1.28');
});

test('a validated dish stays validated and keeps its allergens and other lines (BR04 does not apply)', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'riz', '320', 'g');
    linkLine($dish, 'lait', '500', 'ml', linkIngredient($user, 'Lait entier', '1.60', '1', 'l'));
    linkLine($dish, 'poivre', '2', 'g');
    $dish->allergens()->create(['allergen_code' => 'milk', 'source_ingredients' => ['lait']]);

    $others = fn () => $dish->recipeItems()->where('id', '!=', $line->id)->orderBy('id')->get()->toArray();
    $untouched = ['dish_id', 'raw_name', 'quantity', 'unit', 'waste_pct'];
    $otherLines = $others();
    $lineBefore = $line->only($untouched);
    $allergens = $dish->allergens()->orderBy('id')->get()->toArray();
    $price = linkIngredient($user, 'Riz rond', '2.00', '1', 'kg');

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $price->id])
        ->assertSessionHasNoErrors();

    $dish->refresh();
    expect($dish->status)->toBe(DishStatus::Validated)
        ->and($dish->allergens_confirmed_at?->toDateTimeString())->toBe('2026-12-01 10:00:00')
        ->and($dish->allergens()->orderBy('id')->get()->toArray())->toBe($allergens)
        ->and($others())->toBe($otherLines)
        ->and($line->refresh()->only($untouched))->toBe($lineBefore);
});

test('a request without the field is refused and does not erase the link', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $price = linkIngredient($user, 'Riz rond', '2.00', '1', 'kg');
    $line = linkLine($dish, 'riz', '320', 'g', $price);

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), [])
        ->assertSessionHasErrors(['ingredient_id' => 'Choisissez un prix dans votre liste.']);

    expect($line->refresh()->ingredient_id)->toBe($price->id)
        ->and($line->needs_price)->toBeFalse();
});

test('the sheet gives the price list of the chef only, by name, and the link of each line', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    // Created out of order on purpose: the list is sorted by name.
    $rice = linkIngredient($user, 'Riz rond', '2.19', '250', 'g');
    $butter = linkIngredient($user, 'Beurre doux', '2.50', '250', 'g');
    $milk = linkIngredient($user, 'Lait entier', '1.60', '1', 'l');
    linkIngredient(User::factory()->create(), 'Aubergine', '3.00', '1', 'kg');
    linkLine($dish, 'riz', '320', 'g', $rice);
    linkLine($dish, 'sel', '5', 'g');

    $props = linkSheetProps($user, $dish);

    expect($props['price_list'])->toBe([
        ['id' => $butter->id, 'name' => 'Beurre doux', 'price_text' => "2,50\u{00A0}€ pour 250\u{00A0}g"],
        ['id' => $milk->id, 'name' => 'Lait entier', 'price_text' => "1,60\u{00A0}€ pour 1\u{00A0}l"],
        ['id' => $rice->id, 'name' => 'Riz rond', 'price_text' => "2,19\u{00A0}€ pour 250\u{00A0}g"],
    ])
        ->and(array_column($props['lines'], 'ingredient_id'))->toBe([$rice->id, null])
        // The text of the list is the one of the lines.
        ->and($props['lines'][0]['price_text'])->toBe($props['price_list'][2]['price_text']);
});

test('the price list is empty for a chef without prices', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    linkLine($dish, 'riz', '320', 'g');
    linkIngredient(User::factory()->create(), 'Riz rond', '2.00', '1', 'kg');

    expect(linkSheetProps($user, $dish)['price_list'])->toBe([]);
});

test('a link made by hand to a price with another name survives a save of the dish', function () {
    $user = User::factory()->create();
    $dish = linkDish($user);
    $line = linkLine($dish, 'cream', '100', 'ml');
    $dish->allergens()->create(['allergen_code' => 'milk', 'source_ingredients' => ['cream']]);
    $price = linkIngredient($user, 'Crème fraîche', '2.00', '1', 'l');

    $this->actingAs($user)
        ->put(route('recipes.lines.price.update', [$dish, $line]), ['ingredient_id' => $price->id])
        ->assertSessionHasNoErrors();

    // The name "cream" is not "Crème fraîche": only the chef's choice made the link.
    $this->put(route('recipes.update', $dish), linkEditPayload($dish))
        ->assertSessionHasNoErrors();

    $line->refresh();
    expect($line->ingredient_id)->toBe($price->id)
        ->and($line->needs_price)->toBeFalse()
        ->and($dish->refresh()->status)->toBe(DishStatus::Validated);
});

test('the route only takes numeric ids', function () {
    $this->actingAs(User::factory()->create())
        ->put('/recipes/analyze/lines/1/price', ['ingredient_id' => null])
        ->assertNotFound();
});
