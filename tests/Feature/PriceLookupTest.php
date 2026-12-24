<?php

use App\Ai\Agents\PriceLookupAgent;
use App\Enums\AiCallOutcome;
use App\Enums\PriceSource;
use App\Models\AiCallLog;
use App\Services\PriceLookup\OpenPricesSource;
use App\Services\PriceLookup\PriceLookupService;
use App\Services\PriceLookup\PriceLookupSource;
use App\Services\PriceLookup\PriceLookupStage;
use App\Services\PriceLookup\PriceLookupStatus;
use App\Services\PriceLookup\PriceObservation;
use App\Services\PriceLookup\PriceSourceUnavailable;
use App\Services\PriceLookup\ProductCandidate;
use App\Services\PriceLookup\SamplePriceSource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;

/*
 * No real model call and no real network call: the agent is faked and prompts
 * outside the fake are refused, requests are faked and stray ones are refused.
 * The source is a stub that counts what the service asks of it, and answers the
 * Belgian category lists it is given (none by default).
 */

beforeEach(fn () => Http::preventStrayRequests());

const BUTTER_CODE = '3199242018014';

/**
 * @return list<ProductCandidate>
 */
function butterCandidates(): array
{
    return [
        new ProductCandidate(BUTTER_CODE, 'Beurre doux', "Beurrerie d'Échiré", '250 g'),
        new ProductCandidate('0000000000010', "Beurre à l'ail", null, '125 g'),
    ];
}

function butterObservation(): PriceObservation
{
    return new PriceObservation(
        productCode: BUTTER_CODE,
        productName: 'Beurre doux',
        price: '2.49',
        currency: 'EUR',
        packageSize: '250',
        packageUnit: 'g',
        observedOn: CarbonImmutable::parse('2026-12-01'),
        location: 'Magasin Exemple, Bruxelles',
        productUrl: 'https://prices.openfoodfacts.org/products/'.BUTTER_CODE,
        countryCode: 'BE',
    );
}

/**
 * The same product, priced in another country.
 */
function abroadObservation(string $countryCode = 'FR'): PriceObservation
{
    return new PriceObservation(
        productCode: BUTTER_CODE,
        productName: 'Beurre doux',
        price: '3.19',
        currency: 'EUR',
        packageSize: '250',
        packageUnit: 'g',
        observedOn: CarbonImmutable::parse('2026-11-20'),
        location: 'Magasin Exemple, Lille',
        productUrl: 'https://prices.openfoodfacts.org/products/'.BUTTER_CODE,
        countryCode: $countryCode,
    );
}

/**
 * A source that records what it is asked.
 *
 * @param  list<ProductCandidate>  $candidates
 * @param  array<string, list<ProductCandidate>>  $belgian  Belgian products by category tag; an unknown tag has none.
 * @param  ?PriceObservation  $abroad  What latestPrice() answers, when it is asked (no price anywhere by default).
 */
function stubSource(array $candidates, ?PriceObservation $observation = null, ?Throwable $searchFails = null, ?Throwable $priceFails = null, array $belgian = [], ?Throwable $categoryFails = null, ?PriceObservation $abroad = null, ?Throwable $abroadFails = null): object
{
    return new class($candidates, $observation, $searchFails, $priceFails, $belgian, $categoryFails, $abroad, $abroadFails) implements PriceLookupSource
    {
        public int $searches = 0;

        public int $priceReads = 0;

        public ?int $lastLimit = null;

        /** @var list<string> */
        public array $readCodes = [];

        /** @var list<string> The product codes asked to latestPrice(), the price in any country. */
        public array $abroadCodes = [];

        /** @var list<string> */
        public array $categoryQueries = [];

        /** @var list<int> */
        public array $categoryLimits = [];

        /** @var array<string, ?PriceObservation> The price of a product code; a code that is not here gets the default one. */
        public array $pricesByCode = [];

        public function __construct(
            private array $candidates,
            private ?PriceObservation $observation,
            private ?Throwable $searchFails,
            private ?Throwable $priceFails,
            private array $belgian,
            private ?Throwable $categoryFails,
            private ?PriceObservation $abroad,
            private ?Throwable $abroadFails,
        ) {}

        public function findProducts(string $query, int $limit = 10): array
        {
            $this->searches++;
            $this->lastLimit = $limit;

            return $this->searchFails === null ? $this->candidates : throw $this->searchFails;
        }

        public function belgianProductsInCategory(string $categoryTag, int $limit = 10): array
        {
            $this->categoryQueries[] = $categoryTag;
            $this->categoryLimits[] = $limit;

            return $this->categoryFails === null ? ($this->belgian[$categoryTag] ?? []) : throw $this->categoryFails;
        }

        public function latestBelgianPrice(string $productCode): ?PriceObservation
        {
            $this->priceReads++;
            $this->readCodes[] = $productCode;

            if ($this->priceFails !== null) {
                throw $this->priceFails;
            }

            return array_key_exists($productCode, $this->pricesByCode) ? $this->pricesByCode[$productCode] : $this->observation;
        }

        public function latestPrice(string $productCode): ?PriceObservation
        {
            $this->abroadCodes[] = $productCode;

            return $this->abroadFails === null ? $this->abroad : throw $this->abroadFails;
        }
    };
}

/**
 * @return array<string, mixed>
 */
function modelChoice(?string $code, string $reason = 'Beurre nature, format courant.'): array
{
    return ['product_code' => $code, 'reason' => $reason];
}

test('the code reads the price, the model only chooses the product', function () {
    // The model tries to slip a price in: it is ignored, the source's figure wins.
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE) + ['price' => '0.01']])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->message())->toBeNull()
        ->and($result->suggestion->price)->toBe('2.49')
        ->and($result->suggestion->packageSize)->toBe('250')
        ->and($result->suggestion->packageUnit)->toBe('g')
        ->and($result->suggestion->currency)->toBe('EUR')
        ->and($result->suggestion->productName)->toBe('Beurre doux')
        ->and($result->suggestion->productCode)->toBe(BUTTER_CODE)
        ->and($result->suggestion->source)->toBe(PriceSource::OpenPrices)
        ->and($result->suggestion->credit)->toBe('Source : Open Prices, licence ODbL')
        ->and($result->suggestion->productUrl)->toBe('https://prices.openfoodfacts.org/products/'.BUTTER_CODE)
        ->and($result->suggestion->observedOn->toDateString())->toBe('2026-12-01')
        ->and($result->suggestion->reason)->toBe('Beurre nature, format courant.')
        ->and($result->suggestion->isSample)->toBeFalse()
        ->and($source->readCodes)->toBe([BUTTER_CODE]);

    PriceLookupAgent::assertPromptedTimes(1);
    PriceLookupAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, 'Ingredient: "beurre"')
        && str_contains($prompt->prompt, '1. code: "'.BUTTER_CODE.'"')
        && str_contains($prompt->prompt, '2. code: "0000000000010"'));
});

test('the model never sees a price', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();

    app(PriceLookupService::class)->lookup('beurre', stubSource(butterCandidates(), butterObservation()));

    PriceLookupAgent::assertPrompted(fn ($prompt) => ! str_contains($prompt->prompt, '2.49') && ! str_contains($prompt->prompt, 'EUR'));
});

test('a model call writes one price_lookup row, without user and without the text sent', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();

    app(PriceLookupService::class)->lookup('beurre de baratte zzq', stubSource(butterCandidates(), butterObservation()));

    $log = AiCallLog::sole();

    expect($log->feature)->toBe('price_lookup')
        ->and($log->user_id)->toBeNull()
        ->and($log->is_fake)->toBeFalse()
        ->and($log->outcome)->toBe(AiCallOutcome::Success)
        ->and($log->error)->toBeNull();

    $row = (string) json_encode($log->getAttributes());

    expect($row)->not->toContain('zzq')
        ->and($row)->not->toContain('Beurre doux')
        ->and($row)->not->toContain(BUTTER_CODE);
});

test('a code that is not in the list is rejected and no price is read', function (string $badCode) {
    PriceLookupAgent::fake([modelChoice($badCode)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($result->suggestion)->toBeNull()
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::InvalidResponse);
})->with([
    'a code the source never returned' => ['9999999999999'],
    'a candidate code with an extra space' => [BUTTER_CODE.' '],
    'a truncated candidate code' => ['319924201801'],
    'the product name instead of the code' => ['Beurre doux'],
    'an empty code' => [''],
]);

test('an answer with the wrong shape is rejected and logged', function (array $answer) {
    PriceLookupAgent::fake([$answer])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::InvalidResponse);
})->with([
    'empty answer' => [[]],
    'no product_code key' => [['reason' => 'x']],
    'a number as code' => [['product_code' => 3199242018014, 'reason' => 'x']],
    'a list as code' => [['product_code' => [BUTTER_CODE], 'reason' => 'x']],
]);

test('null means no candidate fits, and no price is read', function () {
    PriceLookupAgent::fake([modelChoice(null, 'Ce sont des plats préparés.')])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoMatch)
        ->and($result->reason)->toBe('Ce sont des plats préparés.')
        ->and($result->message())->toContain('Aucun des produits trouvés ne correspond')
        ->and($result->suggestion)->toBeNull()
        ->and($source->priceReads)->toBe(0)
        // The model did answer: the call is logged as a success.
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);
});

test('no product found means no model call at all', function () {
    PriceLookupAgent::fake()->preventStrayPrompts();
    $source = stubSource([]);

    $result = app(PriceLookupService::class)->lookup('ingrédient introuvable', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoProduct)
        ->and($result->message())->toContain('Aucun produit trouvé')
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::count())->toBe(0);

    PriceLookupAgent::assertNeverPrompted();
});

test('a blank ingredient calls nothing', function () {
    PriceLookupAgent::fake()->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup("  \n ", $source);

    expect($result->status)->toBe(PriceLookupStatus::NoProduct)
        ->and($source->searches)->toBe(0)
        ->and(AiCallLog::count())->toBe(0);

    PriceLookupAgent::assertNeverPrompted();
});

test('a chosen product without a Belgian price gives a clear result, not a guess', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), null);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoPrice)
        ->and($result->product->code)->toBe(BUTTER_CODE)
        ->and($result->message())->toContain('Aucun prix relevé en Belgique')
        ->and($result->suggestion)->toBeNull()
        ->and($source->readCodes)->toBe([BUTTER_CODE]);
});

test('an exhausted budget calls nothing and logs a blocked attempt', function () {
    config(['services.openrouter.budget_usd' => 0.10]);
    AiCallLog::factory()->create(['user_id' => null, 'cost_usd' => '0.10000000', 'outcome' => AiCallOutcome::Success]);
    PriceLookupAgent::fake()->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::BudgetExhausted)
        ->and($result->message())->toContain('budget IA')
        ->and($source->searches)->toBe(0)
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::count())->toBe(2);

    $blocked = AiCallLog::query()->latest('id')->first();

    expect($blocked->feature)->toBe('price_lookup')
        ->and($blocked->outcome)->toBe(AiCallOutcome::BudgetExhausted)
        ->and($blocked->user_id)->toBeNull()
        ->and($blocked->tokens_in)->toBe(0)
        ->and($blocked->error)->toContain('Blocked before the model call');

    PriceLookupAgent::assertNeverPrompted();
});

test('provider failures are logged, named, and read no price', function (Throwable $exception, AiCallOutcome $expected) {
    PriceLookupAgent::fake(fn () => throw $exception)->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe($expected)
        ->and($result->message())->toContain($expected === AiCallOutcome::ProviderDown ? 'Service indisponible' : $expected->label())
        ->and($source->priceReads)->toBe(0);

    $log = AiCallLog::sole();

    expect($log->feature)->toBe('price_lookup')
        ->and($log->outcome)->toBe($expected)
        ->and($log->error)->toContain(class_basename($exception));
})->with([
    // Pest calls each closure once, so the test receives the exception itself.
    'timeout' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 28, new ConnectionException('cURL error 28: Operation timed out')),
        AiCallOutcome::Timeout,
    ],
    'connection refused' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 7, new ConnectionException('cURL error 7: Failed to connect')),
        AiCallOutcome::ProviderDown,
    ],
    'credit exhausted' => [
        fn () => InsufficientCreditsException::forProvider('openrouter', 402),
        AiCallOutcome::CreditExhausted,
    ],
    'rate limited' => [
        fn () => RateLimitedException::forProvider('openrouter', 429),
        AiCallOutcome::RateLimited,
    ],
    'provider overloaded' => [
        fn () => ProviderOverloadedException::forProvider('openrouter', 503),
        AiCallOutcome::RateLimited,
    ],
    'anything else' => [
        fn () => new RuntimeException('boom'),
        AiCallOutcome::ProviderDown,
    ],
]);

test('a source that is down when searching fails clearly, with no model call and no row', function () {
    PriceLookupAgent::fake()->preventStrayPrompts();
    $source = stubSource([], null, PriceSourceUnavailable::httpError('Open Food Facts search', 504));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBeNull()
        ->and($result->message())->toContain('ne répond pas')
        ->and($result->detail)->toContain('HTTP 504')
        ->and($result->suggestion)->toBeNull()
        ->and(AiCallLog::count())->toBe(0);

    PriceLookupAgent::assertNeverPrompted();
});

test('a source that is down when reading the price fails clearly, after one logged model call', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), null, null, PriceSourceUnavailable::unreachable('Open Prices'));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBeNull()
        ->and($result->detail)->toContain('Open Prices')
        ->and($result->suggestion)->toBeNull()
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);
});

test('at most 10 candidates reach the model, in one call', function () {
    PriceLookupAgent::fake([modelChoice('0000000000001')])->preventStrayPrompts();
    $many = array_map(
        fn (int $number) => new ProductCandidate(sprintf('00000000%05d', $number), "Beurre {$number}"),
        range(1, 15),
    );
    $source = stubSource($many, butterObservation());

    app(PriceLookupService::class)->lookup('beurre', $source);

    // The world search now asks for 20 products (their categories are used), but only 10 are shown.
    expect($source->lastLimit)->toBe(20);

    PriceLookupAgent::assertPromptedTimes(1);
    PriceLookupAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, '10. code: "0000000000010"')
        && ! str_contains($prompt->prompt, '11. code'));
});

test('a very long ingredient name is cut before it is used', function () {
    PriceLookupAgent::fake([modelChoice(null)])->preventStrayPrompts();
    $source = stubSource(butterCandidates());

    $result = app(PriceLookupService::class)->lookup(str_repeat('b', 500), $source);

    expect(mb_strlen($result->ingredient))->toBe(100);
});

test('the sample source gives a suggestion labelled as sample data', function () {
    PriceLookupAgent::fake([modelChoice('0000000000001', 'Beurre nature.')])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new SamplePriceSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->suggestion->isSample)->toBeTrue()
        ->and($result->suggestion->source)->toBeNull()
        ->and($result->suggestion->sourceLabel())->toContain("DONNÉES D'EXEMPLE")
        ->and($result->suggestion->credit)->toContain("DONNÉES D'EXEMPLE")
        ->and($result->suggestion->productName)->toEndWith('(exemple)')
        ->and($result->suggestion->toArray()['is_sample'])->toBeTrue();

    Http::assertNothingSent();
});

/**
 * @return array<string, mixed>
 */
function lookupFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/price_lookup/'.$name)), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The search answers, and the prices API answers differently a request on a category, a request on a
 * product in Belgium, and a request on a product in any country (the Belgian answer, unless given).
 *
 * @param  array<string, mixed>  $search
 * @param  array<string, mixed>  $byCategory
 * @param  array<string, mixed>  $byProduct
 * @param  array<string, mixed>|null  $byAnyCountry
 */
function fakeOpenPricesRoutes(array $search, array $byCategory, array $byProduct, ?array $byAnyCountry = null): void
{
    Http::fake([
        'search.openfoodfacts.org/*' => Http::response($search),
        'prices.openfoodfacts.org/*' => fn (Request $request) => Http::response(match (true) {
            isset($request['product__categories_tags__contains']) => $byCategory,
            isset($request['location__osm_address_country_code']) => $byProduct,
            default => $byAnyCountry ?? $byProduct,
        }),
    ]);
}

test('with Open Prices answers the suggestion is built from what the code read', function () {
    // No Belgian product in any category: the search is widened to the world results.
    fakeOpenPricesRoutes(lookupFixture('search_butter.json'), lookupFixture('empty_prices.json'), lookupFixture('prices_butter.json'));
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new OpenPricesSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->suggestion->price)->toBe('2.50')
        ->and($result->suggestion->packageSize)->toBe('100')
        ->and($result->suggestion->packageUnit)->toBe('g')
        ->and($result->suggestion->observedOn->toDateString())->toBe('2026-12-01')
        ->and($result->suggestion->source)->toBe(PriceSource::OpenPrices)
        ->and($result->suggestion->isSample)->toBeFalse()
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->categoryTag)->toBeNull();

    // The search, the 3 categories tried (each one empty), the price of the product.
    Http::assertSentCount(5);
});

/*
 * The Belgian stage: the products with a Belgian price in the category of the
 * ingredient are shown first, then the search is widened if they give no price.
 */

/**
 * Three products of the world search, all in the same three categories: the tags
 * are tried in this order (the deepest of the list first): butters, fats, dairies.
 *
 * @return list<ProductCandidate>
 */
function categorizedPool(): array
{
    $categories = ['en:dairies', 'en:fats', 'en:butters'];

    return [
        new ProductCandidate('0000000001001', 'Beurre mondial 1', null, '250 g', $categories),
        new ProductCandidate('0000000001002', 'Beurre mondial 2', null, '250 g', $categories),
        new ProductCandidate('0000000001003', 'Beurre mondial 3', null, '250 g', $categories),
    ];
}

/**
 * Made-up Belgian products. The series (2 digits) tells the lists apart.
 *
 * @return list<ProductCandidate>
 */
function belgianProducts(string $series, int $count): array
{
    return array_map(
        fn (int $number) => new ProductCandidate(sprintf('54%s%09d', $series, $number), "Beurre belge {$series}-{$number}", null, '250 g'),
        range(1, $count),
    );
}

test('the Belgian products of the category come first: one model call, then the price of the one chosen', function () {
    $belgian = belgianProducts('10', 3);
    PriceLookupAgent::fake([modelChoice($belgian[1]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $belgian]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        ->and($result->categoryTag)->toBe('en:butters')
        ->and($result->suggestion->productCode)->toBe($belgian[1]->code)
        ->and($result->suggestion->price)->toBe('2.49')
        ->and($source->lastLimit)->toBe(20)
        // The 3 tags are asked, whatever the number of products found.
        ->and($source->categoryQueries)->toBe(['en:butters', 'en:fats', 'en:dairies'])
        ->and($source->categoryLimits)->toBe([10, 10, 10])
        ->and($source->readCodes)->toBe([$belgian[1]->code])
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);

    PriceLookupAgent::assertPromptedTimes(1);
    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', $belgian));
});

test('when no Belgian product fits, a second model call widens the search to the world results', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice(null, 'Ce sont des beurres aromatisés.'), modelChoice($pool[0]->code, 'Beurre nature.')])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation(), belgian: ['en:butters' => $belgian]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        // The Belgian list that did not work is remembered.
        ->and($result->categoryTag)->toBe('en:butters')
        ->and($result->suggestion->productCode)->toBe($pool[0]->code)
        ->and($result->suggestion->reason)->toBe('Beurre nature.')
        // The first answer was "none": no price was read for it.
        ->and($source->readCodes)->toBe([$pool[0]->code]);

    PriceLookupAgent::assertPromptedTimes(2);
    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', $belgian));
    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', $pool));
});

test('two model calls write two price_lookup rows, with no user and none of the text sent', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice(null), modelChoice($pool[0]->code)])->preventStrayPrompts();

    app(PriceLookupService::class)->lookup('beurre de baratte zzq', stubSource($pool, butterObservation(), belgian: ['en:butters' => $belgian]));

    $logs = AiCallLog::query()->orderBy('id')->get();

    expect($logs)->toHaveCount(2);

    foreach ($logs as $log) {
        expect($log->feature)->toBe('price_lookup')
            ->and($log->user_id)->toBeNull()
            ->and($log->is_fake)->toBeFalse()
            ->and($log->outcome)->toBe(AiCallOutcome::Success)
            ->and($log->error)->toBeNull();

        $row = (string) json_encode($log->getAttributes());

        expect($row)->not->toContain('zzq')
            ->and($row)->not->toContain('Beurre belge')
            ->and($row)->not->toContain('Beurre mondial')
            ->and($row)->not->toContain($belgian[0]->code);
    }
});

test('a Belgian product chosen without a usable price sends the search to the widened stage', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice($belgian[0]->code), modelChoice($pool[0]->code)])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation(), belgian: ['en:butters' => $belgian]);
    $source->pricesByCode = [$belgian[0]->code => null];

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->categoryTag)->toBe('en:butters')
        ->and($result->suggestion->productCode)->toBe($pool[0]->code)
        ->and($source->readCodes)->toBe([$belgian[0]->code, $pool[0]->code])
        ->and(AiCallLog::count())->toBe(2);
});

test('the widened stage is the last one: no fit or no price is the final answer', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice(null, 'Rien de belge.'), modelChoice(null, 'Rien non plus.')])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation(), belgian: ['en:butters' => $belgian]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoMatch)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->categoryTag)->toBe('en:butters')
        ->and($result->reason)->toBe('Rien non plus.')
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::count())->toBe(2);

    PriceLookupAgent::assertPromptedTimes(2);
});

test('a product chosen at both stages without a price gives no price, from the widened stage', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice($belgian[0]->code), modelChoice($pool[0]->code)])->preventStrayPrompts();
    $source = stubSource($pool, null, belgian: ['en:butters' => $belgian]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoPrice)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->product->code)->toBe($pool[0]->code)
        ->and($source->readCodes)->toBe([$belgian[0]->code, $pool[0]->code]);

    PriceLookupAgent::assertPromptedTimes(2);
});

test('with no Belgian product in the categories, only one model call is made, on the widened list', function () {
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice($pool[1]->code)])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        // Nothing Belgian was shown: there is no list that did not work.
        ->and($result->categoryTag)->toBeNull()
        ->and($source->categoryQueries)->toBe(['en:butters', 'en:fats', 'en:dairies'])
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);

    PriceLookupAgent::assertPromptedTimes(1);
    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', $pool));
});

test('without category tags there is no category request: straight to the widened list', function (array $pool) {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation());

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->categoryTag)->toBeNull()
        ->and($source->categoryQueries)->toBe([])
        ->and(AiCallLog::count())->toBe(1);

    PriceLookupAgent::assertPromptedTimes(1);
})->with([
    'products with no category' => [fn () => butterCandidates()],
    'a single product with categories, which says nothing about the others' => [fn () => [new ProductCandidate(BUTTER_CODE, 'Beurre doux', null, '250 g', ['en:dairies', 'en:butters'])]],
]);

test('no product in the world search means no category request and no model call', function () {
    PriceLookupAgent::fake()->preventStrayPrompts();
    $source = stubSource([], belgian: ['en:butters' => belgianProducts('10', 3)]);

    $result = app(PriceLookupService::class)->lookup('introuvable', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoProduct)
        ->and($result->stage)->toBeNull()
        ->and($result->categoryTag)->toBeNull()
        ->and($source->categoryQueries)->toBe([])
        ->and(AiCallLog::count())->toBe(0);

    PriceLookupAgent::assertNeverPrompted();
});

test('the 3 tags are all asked, even when the first one already gives 5 products', function () {
    $butters = belgianProducts('10', 5);
    $fats = belgianProducts('20', 4);
    PriceLookupAgent::fake([modelChoice($fats[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:fats' => $fats]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    // No request is saved: the first tag is not always the right one.
    expect($source->categoryQueries)->toBe(['en:butters', 'en:fats', 'en:dairies'])
        ->and($source->categoryLimits)->toBe([10, 10, 10])
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        // The smaller list (4) comes first, then the next one brings the total over 5.
        ->and($result->categoryTag)->toBe('en:fats');

    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', [...$fats, ...$butters]));
});

test('a precise small category is read even when a broad one comes first: the 4 onions lead the list', function () {
    // The finder gives the broad tag first (the rarest in the world search), the precise one second.
    $categories = ['en:plant-based-foods', 'en:onions-and-their-products', 'en:vegetable-based-foods-and-beverages'];
    $pool = array_map(fn (int $number) => new ProductCandidate(sprintf('000000000%04d', $number), "Oignon mondial {$number}", null, '1 kg', $categories), [1, 2, 3]);
    $broad = belgianProducts('10', 10);
    $onions = belgianProducts('20', 4);
    PriceLookupAgent::fake([modelChoice($onions[0]->code)])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation(), belgian: [
        'en:vegetable-based-foods-and-beverages' => $broad,
        'en:onions-and-their-products' => $onions,
    ]);

    $result = app(PriceLookupService::class)->lookup('oignon', $source);

    expect($source->categoryQueries)->toBe(['en:vegetable-based-foods-and-beverages', 'en:onions-and-their-products', 'en:plant-based-foods'])
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        ->and($result->categoryTag)->toBe('en:onions-and-their-products')
        ->and($result->suggestion->productCode)->toBe($onions[0]->code);

    // The 4 precise products first, then the 6 first of the broad list to make 10.
    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('oignon', [...$onions, ...array_slice($broad, 0, 6)]));
});

test('a list of 5 is enough: the larger lists of the other tags are not shown', function () {
    $flours = belgianProducts('10', 5);
    $noise = belgianProducts('20', 8);
    $moreNoise = belgianProducts('30', 9);
    PriceLookupAgent::fake([modelChoice($flours[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $noise, 'en:fats' => $flours, 'en:dairies' => $moreNoise]);

    $result = app(PriceLookupService::class)->lookup('farine', $source);

    expect($source->categoryQueries)->toBe(['en:butters', 'en:fats', 'en:dairies'])
        ->and($result->categoryTag)->toBe('en:fats');

    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('farine', $flours));
});

test('the tags are asked one after the other, and an empty list is left out', function () {
    $butters = belgianProducts('10', 2);
    $dairies = belgianProducts('30', 4);
    PriceLookupAgent::fake([modelChoice($butters[0]->code)])->preventStrayPrompts();
    // en:fats has no Belgian product: it adds nothing, the next tag is asked.
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:dairies' => $dairies]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($source->categoryQueries)->toBe(['en:butters', 'en:fats', 'en:dairies'])
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        ->and($result->categoryTag)->toBe('en:butters');

    // The smaller list comes first.
    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', [...$butters, ...$dairies]));
});

test('the lists are ordered from the smallest, whatever the order of the tags', function () {
    $butters = belgianProducts('10', 3);
    $fats = belgianProducts('20', 1);
    $dairies = belgianProducts('30', 2);
    PriceLookupAgent::fake([modelChoice($fats[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:fats' => $fats, 'en:dairies' => $dairies]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    // The three tags are asked; the shortest list (en:fats) comes first.
    expect($source->categoryQueries)->toBe(['en:butters', 'en:fats', 'en:dairies'])
        // The tag of the first list shown, not the first tag asked.
        ->and($result->categoryTag)->toBe('en:fats');

    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', [...$fats, ...$dairies, ...$butters]));
});

test('lists of the same size stay in the order of the tags', function () {
    $butters = belgianProducts('10', 2);
    $fats = belgianProducts('20', 2);
    $dairies = belgianProducts('30', 2);
    PriceLookupAgent::fake([modelChoice($butters[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:fats' => $fats, 'en:dairies' => $dairies]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->categoryTag)->toBe('en:butters');

    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', [...$butters, ...$fats, ...$dairies]));
});

test('lists are added to the candidates, without duplicates, until there are 5', function () {
    $shared = belgianProducts('10', 4);
    $butters = array_slice($shared, 0, 3);
    // Same products again, and a fourth one: it brings the total to 4 only.
    $fats = [$shared[0], $shared[1], $shared[3]];
    $dairies = belgianProducts('20', 2);
    PriceLookupAgent::fake([modelChoice($dairies[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:fats' => $fats, 'en:dairies' => $dairies]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    // Sorted: dairies (2), butters (3), fats (3). With dairies and butters there are 5: fats is not used.
    expect($result->categoryTag)->toBe('en:dairies');

    PriceLookupAgent::assertPrompted(fn ($prompt) => $prompt->prompt === PriceLookupAgent::promptFor('beurre', [...$dairies, ...$butters]));
});

test('a code found in two lists is shown once, in the first list', function () {
    $butters = belgianProducts('10', 3);
    $fats = [$butters[2], ...belgianProducts('20', 2)];
    PriceLookupAgent::fake([modelChoice($butters[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:fats' => $fats]);

    app(PriceLookupService::class)->lookup('beurre', $source);

    PriceLookupAgent::assertPrompted(function ($prompt): bool {
        return substr_count($prompt->prompt, belgianProducts('10', 3)[2]->code) === 1;
    });
});

test('at most 10 Belgian candidates reach the model', function (int $first, int $second) {
    $butters = belgianProducts('10', $first);
    $fats = belgianProducts('20', $second);
    PriceLookupAgent::fake([modelChoice($butters[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $butters, 'en:fats' => $fats]);

    app(PriceLookupService::class)->lookup('beurre', $source);

    PriceLookupAgent::assertPromptedTimes(1);
    PriceLookupAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, '10. code: ') && ! str_contains($prompt->prompt, '11. code'));
})->with([
    'two lists that add up to 14' => [4, 10],
    // A source that sends more than asked is cut too.
    'one list of 15 from a source that ignores the limit' => [15, 0],
]);

test('a code of the world search that is not in the Belgian list is rejected at the Belgian stage', function () {
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice($pool[0]->code)])->preventStrayPrompts();
    $source = stubSource($pool, butterObservation(), belgian: ['en:butters' => belgianProducts('10', 3)]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    // Not widened either: an invalid answer is a failure.
    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($result->stage)->toBeNull()
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::InvalidResponse);

    PriceLookupAgent::assertPromptedTimes(1);
});

test('a Belgian code that is not in the widened list is rejected at the widened stage', function () {
    $belgian = belgianProducts('10', 3);
    PriceLookupAgent::fake([modelChoice(null), modelChoice($belgian[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $belgian]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::query()->orderBy('id')->pluck('outcome')->all())->toBe([AiCallOutcome::Success, AiCallOutcome::InvalidResponse]);

    PriceLookupAgent::assertPromptedTimes(2);
});

test('the model never sees a price, at either stage', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    PriceLookupAgent::fake([modelChoice(null), modelChoice($pool[0]->code)])->preventStrayPrompts();

    app(PriceLookupService::class)->lookup('beurre', stubSource($pool, butterObservation(), belgian: ['en:butters' => $belgian]));

    PriceLookupAgent::assertPromptedTimes(2);
    PriceLookupAgent::assertNotPrompted(fn ($prompt) => str_contains($prompt->prompt, '2.49') || str_contains($prompt->prompt, 'EUR') || str_contains($prompt->prompt, '€'));
});

test('a model failure at the Belgian stage is the answer: no second call, no price read', function () {
    PriceLookupAgent::fake(fn () => throw RateLimitedException::forProvider('openrouter', 429))->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => belgianProducts('10', 3)]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::RateLimited)
        ->and($result->stage)->toBeNull()
        ->and($result->categoryTag)->toBeNull()
        ->and($source->priceReads)->toBe(0)
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::RateLimited);

    PriceLookupAgent::assertPromptedTimes(1);
});

test('a model failure at the widened stage is logged after the first call', function () {
    $calls = 0;
    PriceLookupAgent::fake(function () use (&$calls) {
        return ++$calls === 1 ? modelChoice(null) : throw RateLimitedException::forProvider('openrouter', 429);
    })->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => belgianProducts('10', 3)]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::RateLimited)
        ->and(AiCallLog::query()->orderBy('id')->pluck('outcome')->all())->toBe([AiCallOutcome::Success, AiCallOutcome::RateLimited]);
});

test('a source that is down while listing a category fails clearly, with no model call and no row', function () {
    PriceLookupAgent::fake()->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), categoryFails: PriceSourceUnavailable::httpError('Open Prices', 503));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBeNull()
        ->and($result->message())->toContain('ne répond pas')
        ->and($result->detail)->toContain('HTTP 503')
        ->and($result->stage)->toBeNull()
        ->and(AiCallLog::count())->toBe(0);

    PriceLookupAgent::assertNeverPrompted();
});

test('a source that is down when reading the price of a Belgian product fails, with no second call', function () {
    $belgian = belgianProducts('10', 3);
    PriceLookupAgent::fake([modelChoice($belgian[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), null, null, PriceSourceUnavailable::unreachable('Open Prices'), ['en:butters' => $belgian]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->detail)->toContain('Open Prices')
        ->and($result->stage)->toBeNull()
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);

    PriceLookupAgent::assertPromptedTimes(1);
});

test('the budget is checked again before the second model call, and a blocked attempt is logged', function () {
    config(['services.openrouter.budget_usd' => 0.10]);
    $calls = 0;
    // The first call uses up the whole budget.
    PriceLookupAgent::fake(function () use (&$calls) {
        $calls++;
        AiCallLog::factory()->create(['user_id' => null, 'cost_usd' => '0.10000000', 'outcome' => AiCallOutcome::Success]);

        return modelChoice(null, 'Aucun ne convient.');
    })->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => belgianProducts('10', 3)]);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBe(AiCallOutcome::BudgetExhausted)
        ->and($result->message())->toContain('budget IA')
        ->and($calls)->toBe(1)
        ->and($source->searches)->toBe(1)
        ->and($source->priceReads)->toBe(0)
        // The spending row, the first call, and the blocked attempt.
        ->and(AiCallLog::count())->toBe(3);

    $blocked = AiCallLog::query()->latest('id')->first();

    expect($blocked->feature)->toBe('price_lookup')
        ->and($blocked->outcome)->toBe(AiCallOutcome::BudgetExhausted)
        ->and($blocked->user_id)->toBeNull()
        ->and($blocked->tokens_in)->toBe(0)
        ->and($blocked->error)->toContain('Blocked before the model call');

    PriceLookupAgent::assertPromptedTimes(1);
});

test('with Open Prices answers, the Belgian products of the category are listed and the chosen one is priced by the code', function () {
    fakeOpenPricesRoutes(lookupFixture('search_butter.json'), lookupFixture('prices_by_category_butter.json'), lookupFixture('prices_butter.json'));
    PriceLookupAgent::fake([modelChoice('5400000000031', 'Beurre demi-sel courant.')])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new OpenPricesSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        // The tags of the search results, rarest first; the 3 lists are the same size, so the first tag stays first.
        ->and($result->categoryTag)->toBe('en:unsalted-butters')
        ->and($result->suggestion->productCode)->toBe('5400000000031')
        ->and($result->suggestion->productName)->toBe('Beurre demi-sel')
        ->and($result->suggestion->price)->toBe('2.50')
        ->and($result->suggestion->source)->toBe(PriceSource::OpenPrices);

    $requests = Http::recorded()->map(fn (array $pair) => $pair[0]);
    $categories = $requests->filter(fn (Request $request) => isset($request['product__categories_tags__contains']))->map(fn (Request $request) => $request['product__categories_tags__contains'])->values()->all();

    // The search, the 3 tags (3 products each), the price of the chosen product.
    expect($requests)->toHaveCount(5)
        ->and($categories)->toBe(['en:unsalted-butters', 'en:milkfat', 'en:dairy-spreads'])
        ->and($requests->last()['product_code'])->toBe('5400000000031');

    PriceLookupAgent::assertPrompted(fn ($prompt) => str_contains($prompt->prompt, '"5400000000017"')
        && str_contains($prompt->prompt, '"5400000000055"')
        && ! str_contains($prompt->prompt, BUTTER_CODE));
});

test('the sample source goes through the Belgian stage too, with no network', function () {
    PriceLookupAgent::fake([modelChoice('0000000000001', 'Beurre nature.')])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new SamplePriceSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        ->and($result->categoryTag)->toBe('en:butters')
        ->and($result->suggestion->isSample)->toBeTrue();

    PriceLookupAgent::assertPromptedTimes(1);
    Http::assertNothingSent();
});

test('with Open Prices answers, the 3 category requests are all sent even when the first answer is large', function () {
    $lines = array_map(fn (int $number) => [
        'product_code' => sprintf('54000000%05d', $number),
        'product' => ['product_name' => "Beurre {$number}", 'quantity' => '250g', 'categories_tags' => ['en:butters']],
        'price' => 2.5,
        'price_is_discounted' => false,
        'currency' => 'EUR',
        'date' => '2026-10-01',
    ], range(1, 6));
    fakeOpenPricesRoutes(lookupFixture('search_butter.json'), ['items' => $lines], lookupFixture('prices_butter.json'));
    PriceLookupAgent::fake([modelChoice('5400000000001')])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new OpenPricesSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::BelgianCategory);

    $categories = Http::recorded()
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn (Request $request) => isset($request['product__categories_tags__contains']))
        ->map(fn (Request $request) => $request['product__categories_tags__contains'])
        ->values()
        ->all();

    // 6 products from the first tag alone, and still the 3 tags: the search, 3 categories, the price.
    expect($categories)->toBe(['en:unsalted-butters', 'en:milkfat', 'en:dairy-spreads']);

    Http::assertSentCount(5);
});

/*
 * The widened stage looks abroad when Belgium has no price: the result says where the price was recorded.
 */

test('with no Belgian price, the widened stage proposes the latest price from another country, with its country', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), null, abroad: abroadObservation('FR'));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->suggestion->countryCode)->toBe('FR')
        ->and($result->suggestion->isBelgian())->toBeFalse()
        ->and($result->suggestion->price)->toBe('3.19')
        ->and($result->suggestion->location)->toBe('Magasin Exemple, Lille')
        ->and($result->suggestion->source)->toBe(PriceSource::OpenPrices)
        // Belgium is asked first, then any country: once each.
        ->and($source->readCodes)->toBe([BUTTER_CODE])
        ->and($source->abroadCodes)->toBe([BUTTER_CODE])
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);

    PriceLookupAgent::assertPromptedTimes(1);
});

test('a Belgian price is preferred: no price from another country is asked for', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), butterObservation(), abroad: abroadObservation('FR'));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->suggestion->countryCode)->toBe('BE')
        ->and($result->suggestion->isBelgian())->toBeTrue()
        ->and($result->suggestion->price)->toBe('2.49')
        ->and($source->readCodes)->toBe([BUTTER_CODE])
        ->and($source->abroadCodes)->toBe([]);
});

test('no price in Belgium nor anywhere else gives no price, said for both', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), null);

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoPrice)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->product->code)->toBe(BUTTER_CODE)
        ->and($result->suggestion)->toBeNull()
        ->and($result->message())->toContain('Aucun prix relevé en Belgique ni dans un autre pays pour « Beurre doux »')
        ->and($source->readCodes)->toBe([BUTTER_CODE])
        ->and($source->abroadCodes)->toBe([BUTTER_CODE]);
});

test('the Belgian stage never asks for a price from another country', function () {
    $belgian = belgianProducts('10', 3);
    $pool = categorizedPool();
    // The Belgian choice has no usable Belgian price; the widened choice has none either.
    PriceLookupAgent::fake([modelChoice($belgian[0]->code), modelChoice($pool[0]->code)])->preventStrayPrompts();
    $source = stubSource($pool, null, belgian: ['en:butters' => $belgian], abroad: abroadObservation('FR'));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    // Only the widened stage looked abroad, and only for the product it was shown.
    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->suggestion->countryCode)->toBe('FR')
        ->and($source->readCodes)->toBe([$belgian[0]->code, $pool[0]->code])
        ->and($source->abroadCodes)->toBe([$pool[0]->code]);
});

test('a Belgian stage that ends without a price from the widened stage asks nothing abroad', function () {
    $belgian = belgianProducts('10', 3);
    PriceLookupAgent::fake([modelChoice($belgian[0]->code), modelChoice(null)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), null, belgian: ['en:butters' => $belgian], abroad: abroadObservation('FR'));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::NoMatch)
        ->and($source->abroadCodes)->toBe([]);
});

test('a Belgian stage that finds its price asks nothing abroad', function () {
    $belgian = belgianProducts('10', 3);
    PriceLookupAgent::fake([modelChoice($belgian[0]->code)])->preventStrayPrompts();
    $source = stubSource(categorizedPool(), butterObservation(), belgian: ['en:butters' => $belgian], abroad: abroadObservation('FR'));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->stage)->toBe(PriceLookupStage::BelgianCategory)
        ->and($result->suggestion->countryCode)->toBe('BE')
        ->and($source->abroadCodes)->toBe([]);
});

test('a source that is down while reading the price from another country fails clearly, after one logged model call', function () {
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();
    $source = stubSource(butterCandidates(), null, abroadFails: PriceSourceUnavailable::httpError('Open Prices', 503));

    $result = app(PriceLookupService::class)->lookup('beurre', $source);

    expect($result->status)->toBe(PriceLookupStatus::Failed)
        ->and($result->outcome)->toBeNull()
        ->and($result->message())->toContain('ne répond pas')
        ->and($result->detail)->toContain('HTTP 503')
        ->and($result->suggestion)->toBeNull()
        ->and($result->stage)->toBeNull()
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);
});

test('with Open Prices answers and no Belgian price, the price from France is proposed, asked in a second request without a country', function () {
    fakeOpenPricesRoutes(lookupFixture('search_butter.json'), lookupFixture('empty_prices.json'), lookupFixture('empty_prices.json'), lookupFixture('prices_butter_france.json'));
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new OpenPricesSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->stage)->toBe(PriceLookupStage::Widened)
        ->and($result->suggestion->price)->toBe('3.19')
        ->and($result->suggestion->countryCode)->toBe('FR')
        ->and($result->suggestion->location)->toBe('Magasin Exemple, Lille')
        ->and($result->suggestion->observedOn->toDateString())->toBe('2026-11-20');

    $productRequests = Http::recorded()
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn (Request $request) => isset($request['product_code']))
        ->values();

    // The search, 3 empty categories, the Belgian price (empty), then the price from any country.
    Http::assertSentCount(6);

    expect($productRequests)->toHaveCount(2)
        ->and($productRequests[0]['location__osm_address_country_code'])->toBe('BE')
        ->and(isset($productRequests[1]['location__osm_address_country_code']))->toBeFalse();
});

test('with Open Prices answers and a Belgian price, no request without a country is sent', function () {
    fakeOpenPricesRoutes(lookupFixture('search_butter.json'), lookupFixture('empty_prices.json'), lookupFixture('prices_butter.json'), lookupFixture('prices_butter_france.json'));
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new OpenPricesSource);

    expect($result->suggestion->price)->toBe('2.50')
        ->and($result->suggestion->countryCode)->toBe('BE');

    Http::assertSentCount(5);
    Http::assertNotSent(fn (Request $request) => isset($request['product_code']) && ! isset($request['location__osm_address_country_code']));
});
