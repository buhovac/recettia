<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AiProviderMode;
use App\Enums\FakeAiScenario;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAiProviderRequest;
use App\Services\AiProvider\AiProviderSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class AiProviderController extends Controller
{
    /**
     * Show the provider used by the recipe analysis, real or simulated.
     */
    public function edit(AiProviderSettings $settings): Response
    {
        return Inertia::render('admin/AiProvider', [
            'mode' => $settings->mode()->value,
            'scenario' => $settings->scenario()->value,
            'stored' => $settings->isStored(),
            'modes' => array_map(fn (AiProviderMode $mode): array => [
                'value' => $mode->value,
                'label' => $mode->label(),
            ], AiProviderMode::cases()),
            'scenarios' => array_map(fn (FakeAiScenario $scenario): array => [
                'value' => $scenario->value,
                'label' => $scenario->label(),
                'description' => $scenario->description(),
            ], FakeAiScenario::cases()),
        ]);
    }

    /**
     * Save the choice. Takes effect on the next analysis, no deploy needed.
     */
    public function update(UpdateAiProviderRequest $request, AiProviderSettings $settings): RedirectResponse
    {
        $old = ['mode' => $settings->mode()->value, 'scenario' => $settings->scenario()->value];

        $mode = $request->enum('mode', AiProviderMode::class) ?? AiProviderMode::Real;
        $scenario = $request->enum('scenario', FakeAiScenario::class) ?? FakeAiScenario::Success;

        $settings->save($mode, $scenario);

        Log::info('AI provider setting changed', [
            'admin_id' => $request->user()?->id,
            'old' => $old,
            'new' => ['mode' => $mode->value, 'scenario' => $scenario->value],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $mode === AiProviderMode::Fake
            ? 'Mode simulé enregistré : '.$scenario->label().'.'
            : 'Mode réel enregistré.']);

        return to_route('admin.ai-provider');
    }
}
