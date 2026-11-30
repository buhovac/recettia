<?php

namespace App\Http\Controllers;

use App\Enums\Allergen;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class WelcomeController extends Controller
{
    /**
     * Allergens of the demo dish (shrimp risotto): fixed example, no model call.
     */
    private const DEMO_ALLERGENS = [Allergen::Crustaceans, Allergen::Milk, Allergen::Celery];

    /**
     * Show the public landing page.
     */
    public function __invoke(): Response
    {
        return Inertia::render('Welcome', [
            'canRegister' => Features::enabled(Features::registration()),
            'demoAllergens' => array_map(
                fn (Allergen $allergen): string => $allergen->label(),
                self::DEMO_ALLERGENS,
            ),
        ]);
    }
}
