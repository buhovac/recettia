<?php

namespace App\Http\Controllers;

use App\Services\Pricing\TierPricing;
use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    /**
     * Show the public legal page: legal notice, privacy and AI transparency.
     *
     * The provider and model come from the config the analysis really uses,
     * so the page cannot name another model than the one that is called. The
     * quotas are those of /tarifs, the session length the one Laravel applies.
     */
    public function __invoke(TierPricing $pricing): Response
    {
        return Inertia::render('Legal', [
            'aiProvider' => (string) config('ai.default'),
            'aiModel' => (string) config('ai.providers.openrouter.models.text.default'),
            'tiers' => array_map(
                fn (array $tier): array => ['label' => $tier['label'], 'quota' => $tier['quota']],
                $pricing->toArray()['tiers'],
            ),
            'sessionMinutes' => (int) config('session.lifetime'),
        ]);
    }
}
