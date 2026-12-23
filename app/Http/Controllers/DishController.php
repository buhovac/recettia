<?php

namespace App\Http\Controllers;

use App\Actions\UpdateDish;
use App\Enums\Allergen;
use App\Http\Requests\UpdateDishRequest;
use App\Models\Dish;
use App\Models\DishAllergen;
use App\Models\RecipeItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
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

    /**
     * The form to correct a dish: name, portions, lines and allergens.
     */
    public function edit(#[CurrentUser] User $user, Dish $dish): Response
    {
        // Only the owner may open a dish (BR01).
        abort_unless($dish->user_id === $user->id, 403);

        return Inertia::render('recipes/Edit', [
            'dish' => [
                'id' => $dish->id,
                'name' => $dish->name,
                'portions' => $dish->portions,
                'status' => $dish->status->value,
                'status_label' => $dish->status->label(),
                'recipe_text' => $dish->recipe_text,
                'lines' => $dish->recipeItems()->orderBy('id')->get()
                    ->map(fn (RecipeItem $item): array => [
                        'id' => $item->id,
                        'name' => $item->raw_name,
                        'quantity' => self::decimal($item->quantity),
                        'unit' => $item->unit,
                        'waste_pct' => self::decimal($item->waste_pct),
                        'needs_price' => $item->needs_price,
                    ]),
                'allergens' => $dish->allergens()->get()
                    ->map(fn (DishAllergen $allergen): array => [
                        'code' => $allergen->allergen_code,
                        'source_ingredients' => $allergen->source_ingredients,
                    ]),
            ],
            // The closed list of 14 (BR02), for the checkboxes.
            'allergenOptions' => array_map(fn (Allergen $allergen): array => [
                'code' => $allergen->value,
                'label' => $allergen->label(),
            ], Allergen::cases()),
        ]);
    }

    /**
     * Save the corrections. UpdateDishRequest checks the owner and the fields,
     * UpdateDish writes them.
     */
    public function update(UpdateDishRequest $request, Dish $dish, UpdateDish $updateDish): RedirectResponse
    {
        /** @var array{name: string, portions?: int|string|null, lines: list<array{id?: int|string|null, name: string, quantity: string|int|float, unit: string, waste_pct: string|int|float}>, allergens: list<string>} $data */
        $data = $request->validated();

        $updateDish->handle($dish, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Recette « {$dish->name} » enregistrée."]);

        return to_route('recipes.index');
    }

    /**
     * A decimal without useless zeros: "250.000" becomes "250". Never a float.
     */
    private static function decimal(string $value): string
    {
        return BigDecimal::of($value)->strippedOfTrailingZeros()->toString();
    }
}

// use App\Models\Dish;
// use App\Models\User;
// use Illuminate\Container\Attributes\CurrentUser;
// use Inertia\Inertia;
// use Inertia\Response;
//
// class DishController extends Controller
// {
//    /**
//     * "My recipes": the chef's own dishes, newest first. Only the user's rows
//     * are read (BR01).
//     */
//    public function index(#[CurrentUser] User $user): Response
//    {
//        $dishes = $user->dishes()
//            ->withCount([
//                'recipeItems',
//                'recipeItems as missing_prices_count' => fn ($query) => $query->where('needs_price', true),
//                'allergens',
//            ])
//            ->latest()
//            ->get()
//            ->map(fn (Dish $dish): array => [
//                'id' => $dish->id,
//                'name' => $dish->name,
//                'status' => $dish->status->value,
//                'status_label' => $dish->status->label(),
//                'portions' => $dish->portions,
//                'lines_count' => $dish->recipe_items_count,
//                'missing_prices_count' => $dish->missing_prices_count,
//                'allergens_count' => $dish->allergens_count,
//                'saved_on' => $dish->created_at?->translatedFormat('j F Y'),
//            ]);
//
//        return Inertia::render('recipes/Index', ['dishes' => $dishes]);
//    }
// }
