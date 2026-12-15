<?php

use App\Ai\Agents\PriceLookupAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\Ingredient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\RateLimitedException;

/*
 * No real model call and no real network call: the agent is faked, requests are
 * faked, and anything else is refused.
 */

beforeEach(fn () => Http::preventStrayRequests());

/**
 * @return array<string, mixed>
 */
function commandFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/price_lookup/'.$name)), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @param  array<string, mixed>  $search
 * @param  array<string, mixed>  $prices
 */
function fakeOpenPricesAnswers(array $search, array $prices): void
{
    Http::fake([
        'search.openfoodfacts.org/*' => Http::response($search),
        'prices.openfoodfacts.org/*' => Http::response($prices),
    ]);
}

test('prices:lookup prints the proposal, its source, link, date and credit, and saves nothing', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature, format courant.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Beurre doux (code 3199242018014)')
        ->expectsOutputToContain('Beurre nature, format courant.')
        ->expectsOutputToContain('2,50 EUR pour 100 g')
        // Most specific first: the first matching expectation takes the line.
        ->expectsOutputToContain('Source : Open Prices, licence ODbL')
        ->expectsOutputToContain('Open Prices')
        ->expectsOutputToContain('https://prices.openfoodfacts.org/products/3199242018014')
        ->expectsOutputToContain('01/12/2026')
        ->doesntExpectOutputToContain("DONNÉES D'EXEMPLE")
        ->assertExitCode(0);

    expect(Ingredient::count())->toBe(0)
        // The only row written is the log of the model call.
        ->and(AiCallLog::sole()->feature)->toBe('price_lookup')
        ->and(AiCallLog::sole()->user_id)->toBeNull();
});

test('prices:lookup says clearly when no product is found, and succeeds', function () {
    fakeOpenPricesAnswers(commandFixture('empty_search.json'), commandFixture('empty_prices.json'));
    PriceLookupAgent::fake()->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'ingrédient introuvable'])
        ->expectsOutputToContain('Aucun produit trouvé pour « ingrédient introuvable »')
        ->assertExitCode(0);

    PriceLookupAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
});

test('prices:lookup says clearly when no candidate fits, and succeeds', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'));
    PriceLookupAgent::fake([['product_code' => null, 'reason' => 'Ce sont des plats préparés.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Aucun des produits trouvés ne correspond à « beurre »')
        ->expectsOutputToContain('Ce sont des plats préparés.')
        ->assertExitCode(0);

    // Only the search was made: no price was read.
    Http::assertSentCount(1);
});

test('prices:lookup says clearly when the product has no Belgian price, and succeeds', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Aucun prix relevé en Belgique pour « Beurre doux »')
        ->assertExitCode(0);
});

test('prices:lookup --sample uses made-up data, says so, and touches no network', function () {
    PriceLookupAgent::fake([['product_code' => '0000000000001', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre', '--sample' => true])
        ->expectsOutputToContain("DONNÉES D'EXEMPLE : ce ne sont pas de vrais prix")
        ->expectsOutputToContain('Beurre doux (exemple)')
        ->expectsOutputToContain("DONNÉES D'EXEMPLE, pas de vrais prix")
        ->expectsOutputToContain('2,49 EUR pour 250 g')
        ->doesntExpectOutputToContain('Source : Open Prices')
        ->assertExitCode(0);

    Http::assertNothingSent();
    expect(Ingredient::count())->toBe(0);
});

test('prices:lookup fails with a clear message when the source is down', function () {
    Http::fake(['*' => Http::response('Gateway Timeout', 504)]);
    PriceLookupAgent::fake()->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('ne répond pas pour le moment')
        ->expectsOutputToContain('HTTP 504')
        ->assertExitCode(1);

    PriceLookupAgent::assertNeverPrompted();
});

test('prices:lookup fails with a clear message when the model is down', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'));
    PriceLookupAgent::fake(fn () => throw RateLimitedException::forProvider('openrouter', 429))->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain("Le service d'IA n'a pas pu répondre (Trop de demandes)")
        ->assertExitCode(1);

    expect(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::RateLimited);
});

test('prices:lookup fails when the model picks a code that was not offered', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'));
    PriceLookupAgent::fake([['product_code' => '9999999999999', 'reason' => 'Invented.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('absent de la liste')
        ->assertExitCode(1);

    // Only the search was made: the invented code never reached the prices API.
    Http::assertSentCount(1);
});

test('prices:lookup refuses an empty or too long name before anything is called', function (string $name) {
    PriceLookupAgent::fake()->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => $name])
        ->expectsOutputToContain("Donnez un nom d'ingrédient")
        ->assertExitCode(1);

    Http::assertNothingSent();
    PriceLookupAgent::assertNeverPrompted();
    expect(DB::table('ai_call_logs')->count())->toBe(0);
})->with([
    'empty' => [''],
    'blank' => ['   '],
    'too long' => [str_repeat('a', 101)],
]);
