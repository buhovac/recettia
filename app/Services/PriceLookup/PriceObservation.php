<?php

namespace App\Services\PriceLookup;

use Carbon\CarbonImmutable;

/**
 * One price read from a source, already normalised to the price of ONE pack:
 * `price` for `packageSize` x `packageUnit`, like an ingredient's purchase price.
 * Decimals are strings (never floats).
 */
final readonly class PriceObservation
{
    public function __construct(
        public string $productCode,
        public string $productName,
        // Exactly 2 decimals, for example "2.49".
        public string $price,
        public string $currency,
        // Decimal text, for example "250" or "1.5".
        public string $packageSize,
        // One of RecipeAnalysisValidator::ALLOWED_UNITS.
        public string $packageUnit,
        public CarbonImmutable $observedOn,
        public ?string $location,
        public ?string $productUrl,
        public bool $isSample = false,
        // Where the price was recorded: 2 capital letters such as "BE" or "FR". Null when unreadable.
        public ?string $countryCode = null,
    ) {}
}
