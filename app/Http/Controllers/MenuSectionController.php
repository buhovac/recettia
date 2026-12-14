<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMenuSectionRequest;
use App\Models\MenuSection;
use App\Models\WeeklyMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class MenuSectionController extends Controller
{
    /**
     * Adds a section ("Entrées", "Plats"…) at the end of the menu.
     */
    public function store(StoreMenuSectionRequest $request, WeeklyMenu $menu): RedirectResponse
    {
        Gate::authorize('update', $menu);

        $menu->sections()->create([
            'name' => $request->string('section_name')->toString(),
            'position' => (int) $menu->sections()->reorder()->max('position') + 1,
        ]);

        return to_route('menus.edit', $menu);
    }

    /**
     * The section is read through its menu (scoped binding): a section of
     * another menu gives a 404.
     */
    public function destroy(WeeklyMenu $menu, MenuSection $section): RedirectResponse
    {
        Gate::authorize('update', $menu);

        $section->delete();

        return to_route('menus.edit', $menu);
    }
}
