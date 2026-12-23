<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class IngredientPriceController extends Controller
{
    /**
     * "Price list": the chef's own saved prices, by name. Only the user's rows
     * are read (BR01), nothing is written and no model is called. The page
     * filters and sorts in the browser, so there is no pagination.
     */
    public function index(#[CurrentUser] User $user): Response
    {
        $ingredients = $user->ingredients()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn (Ingredient $ingredient): array => [
                'id' => $ingredient->id,
                'name' => $ingredient->name,
                'price' => $ingredient->price,
                'purchase_quantity' => self::quantity($ingredient->purchase_quantity),
                'unit' => $ingredient->unit,
                'supplier' => $ingredient->supplier,
                'price_source' => $ingredient->price_source->value,
                'price_source_label' => $ingredient->price_source->label(),
                'price_observed_on' => $ingredient->price_observed_at?->translatedFormat('j F Y'),
            ]);

        return Inertia::render('prices/Index', ['ingredients' => $ingredients]);
    }

    /**
     * A pack size without useless zeros: "250.000" becomes "250", "0.500"
     * becomes "0.5". Decimal text all the way, never a float.
     */
    private static function quantity(string $quantity): string
    {
        return BigDecimal::of($quantity)->strippedOfTrailingZeros()->toString();
    }
}
