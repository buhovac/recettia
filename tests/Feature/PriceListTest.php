<?php

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Ai\Agents\RecipeAnalysisAgent;
use App\Enums\PriceSource;
use App\Models\AiCallLog;
use App\Models\Ingredient;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * @param  array<string, mixed>  $attributes
 */
function listedIngredient(User $user, string $name, array $attributes = []): Ingredient
{
    return $user->ingredients()->create([
        'name' => $name,
        'unit' => 'kg',
        'purchase_quantity' => '1',
        'price' => '4.50',
        'price_source' => PriceSource::Manual,
        ...$attributes,
    ]);
}

/**
 * The rows the page receives, as a plain list.
 *
 * @return list<array<string, mixed>>
 */
function listedRowsFor(User $user): array
{
    $rows = [];

    test()->actingAs($user)
        ->get(route('prices.index'))
        ->assertOk()
        ->assertInertia(function ($page) use (&$rows) {
            $rows = $page->toArray()['props']['ingredients'];

            return $page->component('prices/Index');
        });

    return $rows;
}

test('guests are sent to the login page', function () {
    $this->get(route('prices.index'))->assertRedirect(route('login'));
});

test('a logged-in user sees the price list page', function () {
    $user = User::factory()->create();
    listedIngredient($user, 'Beurre doux');

    $this->actingAs($user)
        ->get(route('prices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('prices/Index')
            ->has('ingredients', 1)
            ->where('ingredients.0.name', 'Beurre doux'));
});

test('a user sees only their own ingredients, none of another user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    listedIngredient($user, 'Beurre doux', ['supplier' => 'Grossiste Dupont']);
    listedIngredient($other, 'Truffe noire', ['supplier' => 'Maison Secrète']);

    $this->actingAs($user)
        ->get(route('prices.index'))
        ->assertInertia(fn ($page) => $page
            ->has('ingredients', 1)
            ->where('ingredients.0.name', 'Beurre doux'));

    // Nothing of the other chef is in the whole page, not only in the list.
    $content = json_encode(listedRowsFor($user), JSON_UNESCAPED_UNICODE);
    expect($content)->not->toContain('Truffe')->not->toContain('Secrète');

    // And the other way round: each chef gets their own.
    expect(array_column(listedRowsFor($other), 'name'))->toBe(['Truffe noire']);
});

test('a row has the shape the page needs', function () {
    $user = User::factory()->create();
    $ingredient = listedIngredient($user, 'Beurre doux', [
        'unit' => 'g',
        'purchase_quantity' => '250',
        'price' => '2.1',
        'price_source' => PriceSource::Invoice,
        'price_observed_at' => '2026-12-10 00:00:00',
        'supplier' => 'Grossiste Dupont',
    ]);

    expect(listedRowsFor($user))->toBe([[
        'id' => $ingredient->id,
        'name' => 'Beurre doux',
        'price' => '2.10',
        'purchase_quantity' => '250',
        'unit' => 'g',
        'supplier' => 'Grossiste Dupont',
        'price_source' => 'invoice',
        'price_source_label' => 'Facture fournisseur',
        'price_observed_on' => '10 décembre 2026',
    ]]);
});

test('a row with no supplier and no date has them as null', function () {
    $user = User::factory()->create();
    listedIngredient($user, 'Sel fin', ['unit' => 'piece', 'price_source' => PriceSource::Manual]);

    $row = listedRowsFor($user)[0];

    expect($row['supplier'])->toBeNull()
        ->and($row['price_observed_on'])->toBeNull()
        ->and($row['unit'])->toBe('piece')
        ->and($row['price_source'])->toBe('manual')
        ->and($row['price_source_label'])->toBe('Saisi à la main');
});

test('every price source has its French label', function (PriceSource $source, string $label) {
    $user = User::factory()->create();
    listedIngredient($user, 'Farine T55', ['price_source' => $source]);

    $row = listedRowsFor($user)[0];

    expect($row['price_source'])->toBe($source->value)
        ->and($row['price_source_label'])->toBe($label);
})->with([
    'manual' => [PriceSource::Manual, 'Saisi à la main'],
    'invoice' => [PriceSource::Invoice, 'Facture fournisseur'],
    'open prices' => [PriceSource::OpenPrices, 'Open Prices'],
    'website' => [PriceSource::Website, "Site d'un magasin"],
]);

test('the pack size has no useless zeros and the price keeps two decimals', function (string $stored, string $expected) {
    $user = User::factory()->create();
    listedIngredient($user, 'Farine T55', ['purchase_quantity' => $stored, 'price' => '3']);

    $row = listedRowsFor($user)[0];

    expect($row['purchase_quantity'])->toBe($expected)
        ->and($row['price'])->toBe('3.00');
})->with([
    'whole number' => ['250', '250'],
    'one decimal' => ['0.5', '0.5'],
    'trailing zeros' => ['250.000', '250'],
    'a thousand' => ['1000', '1000'],
    'ten and a tenth' => ['10.100', '10.1'],
    'three decimals' => ['12.345', '12.345'],
    'smallest' => ['0.001', '0.001'],
    'largest the column holds' => ['9999999.999', '9999999.999'],
]);

test('the date is written in French', function (string $observedAt, string $expected) {
    $user = User::factory()->create();
    listedIngredient($user, 'Farine T55', ['price_observed_at' => $observedAt]);

    expect(listedRowsFor($user)[0]['price_observed_on'])->toBe($expected);
})->with([
    'first of the month' => ['2026-02-01 00:00:00', '1 février 2026'],
    'accent in the month' => ['2026-08-15 00:00:00', '15 août 2026'],
    'end of the year' => ['2026-12-31 00:00:00', '31 décembre 2026'],
]);

test('an empty price list gives an empty list, not an error', function () {
    $other = User::factory()->create();
    listedIngredient($other, 'Beurre doux');

    $this->actingAs(User::factory()->create())
        ->get(route('prices.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('prices/Index')
            ->has('ingredients', 0));
});

test('the ingredients come sorted by name', function () {
    $user = User::factory()->create();
    foreach (['Farine T55', 'Beurre doux', 'Crème fraîche', 'Ail'] as $name) {
        listedIngredient($user, $name);
    }

    expect(array_column(listedRowsFor($user), 'name'))->toBe(['Ail', 'Beurre doux', 'Crème fraîche', 'Farine T55']);
});

test('two ingredients with the same name both appear, oldest first', function () {
    $user = User::factory()->create();
    $first = listedIngredient($user, 'Beurre doux', ['price' => '2.19']);
    $second = listedIngredient($user, 'Beurre doux', ['price' => '2.30']);

    expect(array_column(listedRowsFor($user), 'id'))->toBe([$first->id, $second->id]);
});

test('a long list is sent whole, with a single query for the list', function () {
    $user = User::factory()->create();
    foreach (range(1, 300) as $i) {
        listedIngredient($user, sprintf('Produit %03d', $i));
    }

    $this->actingAs($user);
    DB::enableQueryLog();
    $this->get(route('prices.index'))
        ->assertInertia(fn ($page) => $page->has('ingredients', 300));

    $ingredientQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'ingredients'));
    expect($ingredientQueries)->toHaveCount(1);
});

test('visiting the list calls no model and writes nothing', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    RecipeAnalysisAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create();
    $ingredient = listedIngredient($user, 'Beurre doux');
    $before = $ingredient->fresh()->getAttributes();

    $this->actingAs($user)->get(route('prices.index'))->assertOk();

    InvoiceExtractionAgent::assertNeverPrompted();
    RecipeAnalysisAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0)
        ->and(Ingredient::count())->toBe(1)
        ->and($ingredient->fresh()->getAttributes())->toBe($before);
});

test('saving prices from the invoice screen ends on the list, with the confirmation message', function () {
    $user = User::factory()->create();
    listedIngredient($user, 'Beurre doux', ['price' => '4.50']);

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.prices.store'), [
            'supplier' => 'Grossiste Dupont',
            'invoice_date' => '2026-12-10',
            'lines' => [
                ['name' => 'Beurre doux', 'pack_quantity' => '250', 'unit' => 'g', 'unit_price' => '2.19'],
                ['name' => 'Farine T55', 'pack_quantity' => '1', 'unit' => 'kg', 'unit_price' => '1.05'],
            ],
        ])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('prices/Index')
            ->has('ingredients', 2)
            ->where('ingredients.0.name', 'Beurre doux')
            ->where('ingredients.0.price', '2.19')
            ->where('ingredients.0.purchase_quantity', '250')
            ->where('ingredients.0.unit', 'g')
            ->where('ingredients.0.supplier', 'Grossiste Dupont')
            ->where('ingredients.0.price_source_label', 'Facture fournisseur')
            ->where('ingredients.0.price_observed_on', '10 décembre 2026')
            ->where('ingredients.1.name', 'Farine T55')
            // The followed redirect has already used up the session flash: the page itself carries it.
            ->hasFlash('toast.type', 'success')
            ->hasFlash('toast.message', '2 prix enregistrés dans votre liste (1 mis à jour, 1 créé).'));
});

test('a refused save does not leave the invoice screen', function () {
    $this->actingAs(User::factory()->create())
        ->from(route('invoices.analyze'))
        ->post(route('invoices.prices.store'), ['lines' => []])
        ->assertRedirect(route('invoices.analyze'))
        ->assertSessionHasErrors('lines');

    expect(Ingredient::count())->toBe(0);
});
