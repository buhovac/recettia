<?php

namespace App\Actions;

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves the chef's corrections on a dish: name, portions, lines, allergens.
 *
 * Everything is written in one transaction. A line that is kept also keeps its
 * id, so its link to the price list survives. No model is called.
 */
class UpdateDish
{
    /**
     * @param  array{
     *     name: string,
     *     portions?: int|string|null,
     *     lines: list<array{id?: int|string|null, name: string, quantity: string|int|float, unit: string, waste_pct: string|int|float}>,
     *     allergens: list<string>
     * }  $data  Already checked by UpdateDishRequest.
     */
    public function handle(Dish $dish, array $data): Dish
    {
        return DB::transaction(function () use ($dish, $data): Dish {
            $linesChanged = $this->saveLines($dish, $data['lines']);
            $allergensChanged = $this->saveAllergens($dish, $data['allergens']);

            $dish->fill([
                'name' => $data['name'],
                'portions' => $data['portions'] ?? null,
            ]);

            // BR04: other ingredients may mean other allergens, so the chef must
            // confirm them again. The dish goes back to the drafts.
            if ($linesChanged || $allergensChanged) {
                $dish->fill(['status' => DishStatus::Draft, 'allergens_confirmed_at' => null]);
            }

            $dish->save();

            return $dish;
        });
    }

    /**
     * Updates, creates and deletes lines so the dish has exactly the given ones.
     *
     * @param  list<array{id?: int|string|null, name: string, quantity: string|int|float, unit: string, waste_pct: string|int|float}>  $lines
     * @return bool Whether an ingredient was added, removed or renamed. A new
     *              quantity or waste changes the cost, not the allergens.
     */
    private function saveLines(Dish $dish, array $lines): bool
    {
        $priceList = $this->priceListByName($dish);
        $existing = $dish->recipeItems()->get()->keyBy('id');
        $changed = false;
        $keptIds = [];

        foreach ($lines as $line) {
            $item = $existing->get((int) ($line['id'] ?? 0)) ?? new RecipeItem(['dish_id' => $dish->id]);
            $sameName = $item->exists && self::key($item->raw_name) === self::key($line['name']);

            // Same name and already linked: keep the link. Otherwise look the name
            // up again: the price may have been added since. Never guessed (BR07).
            $ingredientId = $sameName && $item->ingredient_id !== null
                ? $item->ingredient_id
                : $priceList->get(self::key($line['name']))?->id;

            $item->fill([
                'ingredient_id' => $ingredientId,
                'raw_name' => $line['name'],
                'quantity' => $line['quantity'],
                'unit' => $line['unit'],
                'waste_pct' => $line['waste_pct'],
                'needs_price' => $ingredientId === null,
            ])->save();

            $keptIds[] = $item->id;
            $changed = $changed || ! $sameName;
        }

        // The lines the chef removed on screen are the ones not sent back.
        $deleted = $dish->recipeItems()->whereNotIn('id', $keptIds)->delete();

        return $changed || $deleted > 0;
    }

    /**
     * @param  list<string>  $codes
     * @return bool Whether an allergen was added or removed.
     */
    private function saveAllergens(Dish $dish, array $codes): bool
    {
        $deleted = $dish->allergens()->whereNotIn('allergen_code', $codes)->delete();

        // An allergen that stays keeps the source ingredients found by the AI.
        $added = array_diff($codes, $dish->allergens()->pluck('allergen_code')->all());

        foreach ($added as $code) {
            // Ticked by the chef, not found by the AI: no source ingredient.
            $dish->allergens()->create(['allergen_code' => $code, 'source_ingredients' => []]);
        }

        return $deleted > 0 || $added !== [];
    }

    /**
     * The owner's whole price list in one query. If two ingredients share a
     * name, the latest one wins, as in SaveInvoicePrices.
     *
     * @return Collection<string, Ingredient>
     */
    private function priceListByName(Dish $dish): Collection
    {
        return Ingredient::query()
            ->where('user_id', $dish->user_id)
            ->orderBy('id')
            ->get()
            ->keyBy(fn (Ingredient $ingredient): string => self::key($ingredient->name));
    }

    /**
     * Lower case, runs of spaces reduced to one, trimmed: "Crème  Fraîche" and
     * "crème fraîche" are the same ingredient.
     */
    private static function key(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
    }
}
