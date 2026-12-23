<?php

namespace App\Http\Controllers;

use App\Enums\DishStatus;
use App\Models\Dish;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class DishValidationController extends Controller
{
    /**
     * The chef confirms the allergens of a draft: it becomes a validated
     * recipe, the only kind a menu can show (BR03).
     */
    public function store(Dish $dish): RedirectResponse
    {
        Gate::authorize('update', $dish);

        if ($dish->status === DishStatus::Draft) {
            $dish->update([
                'status' => DishStatus::Validated,
                'allergens_confirmed_at' => now(),
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Allergènes confirmés : « {$dish->name} » peut entrer dans un menu."]);

        return to_route('recipes.index');
    }
}
