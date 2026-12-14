<?php

namespace App\Http\Controllers;

use App\Http\Requests\AnalyzeRecipeRequest;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\RecipeAnalysis\RecipeAnalyzer;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RecipeAnalysisController extends Controller
{
    /**
     * Session key of the last successful analysis, kept until the chef saves it
     * as a draft or the session expires. Nothing reaches the database before
     * the chef clicks "Save as draft" (BR12).
     */
    public const PENDING_DRAFT = 'pending_draft';

    /**
     * Show the recipe analysis page, with the last result if any.
     */
    public function create(Request $request, #[CurrentUser] User $user, AiQuota $quota): Response
    {
        return Inertia::render('recipes/Analyze', [
            'analysis' => $request->session()->get('analysis'),
            'canSaveDraft' => $request->session()->has(self::PENDING_DRAFT),
            'maxLength' => AnalyzeRecipeRequest::MAX_LENGTH,
            'quota' => $quota->summaryFor($user),
        ]);
    }

    /**
     * Send the recipe to the model and come back to the page with the result.
     */
    public function store(AnalyzeRecipeRequest $request, RecipeAnalyzer $analyzer): RedirectResponse
    {
        $recipeText = $request->string('recipe_text')->toString();
        $result = $analyzer->analyze($recipeText, $request->user());

        // The draft is rebuilt from the session, never from the browser: the
        // chef can only save what the server validated.
        if ($result->succeeded() && $result->recipe !== null) {
            $request->session()->put(self::PENDING_DRAFT, [
                'recipe_text' => $recipeText,
                'recipe' => $result->recipe->toArray(),
            ]);
        } else {
            // A failed analysis must not leave an older recipe ready to save.
            $request->session()->forget(self::PENDING_DRAFT);
        }

        return to_route('recipes.analyze')->with('analysis', $result->toArray());
    }
}
