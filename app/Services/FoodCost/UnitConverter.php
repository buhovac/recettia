<?php

namespace App\Services\FoodCost;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;

/**
 * Converts quantities between the units the analysis allows
 * (RecipeAnalysisValidator::ALLOWED_UNITS): mass, volume and pieces.
 */
class UnitConverter
{
    public const SCALE = 10;

    /**
     * Each unit as a multiple of its base unit: g, ml or piece.
     *
     * @var array<string, array{string, string}>
     */
    private const UNITS = [
        'g' => ['g', '1'],
        'kg' => ['g', '1000'],
        'ml' => ['ml', '1'],
        'cl' => ['ml', '10'],
        'l' => ['ml', '1000'],
        'piece' => ['piece', '1'],
    ];

    public function canConvert(string $from, string $to): bool
    {
        return isset(self::UNITS[$from], self::UNITS[$to])
            && self::UNITS[$from][0] === self::UNITS[$to][0];
    }

    /**
     * @throws IncompatibleUnits
     */
    public function convert(BigNumber|int|string $quantity, string $from, string $to): BigDecimal
    {
        if (! $this->canConvert($from, $to)) {
            throw IncompatibleUnits::between($from, $to);
        }

        return BigDecimal::of($quantity)
            ->multipliedBy(self::UNITS[$from][1])
            ->dividedBy(self::UNITS[$to][1], self::SCALE, RoundingMode::HalfUp);
    }
}
