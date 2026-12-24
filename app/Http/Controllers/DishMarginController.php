<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDishMarginRequest;
use App\Models\Dish;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DishMarginController extends Controller
{
    /**
     * Save the target margin of a dish, or remove it when the field is empty.
     * Only this column changes: the status, the lines and the allergens are
     * untouched, so a validated dish stays validated (BR04 does not apply).
     * The selling price is not stored: the sheet computes it from the margin.
     */
    public function update(UpdateDishMarginRequest $request, Dish $dish): RedirectResponse
    {
        /** @var array{target_margin: string|int|float|null} $data */
        $data = $request->validated();

        $dish->update(['target_margin' => $data['target_margin']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $data['target_margin'] === null ? 'Marge cible retirée.' : 'Marge cible enregistrée.',
        ]);

        return to_route('recipes.show', $dish);
    }
}
