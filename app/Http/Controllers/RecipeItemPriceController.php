<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRecipeItemPriceRequest;
use App\Models\Dish;
use App\Models\RecipeItem;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RecipeItemPriceController extends Controller
{
    /**
     * Link a line to a price of the chef's list by hand, or unlink it (null).
     * Only the link and needs_price change: the status, the allergens and the
     * other lines are untouched, so a validated dish stays validated (BR04 does
     * not apply: a price is not an allergen). No cost is stored: the sheet
     * recomputes it (BR08).
     */
    public function update(UpdateRecipeItemPriceRequest $request, Dish $dish, RecipeItem $recipeItem): RedirectResponse
    {
        /** @var array{ingredient_id: int|string|null} $data */
        $data = $request->validated();

        $ingredientId = $data['ingredient_id'] === null ? null : (int) $data['ingredient_id'];

        $recipeItem->update([
            'ingredient_id' => $ingredientId,
            'needs_price' => $ingredientId === null,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $ingredientId === null
                ? "Prix délié de la ligne « {$recipeItem->raw_name} »."
                : "Prix relié à la ligne « {$recipeItem->raw_name} ».",
        ]);

        return to_route('recipes.show', $dish);
    }
}
