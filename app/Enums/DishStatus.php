<?php

namespace App\Enums;

/**
 * Where a dish stands in "My recipes". A dish is saved as a draft; it becomes
 * validated once the chef has confirmed its allergens (BR03).
 */
enum DishStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';

    /**
     * French label shown to the chef.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Validated => 'Validée',
        };
    }
}
