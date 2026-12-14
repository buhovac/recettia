<?php

namespace App\Http\Controllers;

use App\Actions\SaveDraftDish;
use App\Models\User;
use App\Services\RecipeAnalysis\ValidatedRecipe;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DraftDishController extends Controller
{
    /**
     * Save the last successful analysis as a draft dish.
     *
     * The request carries no recipe: the server reads the one it validated and
     * kept in the session. Once saved, it leaves the session, so a
     * second click cannot create the same draft twice.
     */
    public function store(Request $request, #[CurrentUser] User $user, SaveDraftDish $saveDraft): RedirectResponse
    {
        $pending = $request->session()->get(RecipeAnalysisController::PENDING_DRAFT);

        if (! is_array($pending)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Aucune analyse à enregistrer. Lancez d\'abord une analyse.']);

            return to_route('recipes.analyze');
        }

        $dish = $saveDraft->handle($user, ValidatedRecipe::fromArray($pending['recipe']), $pending['recipe_text']);

        // Forgotten only once saved: if the save fails, the chef can try again.
        $request->session()->forget(RecipeAnalysisController::PENDING_DRAFT);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Brouillon « {$dish->name} » enregistré dans Mes recettes."]);

        return to_route('recipes.index');
    }
}
