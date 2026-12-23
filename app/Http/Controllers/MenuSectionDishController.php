<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddDishToSectionRequest;
use App\Models\Dish;
use App\Models\MenuSection;
use App\Models\WeeklyMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class MenuSectionDishController extends Controller
{
    /**
     * Puts one of the chef's validated dishes at the end of a section. The
     * request has already checked the dish (AddDishToSectionRequest).
     */
    public function store(AddDishToSectionRequest $request, WeeklyMenu $menu, MenuSection $section): RedirectResponse
    {
        Gate::authorize('update', $menu);

        $section->dishes()->syncWithoutDetaching([
            $request->integer('dish_id') => ['position' => (int) $section->dishes()->reorder()->max('position') + 1],
        ]);

        return to_route('menus.edit', $menu);
    }

    public function destroy(WeeklyMenu $menu, MenuSection $section, Dish $dish): RedirectResponse
    {
        Gate::authorize('update', $menu);

        $section->dishes()->detach($dish->id);

        return to_route('menus.edit', $menu);
    }
}
