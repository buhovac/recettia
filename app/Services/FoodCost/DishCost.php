<?php

namespace App\Services\FoodCost;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The cost of a dish. Amounts keep their full precision here; toArray() rounds
 * them for display only.
 *
 * When a line has no price, the totals cover the known lines only and
 * `complete` is false (BR13); no selling price is suggested from them.
 */
readonly class DishCost
{
    /**
     * @param  list<LineCost>  $lines
     */
    public function __construct(
        public array $lines,
        public BigDecimal $knownTotal,
        public bool $complete,
        public ?BigDecimal $costPerPortion,
        public ?BigDecimal $sellingPrice,
        public ?BigDecimal $foodCostRatio,
    ) {}

    /**
     * @return array{
     *     lines: list<array{recipe_item_id: int|null, name: string, status: string, gross_quantity: string, unit: string, cost: string|null}>,
     *     known_total: string,
     *     complete: bool,
     *     cost_per_portion: string|null,
     *     selling_price: string|null,
     *     food_cost_ratio: string|null
     * }
     */
    public function toArray(): array
    {
        return [
            'lines' => array_map(fn (LineCost $line): array => [
                'recipe_item_id' => $line->recipeItemId,
                'name' => $line->name,
                'status' => $line->status->value,
                'gross_quantity' => (string) $line->grossQuantity->toScale(3, RoundingMode::HalfUp),
                'unit' => $line->unit,
                'cost' => self::money($line->cost),
            ], $this->lines),
            'known_total' => (string) $this->knownTotal->toScale(2, RoundingMode::HalfUp),
            'complete' => $this->complete,
            'cost_per_portion' => self::money($this->costPerPortion),
            'selling_price' => self::money($this->sellingPrice),
            'food_cost_ratio' => $this->foodCostRatio === null
                ? null
                : (string) $this->foodCostRatio->toScale(4, RoundingMode::HalfUp),
        ];
    }

    private static function money(?BigDecimal $amount): ?string
    {
        return $amount === null ? null : (string) $amount->toScale(2, RoundingMode::HalfUp);
    }
}
