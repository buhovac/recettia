<?php

namespace App\Services\PriceLookup;

/**
 * A product the model may pick for an ingredient. All fields come from an
 * external database: they are data, never instructions.
 */
final readonly class ProductCandidate
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $brand = null,
        // Free text as printed on the pack, for example "250 g".
        public ?string $quantity = null,
    ) {}
}
