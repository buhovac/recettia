<?php

namespace App\Http\Controllers;

use App\Enums\DishStatus;
use App\Http\Requests\StoreWeeklyMenuRequest;
use App\Http\Requests\UpdateWeeklyMenuRequest;
use App\Models\Dish;
use App\Models\MenuSection;
use App\Models\User;
use App\Models\WeeklyMenu;
use App\Services\Menu\MenuQrCode;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WeeklyMenuController extends Controller
{
    /**
     * The chef's menus, newest first.
     */
    public function index(#[CurrentUser] User $user): Response
    {
        $menus = $user->weeklyMenus()
            ->withCount('sections')
            ->latest()
            ->get()
            ->map(fn (WeeklyMenu $menu): array => [
                'id' => $menu->id,
                'name' => $menu->name,
                'week_start' => $menu->week_start?->translatedFormat('j F Y'),
                'is_public' => $menu->is_public,
                'sections_count' => $menu->sections_count,
            ]);

        return Inertia::render('menus/Index', ['menus' => $menus]);
    }

    public function store(StoreWeeklyMenuRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        // A new menu is private: the chef publishes it once it is ready.
        $menu = $user->weeklyMenus()->create([...$request->validated(), 'is_public' => false]);

        return to_route('menus.edit', $menu);
    }

    /**
     * One menu, its sections and dishes, the validated dishes it can still
     * take, and its QR code.
     */
    public function edit(WeeklyMenu $menu, #[CurrentUser] User $user, MenuQrCode $qrCode): Response
    {
        Gate::authorize('view', $menu);

        $menu->load('sections.dishes');

        return Inertia::render('menus/Edit', [
            'menu' => [
                'id' => $menu->id,
                'name' => $menu->name,
                'week_start' => $menu->week_start?->toDateString(),
                'is_public' => $menu->is_public,
                'sections' => $menu->sections->map(fn (MenuSection $section): array => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'dishes' => $section->dishes->map(fn (Dish $dish): array => [
                        'id' => $dish->id,
                        'name' => $dish->name,
                    ])->values(),
                ])->values(),
            ],
            'validatedDishes' => $user->dishes()
                ->where('status', DishStatus::Validated)
                ->orderBy('name')
                ->get(['id', 'name']),
            'publicUrl' => $qrCode->url($menu),
            'qrSvg' => $qrCode->svg($menu),
        ]);
    }

    public function update(UpdateWeeklyMenuRequest $request, WeeklyMenu $menu): RedirectResponse
    {
        Gate::authorize('update', $menu);

        $menu->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => $menu->is_public
            ? 'Menu enregistré. Il est public : le QR code fonctionne.'
            : 'Menu enregistré. Il est privé : le QR code mène à une page introuvable.']);

        return to_route('menus.edit', $menu);
    }

    public function destroy(WeeklyMenu $menu): RedirectResponse
    {
        Gate::authorize('delete', $menu);

        // Sections and their dish links go with it (cascade); the dishes stay.
        $menu->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Menu supprimé. Ses recettes restent dans Mes recettes.']);

        return to_route('menus.index');
    }

    /**
     * The QR code as an SVG file, to print or to send to a printer.
     */
    public function qrCode(WeeklyMenu $menu, MenuQrCode $qrCode): \Illuminate\Http\Response
    {
        Gate::authorize('view', $menu);

        return response($qrCode->svg($menu, 600), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="menu-'.$menu->id.'-qr.svg"',
        ]);
    }
}
