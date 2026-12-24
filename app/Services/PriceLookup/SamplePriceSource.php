<?php

namespace App\Services\PriceLookup;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * In-memory products and prices for the demo while Open Prices does not answer.
 *
 * Nothing here is real: codes are obviously false, names end with "(exemple)",
 * prices are arbitrary, and every observation carries isSample = true so that
 * no screen can show it as an Open Prices price.
 */
class SamplePriceSource implements PriceLookupSource
{
    /**
     * @var array<string, array{name: string, brand: string, quantity: string, categories: list<string>, words: list<string>, price: ?array{price: string, size: string, unit: string}}>
     */
    private const PRODUCTS = [
        '0000000000001' => [
            'name' => 'Beurre doux (exemple)', 'brand' => 'Marque exemple', 'quantity' => '250 g',
            'categories' => ['en:dairies', 'en:fats', 'en:butters'],
            'words' => ['beurre'], 'price' => ['price' => '2.49', 'size' => '250', 'unit' => 'g'],
        ],
        // A wrong choice on purpose, so the demo shows the model picking the plain product.
        // It has no price, which shows the "no Belgian price" case.
        '0000000000002' => [
            'name' => "Beurre aromatisé à l'ail (exemple)", 'brand' => 'Marque exemple', 'quantity' => '125 g',
            // Same tags as the plain butter: the category finder then settles on "en:butters".
            'categories' => ['en:dairies', 'en:fats', 'en:butters'],
            'words' => ['beurre'], 'price' => null,
        ],
        '0000000000003' => [
            'name' => 'Riz long grain (exemple)', 'brand' => 'Marque exemple', 'quantity' => '1 kg',
            'categories' => ['en:plant-based-foods-and-beverages', 'en:cereals-and-potatoes', 'en:rices'],
            'words' => ['riz'], 'price' => ['price' => '1.89', 'size' => '1', 'unit' => 'kg'],
        ],
        '0000000000004' => [
            'name' => 'Crème fraîche épaisse (exemple)', 'brand' => 'Marque exemple', 'quantity' => '20 cl',
            'categories' => ['en:dairies', 'en:creams'],
            'words' => ['creme'], 'price' => ['price' => '1.39', 'size' => '20', 'unit' => 'cl'],
        ],
    ];

    /**
     * @return list<ProductCandidate>
     */
    public function findProducts(string $query, int $limit = 10): array
    {
        $words = preg_split('/[^a-z]+/', Str::lower(Str::ascii($query)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $candidates = [];

        foreach (self::PRODUCTS as $code => $product) {
            if (array_intersect($words, $product['words']) !== []) {
                $candidates[] = $this->candidateFor((string) $code);
            }
        }

        return array_slice($candidates, 0, $limit);
    }

    /**
     * Every sample product is "Belgian": the ones whose categories contain the tag.
     *
     * @return list<ProductCandidate>
     */
    public function belgianProductsInCategory(string $categoryTag, int $limit = 10): array
    {
        $candidates = [];

        foreach (self::PRODUCTS as $code => $product) {
            if (in_array($categoryTag, $product['categories'], true)) {
                $candidates[] = $this->candidateFor((string) $code);
            }
        }

        return array_slice($candidates, 0, max(0, $limit));
    }

    private function candidateFor(string $code): ProductCandidate
    {
        $product = self::PRODUCTS[$code];

        return new ProductCandidate($code, $product['name'], $product['brand'], $product['quantity'], $product['categories']);
    }

    /**
     * Every sample price is a Belgian one: there is no other country in the sample data.
     */
    public function latestPrice(string $productCode): ?PriceObservation
    {
        return $this->latestBelgianPrice($productCode);
    }

    public function latestBelgianPrice(string $productCode): ?PriceObservation
    {
        $product = self::PRODUCTS[$productCode] ?? null;

        if ($product === null || $product['price'] === null) {
            return null;
        }

        return new PriceObservation(
            productCode: $productCode,
            productName: $product['name'],
            price: $product['price']['price'],
            currency: 'EUR',
            packageSize: $product['price']['size'],
            packageUnit: $product['price']['unit'],
            observedOn: CarbonImmutable::parse('2026-12-01'),
            location: "Magasin d'exemple",
            // No link: the product does not exist anywhere.
            productUrl: null,
            isSample: true,
            countryCode: 'BE',
        );
    }
}
