<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['dish_id', 'allergen_code', 'source_ingredients'])]
class DishAllergen extends Model
{
    /** @return BelongsTo<Dish, $this> */
    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source_ingredients' => 'array',
        ];
    }
}
