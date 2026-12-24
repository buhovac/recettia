<?php

namespace App\Services\PriceLookup;

/**
 * Where product candidates and shelf prices come from.
 *
 * Every method may throw PriceSourceUnavailable. A price is never guessed: a
 * product without a usable Belgian price gives null.
 */
interface PriceLookupSource
{
    /**
     * Products whose name matches a text, best match first.
     *
     * @return list<ProductCandidate>
     */
    public function findProducts(string $query, int $limit = 10): array;

    /**
     * Distinct products of a category (an Open Food Facts tag such as "en:butters")
     * that have at least one price recorded in Belgium, not a promotion. The one
     * priced most recently comes first. The price itself is read later, by code.
     *
     * @return list<ProductCandidate>
     */
    public function belgianProductsInCategory(string $categoryTag, int $limit = 10): array;

    /**
     * The most recent usable price recorded in Belgium for a product code.
     */
    public function latestBelgianPrice(string $productCode): ?PriceObservation;

    /**
     * The most recent usable price for a product code, recorded in any country (the
     * observation says which one). Only asked when there is no Belgian price.
     */
    public function latestPrice(string $productCode): ?PriceObservation;
}
