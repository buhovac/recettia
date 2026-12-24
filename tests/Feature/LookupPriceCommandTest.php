<?php

use App\Ai\Agents\PriceLookupAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\Ingredient;
use Illuminate\Http\Client\Request;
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
 * The search answers; the prices API answers a request on a product in Belgium with the prices,
 * a request on a category (the Belgian products of the category of the ingredient) with the
 * category answer, which is empty unless given, and a request on a product in any country with
 * the other-country answer, which is the Belgian answer unless given.
 *
 * @param  array<string, mixed>  $search
 * @param  array<string, mixed>  $prices
 * @param  array<string, mixed>|null  $categoryPrices
 * @param  array<string, mixed>|null  $anyCountryPrices
 */
function fakeOpenPricesAnswers(array $search, array $prices, ?array $categoryPrices = null, ?array $anyCountryPrices = null): void
{
    Http::fake([
        'search.openfoodfacts.org/*' => Http::response($search),
        'prices.openfoodfacts.org/*' => fn (Request $request) => Http::response(match (true) {
            isset($request['product__categories_tags__contains']) => $categoryPrices ?? ['items' => []],
            isset($request['location__osm_address_country_code']) => $prices,
            default => $anyCountryPrices ?? $prices,
        }),
    ]);
}

/**
 * The French answer, as if the lines had been recorded in another country.
 *
 * @return array<string, mixed>
 */
function pricesRecordedIn(mixed $country): array
{
    $answer = commandFixture('prices_butter_france.json');

    foreach ($answer['items'] as $index => $item) {
        $answer['items'][$index]['location']['osm_address_country_code'] = $country;
    }

    return $answer;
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
        // No Belgian product in the categories: the search was widened.
        ->expectsOutputToContain('Étape : Recherche élargie : aucun produit belge trouvé par catégorie')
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

    // The search and the 3 categories (empty) were asked: no price was read.
    Http::assertSentCount(4);
});

test('prices:lookup says clearly when the product has no Belgian price, and succeeds', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        // The widened stage looked in the other countries too: the message says so.
        ->expectsOutputToContain('Aucun prix relevé en Belgique ni dans un autre pays pour « Beurre doux »')
        ->assertExitCode(0);
});

test('prices:lookup says which Belgian category the product was chosen from', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'), commandFixture('prices_by_category_butter.json'));
    PriceLookupAgent::fake([['product_code' => '5400000000017', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Étape : Produits belges de la catégorie « en:unsalted-butters »')
        ->expectsOutputToContain('Bio Butter (code 5400000000017)')
        ->expectsOutputToContain('2,50 EUR pour 100 g')
        ->doesntExpectOutputToContain('Recherche élargie')
        ->assertExitCode(0);

    PriceLookupAgent::assertPromptedTimes(1);
    expect(AiCallLog::count())->toBe(1);
});

test('prices:lookup says the Belgian products did not fit and the search was widened', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'), commandFixture('prices_by_category_butter.json'));
    PriceLookupAgent::fake([
        ['product_code' => null, 'reason' => 'Rien de belge ne convient.'],
        ['product_code' => '3199242018014', 'reason' => 'Beurre nature, format courant.'],
    ])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Étape : Recherche élargie : aucun produit belge ne convenait (catégorie essayée : « en:unsalted-butters »)')
        ->expectsOutputToContain('Beurre doux (code 3199242018014)')
        ->expectsOutputToContain('2,50 EUR pour 100 g')
        ->doesntExpectOutputToContain('Produits belges de la catégorie')
        ->assertExitCode(0);

    PriceLookupAgent::assertPromptedTimes(2);
    expect(AiCallLog::count())->toBe(2);
});

test('prices:lookup also says it when nothing fits at either stage', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'), commandFixture('prices_by_category_butter.json'));
    PriceLookupAgent::fake([
        ['product_code' => null, 'reason' => 'Rien de belge ne convient.'],
        ['product_code' => null, 'reason' => 'Ce sont des plats préparés.'],
    ])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Aucun des produits trouvés ne correspond à « beurre »')
        ->expectsOutputToContain('Ce sont des plats préparés.')
        ->expectsOutputToContain('Étape : Recherche élargie : aucun produit belge ne convenait (catégorie essayée : « en:unsalted-butters »)')
        ->assertExitCode(0);
});

test('prices:lookup prints no stage line when the model was not consulted', function () {
    fakeOpenPricesAnswers(commandFixture('empty_search.json'), commandFixture('empty_prices.json'));
    PriceLookupAgent::fake()->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'ingrédient introuvable'])
        ->doesntExpectOutputToContain('Étape :')
        ->assertExitCode(0);
});

test('prices:lookup prints no stage line when the model failed, and does not widen the search', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'), commandFixture('prices_by_category_butter.json'));
    PriceLookupAgent::fake(fn () => throw RateLimitedException::forProvider('openrouter', 429))->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->doesntExpectOutputToContain('Étape :')
        ->assertExitCode(1);

    PriceLookupAgent::assertPromptedTimes(1);
});

test('prices:lookup shows the country of a Belgian price, with no warning', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('prices_butter.json'));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        // The line "Pays ... Belgique": each expectation takes one output line, so the name alone is checked.
        ->expectsOutputToContain('Belgique')
        ->expectsOutputToContain('Magasin Exemple, Bruxelles')
        ->expectsOutputToContain('2,50 EUR pour 100 g')
        ->doesntExpectOutputToContain('Aucun prix belge pour ce produit')
        ->doesntExpectOutputToContain('(à titre indicatif)')
        ->assertExitCode(0);

    // A Belgian price was found: no price from another country was asked.
    Http::assertNotSent(fn (Request $request) => isset($request['product_code']) && ! isset($request['location__osm_address_country_code']));
});

test('prices:lookup says clearly that a price comes from France when Belgium has none', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'), anyCountryPrices: commandFixture('prices_butter_france.json'));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('Aucun prix belge pour ce produit : prix relevé en France (à titre indicatif).')
        ->expectsOutputToContain('France')
        ->expectsOutputToContain('Magasin Exemple, Lille')
        ->expectsOutputToContain('3,19 EUR pour 250 g')
        ->expectsOutputToContain('20/11/2026')
        // The shop price, VAT included, is still said.
        ->expectsOutputToContain("ce n'est pas un prix de gros")
        ->doesntExpectOutputToContain('Belgique')
        ->assertExitCode(0);

    expect(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);
});

test('prices:lookup names the country in French, with the right preposition', function (string $code, string $name, string $where) {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'), anyCountryPrices: pricesRecordedIn($code));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain("Aucun prix belge pour ce produit : prix relevé {$where} (à titre indicatif).")
        ->expectsOutputToContain($name)
        ->assertExitCode(0);
})->with([
    'France' => ['FR', 'France', 'en France'],
    'Netherlands' => ['NL', 'Pays-Bas', 'aux Pays-Bas'],
    'Germany' => ['DE', 'Allemagne', 'en Allemagne'],
    'Luxembourg' => ['LU', 'Luxembourg', 'au Luxembourg'],
    'Spain' => ['ES', 'Espagne', 'en Espagne'],
    'Italy' => ['IT', 'Italie', 'en Italie'],
    'United Kingdom' => ['GB', 'Royaume-Uni', 'au Royaume-Uni'],
    'Switzerland' => ['CH', 'Suisse', 'en Suisse'],
    'a country with no name here, shown by its code' => ['PT', 'PT', 'dans le pays « PT »'],
    'a lowercase code from the source' => ['fr', 'France', 'en France'],
]);

test('prices:lookup says it when the country of a price from elsewhere is not known', function () {
    fakeOpenPricesAnswers(commandFixture('search_butter.json'), commandFixture('empty_prices.json'), anyCountryPrices: pricesRecordedIn('FRA'));
    PriceLookupAgent::fake([['product_code' => '3199242018014', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre'])
        ->expectsOutputToContain('inconnu')
        ->expectsOutputToContain('Aucun prix belge pour ce produit : prix relevé dans un pays non indiqué (à titre indicatif).')
        ->assertExitCode(0);
});

test('prices:lookup --sample uses made-up data, says so, and touches no network', function () {
    PriceLookupAgent::fake([['product_code' => '0000000000001', 'reason' => 'Beurre nature.']])->preventStrayPrompts();

    $this->artisan('prices:lookup', ['ingredient' => 'beurre', '--sample' => true])
        ->expectsOutputToContain("DONNÉES D'EXEMPLE : ce ne sont pas de vrais prix")
        ->expectsOutputToContain('Beurre doux (exemple)')
        ->expectsOutputToContain("DONNÉES D'EXEMPLE, pas de vrais prix")
        ->expectsOutputToContain('2,49 EUR pour 250 g')
        ->expectsOutputToContain('Étape : Produits belges de la catégorie « en:butters »')
        // The sample prices are Belgian ones: no warning about another country.
        ->expectsOutputToContain('Belgique')
        ->doesntExpectOutputToContain('Aucun prix belge pour ce produit')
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

    // The search and the 3 categories (empty) were asked: the invented code never reached the prices API for a product.
    Http::assertSentCount(4);
    Http::assertNotSent(fn (Request $request) => isset($request['product_code']));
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
