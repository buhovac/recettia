<?php

namespace App\Services\PriceLookup;

use App\Enums\PriceSource;
use Carbon\CarbonImmutable;

/**
 * A price proposed for an ingredient. Every figure was read by the code from a
 * source; the model only chose the product (BR07, BR08). Nothing is saved: the
 * chef would confirm it first.
 */
final readonly class PriceSuggestion
{
    public const CREDIT = 'Source : Open Prices, licence ODbL';

    public const SAMPLE_LABEL = "DONNÉES D'EXEMPLE, pas de vrais prix";

    public function __construct(
        public string $ingredientName,
        public string $productName,
        public string $productCode,
        // Price of ONE pack of packageSize x packageUnit, 2 decimals.
        public string $price,
        public string $packageSize,
        public string $packageUnit,
        public string $currency,
        public CarbonImmutable $observedOn,
        public ?string $location,
        // Null for sample data: it must never pass for an Open Prices price.
        public ?PriceSource $source,
        public ?string $productUrl,
        public string $credit,
        // The model's own words about its choice. Untrusted text, never a figure.
        public string $reason,
        public bool $isSample,
        // Where the price was recorded ("BE", "FR"...). Null when the source did not say.
        public ?string $countryCode = null,
    ) {}

    public static function from(string $ingredientName, ProductCandidate $product, PriceObservation $observation, string $reason): self
    {
        return new self(
            ingredientName: $ingredientName,
            productName: $product->name,
            productCode: $product->code,
            price: $observation->price,
            packageSize: $observation->packageSize,
            packageUnit: $observation->packageUnit,
            currency: $observation->currency,
            observedOn: $observation->observedOn,
            location: $observation->location,
            source: $observation->isSample ? null : PriceSource::OpenPrices,
            productUrl: $observation->productUrl,
            credit: $observation->isSample ? self::SAMPLE_LABEL : self::CREDIT,
            reason: $reason,
            isSample: $observation->isSample,
            countryCode: $observation->countryCode,
        );
    }

    /**
     * A price from another country, or from an unknown one, is only an indication.
     */
    public function isBelgian(): bool
    {
        return $this->countryCode === 'BE';
    }

    public function sourceLabel(): string
    {
        return $this->source?->label() ?? self::SAMPLE_LABEL;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ingredient_name' => $this->ingredientName,
            'product_name' => $this->productName,
            'product_code' => $this->productCode,
            'price' => $this->price,
            'package_size' => $this->packageSize,
            'package_unit' => $this->packageUnit,
            'currency' => $this->currency,
            'observed_on' => $this->observedOn->toDateString(),
            'location' => $this->location,
            'country_code' => $this->countryCode,
            'source' => $this->source?->value,
            'source_label' => $this->sourceLabel(),
            'product_url' => $this->productUrl,
            'credit' => $this->credit,
            'reason' => $this->reason,
            'is_sample' => $this->isSample,
        ];
    }
}
