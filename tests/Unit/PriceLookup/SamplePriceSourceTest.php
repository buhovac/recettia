<?php

use App\Services\PriceLookup\PriceSuggestion;
use App\Services\PriceLookup\SamplePriceSource;
use App\Services\RecipeAnalysis\RecipeAnalysisValidator;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

test('the sample source finds made-up products, whatever the accents and the case', function (string $query, int $count) {
    Http::preventStrayRequests();

    $candidates = (new SamplePriceSource)->findProducts($query);

    expect($candidates)->toHaveCount($count);

    foreach ($candidates as $candidate) {
        // Obviously false barcodes and names that say so.
        expect($candidate->code)->toStartWith('000000000000')
            ->and($candidate->name)->toEndWith('(exemple)');
    }

    Http::assertNothingSent();
})->with([
    'butter' => ['beurre', 2],
    'butter with more words' => ['Beurre doux demi-sel', 2],
    'rice' => ['riz', 1],
    'cream with an accent' => ['crème fraîche', 1],
    'cream without the accent' => ['CREME', 1],
    'unknown' => ['saumon', 0],
    'empty' => ['', 0],
]);

test('every sample product has category tags, and the two butters share the butter category', function () {
    $source = new SamplePriceSource;

    foreach (['beurre', 'riz', 'creme'] as $query) {
        foreach ($source->findProducts($query) as $candidate) {
            expect($candidate->categories)->not->toBeEmpty();

            foreach ($candidate->categories as $tag) {
                expect($tag)->toMatch('/^[a-z]{2}:[a-z0-9-]{1,80}$/');
            }
        }
    }

    $butters = $source->findProducts('beurre');

    expect($butters)->toHaveCount(2)
        ->and($butters[0]->categories)->toBe(['en:dairies', 'en:fats', 'en:butters'])
        ->and($butters[1]->categories)->toContain('en:butters');
});

test('the sample source honours the limit', function () {
    expect((new SamplePriceSource)->findProducts('beurre', 1))->toHaveCount(1);
});

test('every sample price is flagged as a sample, has no link and uses an allowed unit', function () {
    $source = new SamplePriceSource;
    $withPrice = 0;

    foreach (['beurre', 'riz', 'creme'] as $query) {
        foreach ($source->findProducts($query) as $candidate) {
            $observation = $source->latestBelgianPrice($candidate->code);

            if ($observation === null) {
                continue;
            }

            $withPrice++;

            expect($observation->isSample)->toBeTrue()
                ->and($observation->productName)->toEndWith('(exemple)')
                ->and($observation->productUrl)->toBeNull()
                ->and($observation->currency)->toBe('EUR')
                ->and($observation->price)->toMatch('/^\d+\.\d{2}$/')
                ->and(RecipeAnalysisValidator::ALLOWED_UNITS)->toContain($observation->packageUnit);
        }
    }

    expect($withPrice)->toBe(3);
});

test('a product with no price and an unknown code give no price', function () {
    $source = new SamplePriceSource;

    expect($source->latestBelgianPrice('0000000000002'))->toBeNull()
        ->and($source->latestBelgianPrice('3199242018014'))->toBeNull();
});

test('a suggestion built from sample data says so everywhere and never claims Open Prices', function () {
    $source = new SamplePriceSource;
    $product = $source->findProducts('beurre')[0];

    $suggestion = PriceSuggestion::from('beurre', $product, $source->latestBelgianPrice($product->code), 'Beurre nature.');

    expect($suggestion->isSample)->toBeTrue()
        ->and($suggestion->source)->toBeNull()
        ->and($suggestion->sourceLabel())->toBe("DONNÉES D'EXEMPLE, pas de vrais prix")
        ->and($suggestion->credit)->toBe("DONNÉES D'EXEMPLE, pas de vrais prix")
        ->and($suggestion->toArray())->toMatchArray([
            'is_sample' => true,
            'source' => null,
            'source_label' => "DONNÉES D'EXEMPLE, pas de vrais prix",
            'product_url' => null,
        ]);
});

test('the sample source lists the made-up products of a category, labelled as samples', function (string $tag, array $codes) {
    Http::preventStrayRequests();

    $products = (new SamplePriceSource)->belgianProductsInCategory($tag);

    expect(array_map(fn ($product) => $product->code, $products))->toBe($codes);

    foreach ($products as $product) {
        expect($product->code)->toStartWith('000000000000')
            ->and($product->name)->toEndWith('(exemple)')
            ->and($product->categories)->toContain($tag);
    }

    Http::assertNothingSent();
})->with([
    'butters' => ['en:butters', ['0000000000001', '0000000000002']],
    'rices' => ['en:rices', ['0000000000003']],
    'a wider category' => ['en:dairies', ['0000000000001', '0000000000002', '0000000000004']],
    'an unknown category' => ['en:wines', []],
    'a tag that only looks alike' => ['en:butter', []],
    'a tag in capitals' => ['en:Butters', []],
]);

test('the sample category list honours the limit', function () {
    $source = new SamplePriceSource;

    expect($source->belgianProductsInCategory('en:dairies', 2))->toHaveCount(2)
        ->and($source->belgianProductsInCategory('en:dairies', 1)[0]->code)->toBe('0000000000001')
        ->and($source->belgianProductsInCategory('en:dairies', 0))->toBe([])
        ->and($source->belgianProductsInCategory('en:dairies', -3))->toBe([]);
});

test('the products listed by category are the ones the search finds, with the same data', function () {
    $source = new SamplePriceSource;

    expect($source->belgianProductsInCategory('en:butters'))->toEqual($source->findProducts('beurre'));
});

test('the sample price in any country is the sample price, recorded in Belgium and flagged as a sample', function (string $code) {
    $source = new SamplePriceSource;

    $observation = $source->latestPrice($code);

    expect($observation)->toEqual($source->latestBelgianPrice($code))
        ->and($observation->countryCode)->toBe('BE')
        ->and($observation->isSample)->toBeTrue()
        ->and($observation->productName)->toEndWith('(exemple)')
        ->and($observation->productUrl)->toBeNull();
})->with([
    'butter' => ['0000000000001'],
    'rice' => ['0000000000003'],
    'cream' => ['0000000000004'],
]);

test('a sample product with no price, or an unknown code, has no price in any country either', function (string $code) {
    expect((new SamplePriceSource)->latestPrice($code))->toBeNull();
})->with([
    'no price' => ['0000000000002'],
    'an unknown code' => ['3199242018014'],
]);

test('every sample price says it was recorded in Belgium', function () {
    $source = new SamplePriceSource;

    foreach (['beurre', 'riz', 'creme'] as $query) {
        foreach ($source->findProducts($query) as $candidate) {
            $observation = $source->latestBelgianPrice($candidate->code);

            if ($observation !== null) {
                expect($observation->countryCode)->toBe('BE');
            }
        }
    }
});
