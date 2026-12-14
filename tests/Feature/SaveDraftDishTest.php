<?php

use App\Actions\SaveDraftDish;
use App\Ai\Agents\RecipeAnalysisAgent;
use App\Enums\DishStatus;
use App\Http\Controllers\RecipeAnalysisController;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use App\Models\User;
use App\Services\RecipeAnalysis\ValidatedRecipe;
use Illuminate\Database\QueryException;

const DRAFT_RECIPE_TEXT = 'Risotto crémeux pour 4 : 320 g de riz arborio, 10 cl de crème fraîche, 400 g de crevettes.';

function draftModelAnswer(): array
{
    return [
        'schema_version' => 1,
        'dish' => ['name' => 'Risotto crémeux', 'portions' => 4],
        'ingredients' => [
            ['name' => 'riz arborio', 'quantity' => 320, 'unit' => 'g', 'note' => null],
            ['name' => 'crème fraîche', 'quantity' => 10, 'unit' => 'cl', 'note' => null],
            ['name' => 'crevettes', 'quantity' => 400, 'unit' => 'g', 'note' => null],
        ],
        'allergens' => [
            ['code' => 'milk', 'source_ingredients' => ['crème fraîche']],
            ['code' => 'crustaceans', 'source_ingredients' => ['crevettes']],
        ],
    ];
}

function priceListItem(User $user, string $name): Ingredient
{
    return $user->ingredients()->create(['name' => $name, 'unit' => 'kg', 'purchase_quantity' => 1, 'price' => 4.5]);
}

/** Runs a successful analysis, so the session holds a recipe ready to save. */
function analyseRecipeAs(User $user): void
{
    RecipeAnalysisAgent::fake([draftModelAnswer()])->preventStrayPrompts();

    test()->actingAs($user)->post(route('recipes.analyze.store'), ['recipe_text' => DRAFT_RECIPE_TEXT]);
}

test('guests can neither save a draft nor see my recipes', function () {
    $this->post(route('recipes.drafts.store'))->assertRedirect(route('login'));
    $this->get(route('recipes.index'))->assertRedirect(route('login'));
});

test('a successful analysis can be saved, nothing is stored before the click', function () {
    $user = User::factory()->create();

    analyseRecipeAs($user);

    // BR12: the analysis alone stores no dish.
    expect(Dish::count())->toBe(0)
        ->and(session(RecipeAnalysisController::PENDING_DRAFT))->not->toBeNull();

    $this->get(route('recipes.analyze'))
        ->assertInertia(fn ($page) => $page->where('canSaveDraft', true));
});

test('saving stores a draft dish with its lines, allergens and recipe text', function () {
    $user = User::factory()->create();
    analyseRecipeAs($user);

    $this->post(route('recipes.drafts.store'))->assertRedirect(route('recipes.index'));

    $dish = Dish::sole();
    expect($dish->user_id)->toBe($user->id)
        ->and($dish->name)->toBe('Risotto crémeux')
        ->and($dish->portions)->toBe(4)
        ->and($dish->status)->toBe(DishStatus::Draft)
        ->and($dish->ai_generated)->toBeTrue()
        ->and($dish->recipe_text)->toBe(DRAFT_RECIPE_TEXT)
        ->and($dish->allergens_confirmed_at)->toBeNull()
        ->and($dish->recipeItems)->toHaveCount(3)
        ->and($dish->allergens->pluck('allergen_code')->all())->toEqualCanonicalizing(['milk', 'crustaceans'])
        ->and($dish->allergens->firstWhere('allergen_code', 'milk')->source_ingredients)->toBe(['crème fraîche']);

    // Units are stored as the validator normalised them: 10 cl became 100 ml.
    $cream = $dish->recipeItems->firstWhere('raw_name', 'crème fraîche');
    expect($cream->quantity)->toBe('100.000')->and($cream->unit)->toBe('ml');

    expect(session()->has(RecipeAnalysisController::PENDING_DRAFT))->toBeFalse();
});

test('ingredients are matched by exact name, case ignored, in the chef\'s own price list only', function () {
    $user = User::factory()->create();
    $rice = priceListItem($user, 'Riz Arborio');
    $cream = priceListItem($user, ' CRÈME FRAÎCHE ');
    // Same name, but another chef's price list: never used.
    priceListItem(User::factory()->create(), 'crevettes');

    analyseRecipeAs($user);
    $this->post(route('recipes.drafts.store'));

    $items = RecipeItem::all()->keyBy('raw_name');
    expect($items['riz arborio']->ingredient_id)->toBe($rice->id)
        ->and($items['riz arborio']->needs_price)->toBeFalse()
        ->and($items['crème fraîche']->ingredient_id)->toBe($cream->id)
        ->and($items['crème fraîche']->needs_price)->toBeFalse()
        // BR07: unknown, so flagged, never guessed.
        ->and($items['crevettes']->ingredient_id)->toBeNull()
        ->and($items['crevettes']->needs_price)->toBeTrue();
});

test('a name that only looks alike is not matched', function () {
    $user = User::factory()->create();
    priceListItem($user, 'riz');

    analyseRecipeAs($user);
    $this->post(route('recipes.drafts.store'));

    expect(RecipeItem::firstWhere('raw_name', 'riz arborio')->needs_price)->toBeTrue();
});

test('a second click does not save the same draft twice', function () {
    $user = User::factory()->create();
    analyseRecipeAs($user);

    $this->post(route('recipes.drafts.store'));
    $this->post(route('recipes.drafts.store'))->assertRedirect(route('recipes.analyze'));

    expect(Dish::count())->toBe(1);
});

test('without a successful analysis there is nothing to save', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('recipes.drafts.store'))
        ->assertRedirect(route('recipes.analyze'));

    expect(Dish::count())->toBe(0);
});

test('a failed analysis leaves no older recipe ready to save', function () {
    $user = User::factory()->create();
    analyseRecipeAs($user);

    RecipeAnalysisAgent::fake([['schema_version' => 1, 'dish' => ['name' => 'x'], 'ingredients' => [], 'allergens' => []]])
        ->preventStrayPrompts();
    $this->post(route('recipes.analyze.store'), ['recipe_text' => DRAFT_RECIPE_TEXT]);

    expect(session()->has(RecipeAnalysisController::PENDING_DRAFT))->toBeFalse();
    $this->post(route('recipes.drafts.store'));
    expect(Dish::count())->toBe(0);
});

test('the draft is saved in one transaction: a failure leaves nothing behind', function () {
    $user = User::factory()->create();
    $allergen = ['code' => 'milk', 'label' => 'Lait', 'source_ingredients' => ['beurre']];
    // The same allergen twice breaks the unique index on the last insert.
    $recipe = new ValidatedRecipe('Beurre blanc', 2, [
        ['name' => 'beurre', 'quantity' => 100.0, 'unit' => 'g', 'note' => null],
    ], [$allergen, $allergen], []);

    expect(fn () => app(SaveDraftDish::class)->handle($user, $recipe, 'Beurre blanc'))
        ->toThrow(QueryException::class);

    expect(Dish::count())->toBe(0)->and(RecipeItem::count())->toBe(0);
});

test('my recipes lists only the chef\'s own dishes', function () {
    $user = User::factory()->create();
    analyseRecipeAs($user);
    $this->post(route('recipes.drafts.store'));
    User::factory()->create()->dishes()->create(['name' => 'Plat d\'un autre chef']);

    $this->actingAs($user)
        ->get(route('recipes.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('recipes/Index')
            ->has('dishes', 1)
            ->where('dishes.0.name', 'Risotto crémeux')
            ->where('dishes.0.status', 'draft')
            ->where('dishes.0.lines_count', 3)
            ->where('dishes.0.missing_prices_count', 3)
            ->where('dishes.0.allergens_count', 2));
});
