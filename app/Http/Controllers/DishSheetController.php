<?php

namespace App\Http\Controllers;

use App\Enums\Allergen;
use App\Models\Dish;
use App\Models\DishAllergen;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Models\User;
use App\Services\FoodCost\FoodCostCalculator;
use App\Services\FoodCost\LineCostStatus;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

class DishSheetController extends Controller
{
    /**
     * The sheet of a dish: its lines, their cost, the totals and the
     * allergens. Every amount comes from FoodCostCalculator (BR08); the page
     * only formats the texts it receives.
     */
    public function show(#[CurrentUser] User $user, Dish $dish, FoodCostCalculator $calculator): Response
    {
        // Only the owner may open a dish (BR01).
        abort_unless($dish->user_id === $user->id, 403);

        $dish->load([
            'recipeItems' => fn ($query) => $query->orderBy('id'),
            'recipeItems.ingredient',
            'allergens' => fn ($query) => $query->orderBy('id'),
        ]);

        // An invalid quantity or waste throws here, on purpose: it is not hidden.
        $cost = $calculator->forDish($dish)->toArray();
        $lineCosts = collect($cost['lines'])->keyBy('recipe_item_id');

        return Inertia::render('recipes/Show', [
            'dish' => [
                'id' => $dish->id,
                'name' => $dish->name,
                'portions' => $dish->portions,
                'status' => $dish->status->value,
                'status_label' => $dish->status->label(),
                'target_margin' => $dish->target_margin === null ? null : self::decimal($dish->target_margin),
                // BR03: the allergens are confirmed once the dish is validated.
                'allergens_confirmed' => $dish->allergens_confirmed_at !== null,
                'allergens' => $dish->allergens
                    ->map(fn (DishAllergen $allergen): array => [
                        'code' => $allergen->allergen_code,
                        'label' => Allergen::tryFrom($allergen->allergen_code)?->label() ?? $allergen->allergen_code,
                    ])
                    ->values()
                    ->all(),
            ],
            'lines' => $dish->recipeItems
                ->map(fn (RecipeItem $item): array => $this->line($item, $lineCosts->get($item->id)))
                ->values()
                ->all(),
            'cost' => [
                'known_total' => $cost['known_total'],
                'complete' => $cost['complete'],
                'cost_per_portion' => $cost['cost_per_portion'],
                'selling_price' => $cost['selling_price'],
                'food_cost_ratio' => $cost['food_cost_ratio'],
            ],
            'price_list' => $this->priceList($user),
        ]);
    }

    /**
     * The chef's own price list, for the "link to a price" choice. Only the
     * user's rows are read (BR01).
     *
     * @return list<array{id: int, name: string, price_text: string}>
     */
    private function priceList(User $user): array
    {
        $ingredients = $user->ingredients()
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return array_values($ingredients
            ->map(fn (Ingredient $ingredient): array => [
                'id' => $ingredient->id,
                'name' => $ingredient->name,
                'price_text' => self::packPrice($ingredient),
            ])
            ->all());
    }

    /**
     * One recipe line, with what the calculator found for it.
     *
     * @param  array{status: string, gross_quantity: string, cost: string|null}|null  $lineCost
     * @return array<string, mixed>
     */
    private function line(RecipeItem $item, ?array $lineCost): array
    {
        // forDish() returns one result per recipe item: a miss would be a bug.
        if ($lineCost === null) {
            throw new LogicException("No cost was computed for the recipe item {$item->id}.");
        }

        return [
            'id' => $item->id,
            // The link to the price list, set by name or by hand; null when none.
            'ingredient_id' => $item->ingredient_id,
            'name' => $item->raw_name,
            'quantity' => self::decimal($item->quantity),
            'unit' => $item->unit,
            'waste_pct' => self::decimal($item->waste_pct),
            'gross_quantity' => self::decimal($lineCost['gross_quantity']),
            'status' => $lineCost['status'],
            'status_label' => LineCostStatus::from($lineCost['status'])->label(),
            'cost' => $lineCost['cost'],
            'price_text' => self::priceText($item->ingredient),
        ];
    }

    /**
     * The price of the linked ingredient, for one pack: "2,19 € pour 250 g".
     * Null when no ingredient is linked: a price is never guessed (BR07).
     */
    private static function priceText(?Ingredient $ingredient): ?string
    {
        return $ingredient === null ? null : self::packPrice($ingredient);
    }

    /**
     * The price of one pack of an ingredient: "2,19 € pour 250 g".
     */
    private static function packPrice(Ingredient $ingredient): string
    {
        $price = str_replace('.', ',', $ingredient->price);
        $pack = self::decimal($ingredient->purchase_quantity);

        // Non-breaking spaces keep the amount and its unit on one line.
        return "{$price}\u{00A0}€ pour {$pack}\u{00A0}".self::unitLabel($ingredient->unit);
    }

    private static function unitLabel(string $unit): string
    {
        return $unit === 'piece' ? 'pièce(s)' : $unit;
    }

    /**
     * A decimal without useless zeros: "250.000" becomes "250". Never a float.
     */
    private static function decimal(string $value): string
    {
        return BigDecimal::of($value)->strippedOfTrailingZeros()->toString();
    }
}
