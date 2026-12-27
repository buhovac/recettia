<?php

namespace App\Http\Controllers;

use App\Enums\AiCallOutcome;
use App\Services\Pricing\TierPricing;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class PricingController extends Controller
{
    /**
     * Show the two tiers and how their indicative price is computed. Nothing is
     * sold here: no order, no payment (issue #21).
     */
    public function __invoke(TierPricing $pricing): Response
    {
        return Inertia::render('Pricing', [
            'canRegister' => Features::enabled(Features::registration()),
            'quotaMessage' => AiCallOutcome::QuotaExceeded->userMessage(),
            ...$pricing->toArray(),
        ]);
    }
}
