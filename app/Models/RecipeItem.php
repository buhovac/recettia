<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Decimal columns are read as strings, as the decimal casts return them.
 *
 * @property int $id
 * @property int $dish_id
 * @property int|null $ingredient_id
 * @property string $raw_name
 * @property string $quantity
 * @property string $unit
 * @property string $waste_pct
 * @property bool $needs_price
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['dish_id', 'ingredient_id', 'raw_name', 'quantity', 'unit', 'waste_pct', 'needs_price'])]
class RecipeItem extends Model
{
    /** @return BelongsTo<Dish, $this> */
    public function dish(): BelongsTo
    {
        return $this->belongsTo(Dish::class);
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'waste_pct' => 'decimal:2',
            'needs_price' => 'boolean',
        ];
    }
}
