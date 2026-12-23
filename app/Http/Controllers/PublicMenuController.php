<?php

namespace App\Http\Controllers;

use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\DishAllergen;
use App\Models\MenuSection;
use App\Models\WeeklyMenu;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The page a diner reaches by scanning the QR code.
 *
 * It is plain database reads: no AI agent, no session, no cookie, no script
 * (README: "QR menu = zero AI calls"). The route runs without the web
 * middleware group, so Laravel starts no session and sets no cookie.
 */
class PublicMenuController extends Controller
{
    public function __invoke(Request $request, string $qrToken): Response
    {
        // A private or unknown menu looks the same from outside: not found.
        $menu = WeeklyMenu::query()
            ->where('qr_token', $qrToken)
            ->where('is_public', true)
            ->firstOrFail();

        // Only validated dishes, whose allergens the chef confirmed (BR03, BR04).
        $menu->load(['sections.dishes' => fn ($query) => $query
            ->where('status', DishStatus::Validated)
            ->whereNotNull('allergens_confirmed_at')
            ->with('allergens'),
        ]);

        $excluded = $this->excludedAllergens($request);

        $sections = $menu->sections
            ->map(fn (MenuSection $section): array => [
                'name' => $section->name,
                'dishes' => $section->dishes
                    ->map(fn (Dish $dish): array => [
                        'name' => $dish->name,
                        'allergens' => $dish->allergens
                            ->map(fn (DishAllergen $allergen): ?Allergen => Allergen::tryFrom($allergen->allergen_code))
                            ->filter()
                            ->values()
                            ->all(),
                    ])
                    // The filter is a plain comparison on rows already read.
                    ->reject(fn (array $dish): bool => array_any($dish['allergens'], fn (Allergen $allergen): bool => in_array($allergen, $excluded, true)))
                    ->values()
                    ->all(),
            ])
            ->all();

        return response()->view('menus.public', [
            'menu' => $menu,
            'sections' => $sections,
            'allergens' => Allergen::cases(),
            'excluded' => $excluded,
        ]);
    }

    /**
     * Allergens the diner wants to avoid, from ?sans[]=gluten&sans[]=milk.
     * Unknown codes are ignored.
     *
     * @return list<Allergen>
     */
    private function excludedAllergens(Request $request): array
    {
        $codes = $request->query('sans', []);

        return array_values(array_filter(array_map(
            fn (mixed $code): ?Allergen => is_string($code) ? Allergen::tryFrom($code) : null,
            is_array($codes) ? $codes : [$codes],
        )));
    }
}
