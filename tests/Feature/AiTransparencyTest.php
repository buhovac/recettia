<?php

use App\Ai\Agents\RecipeAnalysisAgent;
use App\Models\User;

/*
 * The result block is rendered by Vue in the browser. The server side of the
 * promise is the successful analysis sent to the page; the label and the
 * data attribute are checked in the page source, on the block that only
 * appears when that recipe exists.
 */

test('a successful analysis reaches the page that labels it as AI output', function () {
    RecipeAnalysisAgent::fake([[
        'schema_version' => 1,
        'dish' => ['name' => 'Risotto aux crevettes', 'portions' => 4],
        'ingredients' => [
            ['name' => 'riz arborio', 'quantity' => 320, 'unit' => 'g', 'note' => null],
        ],
        'allergens' => [],
    ]])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('recipes.analyze.store'), [
            'recipe_text' => 'Risotto pour 4 personnes : 320 g de riz arborio.',
        ])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('recipes/Analyze')
            ->where('analysis.outcome', 'success')
            ->where('analysis.recipe.dish_name', 'Risotto aux crevettes'));

    $source = file_get_contents(resource_path('js/pages/recipes/Analyze.vue'));

    expect($source)->toMatch('/v-if="recipe"\s+class="[^"]*"\s+data-ai-generated="true"/')
        ->and($source)->toContain('Généré par IA')
        ->and($source)->toContain('#transparence-ia')
        ->and($source)->toContain('Vérifiez toujours les allergènes');
});
