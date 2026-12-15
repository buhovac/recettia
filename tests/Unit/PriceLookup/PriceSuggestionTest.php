<?php

use App\Enums\PriceSource;
use App\Services\PriceLookup\PriceObservation;
use App\Services\PriceLookup\PriceSuggestion;
use App\Services\PriceLookup\ProductCandidate;
use Carbon\CarbonImmutable;

test('a suggestion from Open Prices carries the source, the link, the date and the credit', function () {
    $product = new ProductCandidate('3199242018014', 'Beurre doux', 'Échiré', '250 g');
    $observation = new PriceObservation(
        productCode: '3199242018014',
        productName: 'Beurre doux (nom Open Prices)',
        price: '2.49',
        currency: 'EUR',
        packageSize: '250',
        packageUnit: 'g',
        observedOn: CarbonImmutable::parse('2026-12-01'),
        location: 'Magasin Exemple, Bruxelles',
        productUrl: 'https://prices.openfoodfacts.org/products/3199242018014',
    );

    $suggestion = PriceSuggestion::from('beurre', $product, $observation, 'Beurre nature, format courant.');

    expect($suggestion->isSample)->toBeFalse()
        ->and($suggestion->source)->toBe(PriceSource::OpenPrices)
        ->and($suggestion->sourceLabel())->toBe('Open Prices')
        ->and($suggestion->credit)->toBe('Source : Open Prices, licence ODbL')
        ->and($suggestion->toArray())->toBe([
            'ingredient_name' => 'beurre',
            // The name is the one the model saw and chose.
            'product_name' => 'Beurre doux',
            'product_code' => '3199242018014',
            'price' => '2.49',
            'package_size' => '250',
            'package_unit' => 'g',
            'currency' => 'EUR',
            'observed_on' => '2026-12-01',
            'location' => 'Magasin Exemple, Bruxelles',
            'source' => 'open_prices',
            'source_label' => 'Open Prices',
            'product_url' => 'https://prices.openfoodfacts.org/products/3199242018014',
            'credit' => 'Source : Open Prices, licence ODbL',
            'reason' => 'Beurre nature, format courant.',
            'is_sample' => false,
        ]);
});
