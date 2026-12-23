<?php

namespace App\Http\Controllers;

use App\Enums\Allergen;
use App\Models\Dish;
use App\Models\DishAllergen;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DishController extends Controller
{
    /**
     * "My recipes": the chef's own dishes, newest first. Only the user's rows
     * are read (BR01).
     */
    public function index(#[CurrentUser] User $user): Response
    {
        $dishes = $user->dishes()
            ->with('allergens')
            ->withCount([
                'recipeItems',
                'recipeItems as missing_prices_count' => fn ($query) => $query->where('needs_price', true),
                'allergens',
            ])
            ->latest()
            ->get()
            ->map(fn (Dish $dish): array => [
                'id' => $dish->id,
                'name' => $dish->name,
                'status' => $dish->status->value,
                'status_label' => $dish->status->label(),
                'portions' => $dish->portions,
                'lines_count' => $dish->recipe_items_count,
                'missing_prices_count' => $dish->missing_prices_count,
                'allergens_count' => $dish->allergens_count,
                // Shown next to the confirm button: the chef sees what they confirm.
                'allergens' => $dish->allergens
                    ->map(fn (DishAllergen $allergen): string => Allergen::tryFrom($allergen->allergen_code)?->label() ?? $allergen->allergen_code)
                    ->values()
                    ->all(),
                'saved_on' => $dish->created_at?->translatedFormat('j F Y'),
            ]);

        return Inertia::render('recipes/Index', ['dishes' => $dishes]);
    }
}
