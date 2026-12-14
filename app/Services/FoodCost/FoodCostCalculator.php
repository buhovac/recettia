<?php

namespace App\Services\FoodCost;

use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\RecipeItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Food cost of a dish, computed in code only (BR08). The formulas are the
 * README's, with waste_pct and target_margin stored as percentages. For
 * waste_pct the README says so (BR06); for target_margin it is an assumption,
 * not yet confirmed by stage 1, which created the column:
 *
 *   gross_qty        = net_qty / (1 - waste_pct / 100)
 *   item_cost        = gross_qty in the price unit / purchase_quantity × price
 *   cost_per_portion = Σ item_cost / portions
 *   selling_price    = cost_per_portion / (1 - target_margin / 100)
 *   food_cost_ratio  = cost_per_portion / selling_price
 *
 * A line without a price is never guessed (BR07): it is reported as missing
 * and the dish cost is incomplete (BR13).
 */
class FoodCostCalculator
{
    private const SCALE = UnitConverter::SCALE;

    public function __construct(private UnitConverter $units) {}

    /**
     * Load `recipeItems.ingredient` first: each line reads its ingredient.
     */
    public function forDish(Dish $dish): DishCost
    {
        $lines = array_values($dish->recipeItems
            ->map(fn (RecipeItem $item): LineCost => $this->forItem($item))
            ->all());

        $knownTotal = array_reduce(
            $lines,
            fn (BigDecimal $sum, LineCost $line): BigDecimal => $line->cost === null ? $sum : $sum->plus($line->cost),
            BigDecimal::zero(),
        );

        $complete = $lines !== []
            && array_all($lines, fn (LineCost $line): bool => $line->status === LineCostStatus::Priced);

        $costPerPortion = $dish->portions !== null && $dish->portions > 0
            ? $knownTotal->dividedBy($dish->portions, self::SCALE, RoundingMode::HalfUp)
            : null;

        $sellingPrice = $complete && $costPerPortion !== null
            ? $this->sellingPrice($costPerPortion, $dish->target_margin)
            : null;

        // A selling price exists only when the cost per portion does.
        $foodCostRatio = $sellingPrice !== null && $sellingPrice->isPositive()
            ? $costPerPortion->dividedBy($sellingPrice, self::SCALE, RoundingMode::HalfUp)
            : null;

        return new DishCost($lines, $knownTotal, $complete, $costPerPortion, $sellingPrice, $foodCostRatio);
    }

    public function forItem(RecipeItem $item): LineCost
    {
        $net = BigDecimal::of($item->quantity);

        if ($net->isNegativeOrZero()) {
            throw new InvalidArgumentException('A recipe quantity must be greater than zero (BR05).');
        }

        // The database default is 0: a model created in memory may not have it yet.
        $waste = $this->fraction($item->waste_pct ?? '0', 'Waste');
        $gross = $net->dividedBy(BigDecimal::one()->minus($waste), self::SCALE, RoundingMode::HalfUp);

        $line = fn (LineCostStatus $status, ?BigDecimal $cost = null): LineCost => new LineCost(
            $item->id, $item->raw_name, $status, $gross, $item->unit, $cost,
        );

        $ingredient = $item->ingredient;

        if ($ingredient === null) {
            return $line(LineCostStatus::MissingPrice);
        }

        if (! $this->units->canConvert($item->unit, $ingredient->unit)) {
            return $line(LineCostStatus::UnitMismatch);
        }

        return $line(LineCostStatus::Priced, $this->cost($gross, $item->unit, $ingredient));
    }

    private function cost(BigDecimal $gross, string $unit, Ingredient $ingredient): BigDecimal
    {
        // The database default is 1: a model created in memory may not have it yet.
        $packSize = BigDecimal::of($ingredient->purchase_quantity ?? '1');

        if ($packSize->isNegativeOrZero()) {
            throw new InvalidArgumentException('A purchase quantity must be greater than zero.');
        }

        return $this->units->convert($gross, $unit, $ingredient->unit)
            ->dividedBy($packSize, self::SCALE, RoundingMode::HalfUp)
            ->multipliedBy($ingredient->price);
    }

    private function sellingPrice(BigDecimal $costPerPortion, ?string $targetMargin): ?BigDecimal
    {
        if ($targetMargin === null) {
            return null;
        }

        $margin = $this->fraction($targetMargin, 'Target margin');

        return $costPerPortion->dividedBy(BigDecimal::one()->minus($margin), self::SCALE, RoundingMode::HalfUp);
    }

    /**
     * A percentage from 0 (included) to 100 (excluded), as a fraction (BR06).
     */
    private function fraction(string $percent, string $name): BigDecimal
    {
        $fraction = BigDecimal::of($percent)->dividedBy(100, self::SCALE, RoundingMode::HalfUp);

        if ($fraction->isNegative() || $fraction->isGreaterThanOrEqualTo(1)) {
            throw new InvalidArgumentException("{$name} must be at least 0 % and below 100 %.");
        }

        return $fraction;
    }
}
