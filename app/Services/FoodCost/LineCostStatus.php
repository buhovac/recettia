<?php

namespace App\Services\FoodCost;

enum LineCostStatus: string
{
    case Priced = 'priced';
    // No ingredient of the price list is linked to the line (BR07, BR13).
    case MissingPrice = 'missing_price';
    // The recipe and the price list measure the line differently (g against l, for example).
    case UnitMismatch = 'unit_mismatch';

    public function label(): string
    {
        return match ($this) {
            self::Priced => 'Prix connu',
            self::MissingPrice => 'Prix manquant',
            self::UnitMismatch => 'Unités incompatibles',
        };
    }
}
