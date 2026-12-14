<?php

namespace App\Services\FoodCost;

use Brick\Math\BigDecimal;

/**
 * The cost of one recipe line. `grossQuantity` includes waste and is in the
 * line's own unit; `cost` is null when the line cannot be priced.
 */
readonly class LineCost
{
    public function __construct(
        public ?int $recipeItemId,
        public string $name,
        public LineCostStatus $status,
        public BigDecimal $grossQuantity,
        public string $unit,
        public ?BigDecimal $cost,
    ) {}
}
