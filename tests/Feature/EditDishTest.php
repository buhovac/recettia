<?php

use App\Enums\DishStatus;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\User;

/** A draft with two lines and one allergen, as an analysis leaves it. */
function dishToEdit(User $user, DishStatus $status = DishStatus::Draft): Dish
{
    $dish = $user->dishes()->create([
        'name' => 'Risotto',
        'recipe_text' => 'Risotto pour 4',
        'portions' => 4,
        'status' => $status,
        'ai_generated' => true,
        'allergens_confirmed_at' => $status === DishStatus::Validated ? now() : null,
    ]);
    $dish->recipeItems()->create(['raw_name' => 'riz', 'quantity' => 320, 'unit' => 'g', 'needs_price' => true]);
    $dish->recipeItems()->create(['raw_name' => 'crème', 'quantity' => 100, 'unit' => 'ml', 'needs_price' => true]);
    $dish->allergens()->create(['allergen_code' => 'milk', 'source_ingredients' => ['crème']]);

    return $dish;
}

/** What the page sends when the chef changes nothing. */
function dishPayload(Dish $dish): array
{
    return [
        'name' => $dish->name,
        'portions' => $dish->portions,
        'lines' => $dish->recipeItems()->orderBy('id')->get()->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->raw_name,
            'quantity' => $item->quantity,
            'unit' => $item->unit,
            'waste_pct' => $item->waste_pct,
        ])->all(),
        'allergens' => $dish->allergens()->pluck('allergen_code')->all(),
    ];
}

function priceFor(User $user, string $name): Ingredient
{
    return $user->ingredients()->create(['name' => $name, 'unit' => 'kg', 'purchase_quantity' => 1, 'price' => 4.5]);
}

test('guests are sent to the login page', function () {
    $dish = dishToEdit(User::factory()->create());

    $this->get(route('recipes.edit', $dish))->assertRedirect(route('login'));
    $this->put(route('recipes.update', $dish))->assertRedirect(route('login'));
});

test('a chef can neither open nor change the dish of another chef', function () {
    $dish = dishToEdit(User::factory()->create());
    $payload = [...dishPayload($dish), 'name' => 'Volé'];

    $this->actingAs(User::factory()->create());

    $this->get(route('recipes.edit', $dish))->assertForbidden();
    $this->put(route('recipes.update', $dish), $payload)->assertForbidden();
    expect($dish->refresh()->name)->toBe('Risotto');
});

test('the page shows the dish, its lines and the 14 allergens', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user);

    $this->actingAs($user)->get(route('recipes.edit', $dish))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('recipes/Edit')
            ->where('dish.name', 'Risotto')
            ->has('dish.lines', 2)
            ->where('dish.lines.0.quantity', '320')
            ->where('dish.lines.0.waste_pct', '0')
            ->where('dish.allergens.0.code', 'milk')
            ->has('allergenOptions', 14));
});

test('the chef changes, adds and removes lines in one save', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user);
    $payload = dishPayload($dish);
    $riceId = $payload['lines'][0]['id'];

    $payload['name'] = 'Risotto aux champignons';
    $payload['portions'] = null;
    $payload['lines'][0]['quantity'] = '0.35';
    $payload['lines'][0]['unit'] = 'kg';
    $payload['lines'][0]['waste_pct'] = '2.5';
    $payload['lines'][1] = ['id' => null, 'name' => 'champignons', 'quantity' => '200', 'unit' => 'g', 'waste_pct' => '10'];

    $this->actingAs($user)->put(route('recipes.update', $dish), $payload)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('recipes.index'));

    $dish->refresh();
    $lines = $dish->recipeItems()->orderBy('id')->get();
    expect($dish->name)->toBe('Risotto aux champignons')
        ->and($dish->portions)->toBeNull()
        ->and($lines->pluck('raw_name')->all())->toBe(['riz', 'champignons'])
        // The kept line is the same row, not a copy.
        ->and($lines[0]->id)->toBe($riceId)
        ->and($lines[0]->quantity)->toBe('0.350')
        ->and($lines[0]->unit)->toBe('kg')
        ->and($lines[0]->waste_pct)->toBe('2.50');
});

test('allergens can be added and removed, a kept one keeps its sources', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user);
    $this->actingAs($user);

    $this->put(route('recipes.update', $dish), [...dishPayload($dish), 'allergens' => ['milk', 'celery']])
        ->assertSessionHasNoErrors();

    $allergens = $dish->allergens()->get()->keyBy('allergen_code');
    expect($allergens)->toHaveCount(2)
        ->and($allergens['milk']->source_ingredients)->toBe(['crème'])
        ->and($allergens['celery']->source_ingredients)->toBe([]);

    $this->put(route('recipes.update', $dish), [...dishPayload($dish), 'allergens' => []])
        ->assertSessionHasNoErrors();
    expect($dish->allergens()->count())->toBe(0);
});

test('a save links a line to a price added since, in the chef\'s own list only', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user);
    $rice = priceFor($user, 'Riz');
    priceFor(User::factory()->create(), 'crème');

    $this->actingAs($user)->put(route('recipes.update', $dish), dishPayload($dish))->assertSessionHasNoErrors();

    [$first, $second] = $dish->recipeItems()->orderBy('id')->get();
    expect($first->ingredient_id)->toBe($rice->id)
        ->and($first->needs_price)->toBeFalse()
        ->and($second->ingredient_id)->toBeNull()
        ->and($second->needs_price)->toBeTrue();
});

test('a link to a price with another name is kept, and dropped when the line is renamed', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user);
    $arborio = priceFor($user, 'Riz arborio 1 kg');
    $line = $dish->recipeItems()->orderBy('id')->first();
    $line->update(['ingredient_id' => $arborio->id, 'needs_price' => false]);
    $payload = dishPayload($dish);
    $this->actingAs($user);

    $this->put(route('recipes.update', $dish), $payload)->assertSessionHasNoErrors();
    expect($line->refresh()->ingredient_id)->toBe($arborio->id);

    $payload['lines'][0]['name'] = 'quinoa';
    $this->put(route('recipes.update', $dish), $payload)->assertSessionHasNoErrors();
    expect($line->refresh()->ingredient_id)->toBeNull()->and($line->needs_price)->toBeTrue();
});

test('a validated dish goes back to draft when its ingredients or allergens change (BR04)', function (Closure $change) {
    $user = User::factory()->create();
    $dish = dishToEdit($user, DishStatus::Validated);

    $this->actingAs($user)->put(route('recipes.update', $dish), $change(dishPayload($dish)))->assertSessionHasNoErrors();

    $dish->refresh();
    expect($dish->status)->toBe(DishStatus::Draft)->and($dish->allergens_confirmed_at)->toBeNull();
})->with([
    'renamed line' => [fn (array $data) => array_replace_recursive($data, ['lines' => [1 => ['name' => 'lait de coco']]])],
    'removed line' => [fn (array $data) => [...$data, 'lines' => [$data['lines'][0]]]],
    'added line' => [fn (array $data) => [...$data, 'lines' => [...$data['lines'], ['id' => null, 'name' => 'noix', 'quantity' => 5, 'unit' => 'g', 'waste_pct' => 0]]]],
    'removed allergen' => [fn (array $data) => [...$data, 'allergens' => []]],
]);

test('a validated dish stays validated when only its name, portions or quantities change', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user, DishStatus::Validated);
    $payload = [...dishPayload($dish), 'name' => 'Risotto maison', 'portions' => 6];
    $payload['lines'][0]['quantity'] = 480;

    $this->actingAs($user)->put(route('recipes.update', $dish), $payload)->assertSessionHasNoErrors();

    $dish->refresh();
    expect($dish->status)->toBe(DishStatus::Validated)->and($dish->allergens_confirmed_at)->not->toBeNull();
});

test('a wrong value is refused and nothing is saved', function (string $field, mixed $value) {
    $user = User::factory()->create();
    $dish = dishToEdit($user);
    $payload = [...dishPayload($dish), 'name' => 'Autre nom'];
    data_set($payload, $field, $value);

    $this->actingAs($user)->put(route('recipes.update', $dish), $payload)->assertSessionHasErrors($field);

    expect($dish->refresh()->name)->toBe('Risotto')->and($dish->recipeItems()->count())->toBe(2);
})->with([
    ['name', ''],
    ['portions', 0],
    ['lines', []],
    ['lines.0.name', ' '],
    ['lines.0.quantity', 0],
    ['lines.0.quantity', 'beaucoup'],
    ['lines.0.unit', 'poignée'],
    ['lines.0.waste_pct', 100],
    ['allergens.0', 'kiwi'],
]);

test('a line of another dish is refused', function () {
    $user = User::factory()->create();
    $dish = dishToEdit($user);
    $other = dishToEdit($user);
    $payload = dishPayload($dish);
    $payload['lines'][0]['id'] = $other->recipeItems()->value('id');

    $this->actingAs($user)->put(route('recipes.update', $dish), $payload)
        ->assertSessionHasErrors(['lines.0.id' => 'Cette ligne n\'existe plus : rechargez la page.']);
});
