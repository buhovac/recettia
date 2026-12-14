<?php

namespace App\Services\FoodCost;

use InvalidArgumentException;

/**
 * Two units that measure different things (grams and millilitres, for example).
 * No density is assumed: the chef fixes the unit instead.
 */
class IncompatibleUnits extends InvalidArgumentException
{
    public static function between(string $from, string $to): self
    {
        return new self("Cannot convert {$from} to {$to}.");
    }
}
