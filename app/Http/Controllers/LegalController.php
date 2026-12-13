<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LegalController extends Controller
{
    /**
     * Show the public legal page: legal notice, privacy and AI transparency.
     *
     * The provider and model come from the config the analysis really uses,
     * so the page cannot name another model than the one that is called.
     */
    public function __invoke(): Response
    {
        return Inertia::render('Legal', [
            'aiProvider' => (string) config('ai.default'),
            'aiModel' => (string) config('ai.providers.openrouter.models.text.default'),
        ]);
    }
}
