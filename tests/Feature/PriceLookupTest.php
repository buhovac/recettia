<?php

use App\Ai\Agents\PriceLookupAgent;
use App\Enums\AiCallOutcome;
use App\Enums\PriceSource;
use App\Models\AiCallLog;
use App\Services\PriceLookup\OpenPricesSource;
use App\Services\PriceLookup\PriceLookupService;
use App\Services\PriceLookup\PriceLookupSource;
use App\Services\PriceLookup\PriceLookupStatus;
use App\Services\PriceLookup\PriceObservation;
use App\Services\PriceLookup\PriceSourceUnavailable;
use App\Services\PriceLookup\ProductCandidate;
use App\Services\PriceLookup\SamplePriceSource;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;

/*
 * No real model call and no real network call: the agent is faked and prompts
 * outside the fake are refused, requests are faked and stray ones are refused.
 * The source is a stub that counts what the service asks of it.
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
    );
}

/**
 * A source that records what it is asked.
 *
 * @param  list<ProductCandidate>  $candidates
 */
function stubSource(array $candidates, ?PriceObservation $observation = null, ?Throwable $searchFails = null, ?Throwable $priceFails = null): object
{
    return new class($candidates, $observation, $searchFails, $priceFails) implements PriceLookupSource
    {
        public int $searches = 0;

        public int $priceReads = 0;

        public ?int $lastLimit = null;

        /** @var list<string> */
        public array $readCodes = [];

        public function __construct(
            private array $candidates,
            private ?PriceObservation $observation,
            private ?Throwable $searchFails,
            private ?Throwable $priceFails,
        ) {}

        public function findProducts(string $query, int $limit = 10): array
        {
            $this->searches++;
            $this->lastLimit = $limit;

            return $this->searchFails === null ? $this->candidates : throw $this->searchFails;
        }

        public function latestBelgianPrice(string $productCode): ?PriceObservation
        {
            $this->priceReads++;
            $this->readCodes[] = $productCode;

            return $this->priceFails === null ? $this->observation : throw $this->priceFails;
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

    expect($source->lastLimit)->toBe(10);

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

test('with Open Prices answers the suggestion is built from what the code read', function () {
    Http::fake([
        'search.openfoodfacts.org/*' => Http::response(json_decode((string) file_get_contents(base_path('tests/Fixtures/price_lookup/search_butter.json')), true)),
        'prices.openfoodfacts.org/*' => Http::response(json_decode((string) file_get_contents(base_path('tests/Fixtures/price_lookup/prices_butter.json')), true)),
    ]);
    PriceLookupAgent::fake([modelChoice(BUTTER_CODE)])->preventStrayPrompts();

    $result = app(PriceLookupService::class)->lookup('beurre', new OpenPricesSource);

    expect($result->status)->toBe(PriceLookupStatus::Found)
        ->and($result->suggestion->price)->toBe('2.50')
        ->and($result->suggestion->packageSize)->toBe('100')
        ->and($result->suggestion->packageUnit)->toBe('g')
        ->and($result->suggestion->observedOn->toDateString())->toBe('2026-12-01')
        ->and($result->suggestion->source)->toBe(PriceSource::OpenPrices)
        ->and($result->suggestion->isSample)->toBeFalse();

    Http::assertSentCount(2);
});
