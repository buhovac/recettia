<?php

namespace App\Services\PriceLookup;

use App\Services\RecipeAnalysis\RecipeAnalysisValidator;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Open Food Facts (product search) and Open Prices (prices recorded by
 * contributors, ODbL licence). Network only: nothing is stored.
 *
 * A line that cannot be read with certainty is dropped, never guessed (BR07).
 * The only identification sent is the generic User-Agent below.
 */
class OpenPricesSource implements PriceLookupSource
{
    public const USER_AGENT = 'recettIA-student-project/0.1';

    private const SEARCH_URL = 'https://search.openfoodfacts.org/search';

    private const PRICES_URL = 'https://prices.openfoodfacts.org/api/v1/prices';

    private const PRODUCT_URL = 'https://prices.openfoodfacts.org/products/';

    private const TIMEOUT_SECONDS = 8;

    // How many recent prices are read to find a usable one.
    private const PRICE_PAGE_SIZE = 10;

    // How many recent prices of a category are read to list its products (one request).
    private const CATEGORY_PAGE_SIZE = 50;

    // A category tag as Open Food Facts writes it: language, colon, lowercase words.
    private const CATEGORY_TAG_PATTERN = '/^[a-z]{2}:[a-z0-9-]{1,80}$/D';

    private const MAX_CATEGORY_TAGS = 40;

    /**
     * @return list<ProductCandidate>
     */
    public function findProducts(string $query, int $limit = 10): array
    {
        $response = $this->get(self::SEARCH_URL, [
            'q' => $query,
            'page_size' => $limit,
            // "categories" (canonical tags), not "categories_tags": the search service leaves that one empty.
            'fields' => 'code,product_name,brands,quantity,categories',
        ], 'Open Food Facts search');

        $hits = $response->json('hits');

        if (! is_array($hits)) {
            throw PriceSourceUnavailable::unexpectedResponse('Open Food Facts search');
        }

        $candidates = [];

        foreach ($hits as $hit) {
            $candidate = $this->candidateFrom($hit);

            if ($candidate !== null) {
                $candidates[] = $candidate;
            }
        }

        return array_slice($candidates, 0, $limit);
    }

    /**
     * One request on the latest Belgian prices of the category: the products are read
     * from the price lines themselves, the most recent line of a product first.
     * Only the category filter works there: a filter on the product name is ignored.
     *
     * @return list<ProductCandidate>
     */
    public function belgianProductsInCategory(string $categoryTag, int $limit = 10): array
    {
        if ($limit < 1 || preg_match(self::CATEGORY_TAG_PATTERN, $categoryTag) !== 1) {
            return [];
        }

        $response = $this->get(self::PRICES_URL, [
            'location__osm_address_country_code' => 'BE',
            'product__categories_tags__contains' => $categoryTag,
            'price_is_discounted' => 'false',
            'order_by' => '-date,-created',
            'size' => self::CATEGORY_PAGE_SIZE,
        ], 'Open Prices');

        $items = $response->json('items');

        if (! is_array($items) || ! array_is_list($items)) {
            throw PriceSourceUnavailable::unexpectedResponse('Open Prices');
        }

        $candidates = [];

        foreach ($items as $item) {
            $candidate = $this->candidateFromPrice($item);

            // The first line of a product is its most recent one: later lines are not read.
            if ($candidate !== null && ! array_key_exists($candidate->code, $candidates)) {
                $candidates[$candidate->code] = $candidate;
            }

            if (count($candidates) === $limit) {
                break;
            }
        }

        return array_values($candidates);
    }

    public function latestBelgianPrice(string $productCode): ?PriceObservation
    {
        // The request is filtered on Belgium: a line with no readable country is Belgian too.
        return $this->latestObservation($productCode, ['location__osm_address_country_code' => 'BE'], 'BE');
    }

    public function latestPrice(string $productCode): ?PriceObservation
    {
        return $this->latestObservation($productCode, [], null);
    }

    /**
     * The most recent usable price among the latest lines of a product.
     *
     * @param  array<string, string>  $filters  Added to the request, for example a country.
     * @param  string|null  $defaultCountry  The country of a line that does not say it, when the request filtered on one.
     */
    private function latestObservation(string $productCode, array $filters, ?string $defaultCountry): ?PriceObservation
    {
        $response = $this->get(self::PRICES_URL, [
            'product_code' => $productCode,
            ...$filters,
            // A promotion is not the usual price of an ingredient.
            'price_is_discounted' => 'false',
            'order_by' => '-date,-created',
            'size' => self::PRICE_PAGE_SIZE,
        ], 'Open Prices');

        $items = $response->json('items');

        if (! is_array($items)) {
            throw PriceSourceUnavailable::unexpectedResponse('Open Prices');
        }

        $latest = null;

        foreach ($items as $item) {
            $observation = $this->observationFrom($productCode, $item, $defaultCountry);

            // The order asked from the API is not trusted: the latest date wins here too.
            if ($observation !== null && ($latest === null || $observation->observedOn->greaterThan($latest->observedOn))) {
                $latest = $observation;
            }
        }

        return $latest;
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function get(string $url, array $query, string $source): Response
    {
        try {
            $response = Http::withUserAgent(self::USER_AGENT)
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($url, $query);
        } catch (ConnectionException $exception) {
            throw PriceSourceUnavailable::unreachable($source, $exception);
        }

        if ($response->failed()) {
            throw PriceSourceUnavailable::httpError($source, $response->status());
        }

        return $response;
    }

    private function candidateFrom(mixed $hit): ?ProductCandidate
    {
        if (! is_array($hit)) {
            return null;
        }

        $code = $this->text($hit['code'] ?? null);
        $name = $this->text($hit['product_name'] ?? null);

        // Digits only: the code ends up in a URL, and nothing else is a barcode.
        if ($code === null || $name === null || preg_match('/^\d{6,20}$/', $code) !== 1) {
            return null;
        }

        return new ProductCandidate(
            $code,
            $name,
            $this->brandFrom($hit['brands'] ?? null),
            $this->text($hit['quantity'] ?? null),
            $this->categoriesFrom($hit['categories'] ?? null),
        );
    }

    /**
     * A product read from a price line: the line carries a copy of the product's
     * data, with its category tags under another name than the search uses.
     */
    private function candidateFromPrice(mixed $item): ?ProductCandidate
    {
        if (! is_array($item) || ($item['price_is_discounted'] ?? false) === true) {
            return null;
        }

        $product = is_array($item['product'] ?? null) ? $item['product'] : [];

        return $this->candidateFrom([
            'code' => $item['product_code'] ?? null,
            'product_name' => $this->text($product['product_name'] ?? null) ?? $item['product_name'] ?? null,
            'brands' => $product['brands'] ?? null,
            'quantity' => $product['quantity'] ?? null,
            'categories' => $product['categories_tags'] ?? null,
        ]);
    }

    /**
     * Category tags in the order received, general to specific. Only texts shaped
     * like a tag are kept, without duplicates: they come from an external database.
     *
     * @return list<string>
     */
    private function categoriesFrom(mixed $categories): array
    {
        if (! is_array($categories) || ! array_is_list($categories)) {
            return [];
        }

        $tags = [];

        foreach ($categories as $tag) {
            if (is_string($tag) && preg_match(self::CATEGORY_TAG_PATTERN, $tag) === 1 && ! in_array($tag, $tags, true)) {
                $tags[] = $tag;
            }

            if (count($tags) === self::MAX_CATEGORY_TAGS) {
                break;
            }
        }

        return $tags;
    }

    /**
     * Brands come as a list with a language prefix ("xx:Brand"), or as one text.
     */
    private function brandFrom(mixed $brands): ?string
    {
        $list = is_array($brands) ? $brands : [$brands];
        $names = [];

        foreach ($list as $brand) {
            $name = $this->text($brand);

            if ($name !== null) {
                $names[] = (string) preg_replace('/^[a-z]{2,3}:/i', '', $name);
            }
        }

        $names = array_values(array_filter($names, fn (string $name): bool => $name !== ''));

        return $names === [] ? null : implode(', ', $names);
    }

    private function observationFrom(string $productCode, mixed $item, ?string $defaultCountry): ?PriceObservation
    {
        if (! is_array($item) || ($item['price_is_discounted'] ?? false) === true) {
            return null;
        }

        if (! is_string($item['currency'] ?? null) || strtoupper($item['currency']) !== 'EUR') {
            return null;
        }

        $date = $this->dateFrom($item['date'] ?? null);
        $price = $this->decimal($item['price'] ?? null)?->toScale(2, RoundingMode::HalfUp);

        if ($date === null || $price === null || ! $price->isPositive()) {
            return null;
        }

        $product = is_array($item['product'] ?? null) ? $item['product'] : [];
        $package = $this->packageFor($item['price_per'] ?? null, $product);

        if ($package === null) {
            return null;
        }

        return new PriceObservation(
            productCode: $productCode,
            productName: $this->text($product['product_name'] ?? null) ?? $this->text($item['product_name'] ?? null) ?? $productCode,
            price: $price->toString(),
            currency: 'EUR',
            packageSize: $package['size'],
            packageUnit: $package['unit'],
            observedOn: $date,
            location: $this->locationFrom($item['location'] ?? null),
            productUrl: self::PRODUCT_URL.$productCode,
            countryCode: $this->countryFrom($item['location'] ?? null) ?? $defaultCountry,
        );
    }

    /**
     * The pack the price is for. A price "per kilo" or "per litre" is for 1 kg or
     * 1 l; a price per item (or a plain product price) is for the product's own
     * size, and without a readable size the line is dropped.
     *
     * @param  array<mixed>  $product
     * @return array{size: string, unit: string}|null
     */
    private function packageFor(mixed $pricePer, array $product): ?array
    {
        return match (true) {
            $pricePer === 'KILOGRAM' => ['size' => '1', 'unit' => 'kg'],
            $pricePer === 'LITER' => ['size' => '1', 'unit' => 'l'],
            $pricePer === null || $pricePer === 'UNIT' => $this->productSize($product),
            default => null,
        };
    }

    /**
     * @param  array<mixed>  $product
     * @return array{size: string, unit: string}|null
     */
    private function productSize(array $product): ?array
    {
        $unit = $this->text($product['product_quantity_unit'] ?? null);

        return $this->package($this->decimal($product['product_quantity'] ?? null), $unit)
            ?? $this->packageFromText($this->text($product['quantity'] ?? null));
    }

    /**
     * Reads "250 g", "1,5 kg" or "33cl". A multipack such as "6 x 33 cl" is
     * ambiguous and is not read.
     *
     * @return array{size: string, unit: string}|null
     */
    private function packageFromText(?string $quantity): ?array
    {
        if ($quantity === null || preg_match('/^(\d+(?:[.,]\d+)?)\s*([a-z]+)$/i', $quantity, $matches) !== 1) {
            return null;
        }

        return $this->package($this->decimal(str_replace(',', '.', $matches[1])), $matches[2]);
    }

    /**
     * @return array{size: string, unit: string}|null
     */
    private function package(?BigDecimal $size, ?string $unit): ?array
    {
        $unit = $unit === null ? null : strtolower($unit);

        // "piece" is never read from a printed quantity: it would be a guess.
        if ($size === null || ! $size->isPositive() || $unit === null || $unit === 'piece' || ! in_array($unit, RecipeAnalysisValidator::ALLOWED_UNITS, true)) {
            return null;
        }

        return ['size' => $size->strippedOfTrailingZeros()->toString(), 'unit' => $unit];
    }

    /**
     * Open Prices sends prices as JSON numbers: a float is turned into its
     * shortest decimal text, with no arithmetic on it.
     */
    private function decimal(mixed $value): ?BigDecimal
    {
        try {
            return match (true) {
                is_int($value) => BigDecimal::of($value),
                is_float($value) => BigDecimal::fromFloatShortest($value),
                is_string($value) && preg_match('/^\d+(?:\.\d+)?$/', trim($value)) === 1 => BigDecimal::of(trim($value)),
                default => null,
            };
        } catch (MathException) {
            return null;
        }
    }

    private function dateFrom(mixed $date): ?CarbonImmutable
    {
        if (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}/', $date) !== 1) {
            return null;
        }

        $day = substr($date, 0, 10);

        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $day);
        } catch (InvalidArgumentException) {
            return null;
        }

        // 2026-02-31 would silently become 3 March: it is not a date.
        return $parsed?->toDateString() === $day ? $parsed : null;
    }

    /**
     * The country of a price line: 2 letters, in capitals. Anything else is not a country code.
     */
    private function countryFrom(mixed $location): ?string
    {
        $code = is_array($location) ? ($location['osm_address_country_code'] ?? null) : null;

        return is_string($code) && preg_match('/^[A-Za-z]{2}$/D', $code) === 1 ? strtoupper($code) : null;
    }

    private function locationFrom(mixed $location): ?string
    {
        if (! is_array($location)) {
            return null;
        }

        $name = $this->text($location['osm_name'] ?? null);
        $city = $this->text($location['osm_address_city'] ?? null);
        $parts = array_values(array_unique(array_filter([$name, $city])));

        return $parts === [] ? null : implode(', ', $parts);
    }

    /**
     * A short single-line text, or null when there is none.
     */
    private function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = Str::limit(trim((string) preg_replace('/\s+/u', ' ', (string) $value)), 150, '...');

        return $text === '' ? null : $text;
    }
}
