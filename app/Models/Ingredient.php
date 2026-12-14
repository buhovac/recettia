<?php

namespace App\Models;

use App\Enums\PriceSource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A priced ingredient of the chef's price list. The price is for one pack:
 * `price` euros for `purchase_quantity` of `unit` (for example 2.19 for 250 g).
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $unit
 * @property string $purchase_quantity
 * @property string $price
 * @property PriceSource $price_source
 * @property Carbon|null $price_observed_at
 * @property string|null $supplier
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'name', 'unit', 'purchase_quantity', 'price', 'price_source', 'price_observed_at', 'supplier'])]
class Ingredient extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<RecipeItem, $this> */
    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'purchase_quantity' => 'decimal:3',
            'price_source' => PriceSource::class,
            'price_observed_at' => 'datetime',
        ];
    }
}
