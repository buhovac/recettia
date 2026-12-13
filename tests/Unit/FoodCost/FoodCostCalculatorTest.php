<?php

use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Services\FoodCost\FoodCostCalculator;
use App\Services\FoodCost\LineCostStatus;
use App\Services\FoodCost\UnitConverter;

/*
 * Models are built in memory, with their relations set by hand: the formulas
 * need no database. Prices are for a pack (price for purchase_quantity × unit).
 */

function costCalculator(): FoodCostCalculator
{
    return new FoodCostCalculator(new UnitConverter);
}

function pricedIngredient(string $price, string $purchaseQuantity, string $unit): Ingredient
{
    return new Ingredient(['name' => 'test', 'price' => $price, 'purchase_quantity' => $purchaseQuantity, 'unit' => $unit]);
}

function recipeLine(string $name, string $quantity, string $unit, ?Ingredient $ingredient, string $wastePct = '0'): RecipeItem
{
    $item = new RecipeItem(['raw_name' => $name, 'quantity' => $quantity, 'unit' => $unit, 'waste_pct' => $wastePct]);

    return $item->setRelation('ingredient', $ingredient);
}

/**
 * @param  list<RecipeItem>  $items
 */
function dishWith(array $items, ?int $portions = 4, ?string $targetMargin = null): Dish
{
    $dish = new Dish(['name' => 'Risotto', 'portions' => $portions, 'target_margin' => $targetMargin]);

    return $dish->setRelation('recipeItems', collect($items));
}

test('a recipe in grams is priced from a price per kilogram', function () {
    // 320 g of rice at 3.20 € per kg = 1.024 €
    $cost = costCalculator()->forItem(recipeLine('riz arborio', '320', 'g', pricedIngredient('3.20', '1', 'kg')));

    expect($cost->status)->toBe(LineCostStatus::Priced)
        ->and((string) $cost->cost?->toScale(3))->toBe('1.024');
});

test('a price for a pack is divided by the pack size', function () {
    // Butter at 2.19 € for 250 g; 60 g = 0.24 × 2.19 = 0.5256 €
    $cost = costCalculator()->forItem(recipeLine('beurre', '60', 'g', pricedIngredient('2.19', '250', 'g')));

    expect((string) $cost->cost?->toScale(4))->toBe('0.5256');
});

test('waste increases the quantity to buy', function () {
    // 900 g net with 10 % waste = 1000 g gross; at 5.00 € per kg = 5.00 €
    $cost = costCalculator()->forItem(recipeLine('carottes', '900', 'g', pricedIngredient('5.00', '1', 'kg'), wastePct: '10'));

    expect((string) $cost->grossQuantity->toScale(3))->toBe('1000.000')
        ->and((string) $cost->cost?->toScale(2))->toBe('5.00');
});

test('a waste of 99 % is allowed and 100 % is refused (BR06)', function () {
    $cost = costCalculator()->forItem(recipeLine('zeste', '1', 'g', pricedIngredient('10.00', '1', 'kg'), wastePct: '99'));

    expect((string) $cost->grossQuantity->toScale(3))->toBe('100.000')
        ->and(fn () => costCalculator()->forItem(recipeLine('zeste', '1', 'g', null, wastePct: '100')))
        ->toThrow(InvalidArgumentException::class);
});

test('a zero or negative quantity is refused (BR05)', function (string $quantity) {
    expect(fn () => costCalculator()->forItem(recipeLine('sel', $quantity, 'g', null)))
        ->toThrow(InvalidArgumentException::class);
})->with(['zero' => '0', 'negative' => '-5']);

test('a line without a price is reported, never guessed (BR07)', function () {
    $cost = costCalculator()->forItem(recipeLine('safran', '0.2', 'g', null));

    expect($cost->status)->toBe(LineCostStatus::MissingPrice)
        ->and($cost->cost)->toBeNull();
});

test('a line measured differently from its price is reported', function () {
    // The recipe says 100 ml of cream, the price list sells it by the kilogram.
    $cost = costCalculator()->forItem(recipeLine('crème', '100', 'ml', pricedIngredient('6.00', '1', 'kg')));

    expect($cost->status)->toBe(LineCostStatus::UnitMismatch)
        ->and($cost->cost)->toBeNull();
});

test('a complete dish gets its cost per portion, selling price and food cost ratio', function () {
    // 1.024 + 0.5256 + 2.976 = 4.5256 € for 4 portions = 1.1314 € per portion.
    // With a 70 % target margin: 1.1314 / 0.30 = 3.7713 €, and a 30 % food cost.
    $cost = costCalculator()->forDish(dishWith([
        recipeLine('riz arborio', '320', 'g', pricedIngredient('3.20', '1', 'kg')),
        recipeLine('beurre', '60', 'g', pricedIngredient('2.19', '250', 'g')),
        recipeLine('crevettes', '240', 'g', pricedIngredient('12.40', '1', 'kg')),
    ], portions: 4, targetMargin: '70'));

    expect($cost->complete)->toBeTrue()
        ->and($cost->toArray())->toMatchArray([
            'known_total' => '4.53',
            'cost_per_portion' => '1.13',
            'selling_price' => '3.77',
            'food_cost_ratio' => '0.3000',
        ]);
});

test('a missing price leaves the cost incomplete, with no selling price (BR13)', function () {
    $cost = costCalculator()->forDish(dishWith([
        recipeLine('riz arborio', '320', 'g', pricedIngredient('3.20', '1', 'kg')),
        recipeLine('safran', '0.2', 'g', null),
    ], portions: 4, targetMargin: '70'));

    expect($cost->complete)->toBeFalse()
        ->and($cost->toArray())->toMatchArray([
            'known_total' => '1.02',
            'cost_per_portion' => '0.26',
            'selling_price' => null,
            'food_cost_ratio' => null,
        ]);
});

test('zero or unknown portions give no cost per portion', function (?int $portions) {
    $cost = costCalculator()->forDish(dishWith([
        recipeLine('riz arborio', '320', 'g', pricedIngredient('3.20', '1', 'kg')),
    ], portions: $portions, targetMargin: '70'));

    expect($cost->toArray())->toMatchArray([
        'known_total' => '1.02',
        'cost_per_portion' => null,
        'selling_price' => null,
    ]);
})->with(['zero portions' => 0, 'unknown portions' => null]);

test('no target margin means no suggested selling price', function () {
    $cost = costCalculator()->forDish(dishWith([
        recipeLine('riz arborio', '320', 'g', pricedIngredient('3.20', '1', 'kg')),
    ], portions: 4));

    expect($cost->toArray()['selling_price'])->toBeNull();
});

test('a dish without lines is not complete', function () {
    expect(costCalculator()->forDish(dishWith([]))->complete)->toBeFalse();
});
