<?php

namespace App\Actions;

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\RecipeAnalysis\ValidatedRecipe;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stores a validated analysis as a draft dish of the chef (BR12).
 *
 * The dish, its recipe lines and its allergens are written in one transaction:
 * either everything is saved, or nothing is. Each line is matched to the chef's
 * own price list by exact name, case ignored; a line with no match is flagged
 * needs_price and its price is never guessed (BR07).
 */
class SaveDraftDish
{
    public function handle(User $user, ValidatedRecipe $recipe, string $recipeText): Dish
    {
        $priceList = $this->priceListByName($user);

        return DB::transaction(function () use ($user, $recipe, $recipeText, $priceList): Dish {
            $dish = $user->dishes()->create([
                'name' => $recipe->dishName,
                'recipe_text' => $recipeText,
                'portions' => $recipe->portions,
                'status' => DishStatus::Draft,
                'ai_generated' => true,
                // The chef has not confirmed the allergens yet (BR03).
                'allergens_confirmed_at' => null,
            ]);

            foreach ($recipe->ingredients as $line) {
                $ingredient = $priceList->get(self::key($line['name']));

                $dish->recipeItems()->create([
                    'ingredient_id' => $ingredient?->id,
                    'raw_name' => $line['name'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'],
                    'needs_price' => $ingredient === null,
                ]);
            }

            foreach ($recipe->allergens as $allergen) {
                $dish->allergens()->create([
                    'allergen_code' => $allergen['code'],
                    'source_ingredients' => $allergen['source_ingredients'],
                ]);
            }

            return $dish;
        });
    }

    /**
     * One query for the whole price list, keyed by lower-case name. The
     * comparison is done in PHP so it ignores case on accented letters too
     * ("Crème" and "crème"), which SQLite's lower() does not.
     *
     * @return Collection<string, Ingredient>
     */
    private function priceListByName(User $user): Collection
    {
        return $user->ingredients()->get()->keyBy(fn (Ingredient $ingredient): string => self::key($ingredient->name));
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
