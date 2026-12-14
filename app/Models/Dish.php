<?php

namespace App\Models;

use App\Enums\DishStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Decimal columns are read as strings, as the decimal casts return them.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $recipe_text
 * @property int|null $portions
 * @property string|null $target_margin
 * @property DishStatus $status
 * @property Carbon|null $allergens_confirmed_at
 * @property bool $ai_generated
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int $recipe_items_count Only after withCount('recipeItems').
 * @property-read int $missing_prices_count Only after withCount('recipeItems as missing_prices_count').
 * @property-read int $allergens_count Only after withCount('allergens').
 */
#[Fillable(['user_id', 'name', 'recipe_text', 'portions', 'target_margin', 'status', 'allergens_confirmed_at', 'ai_generated'])]
class Dish extends Model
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

    /** @return HasMany<DishAllergen, $this> */
    public function allergens(): HasMany
    {
        return $this->hasMany(DishAllergen::class);
    }

    /** @return BelongsToMany<MenuSection, $this> */
    public function menuSections(): BelongsToMany
    {
        return $this->belongsToMany(MenuSection::class)->withPivot('position')->withTimestamps();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'portions' => 'integer',
            'status' => DishStatus::class,
            'target_margin' => 'decimal:2',
            'allergens_confirmed_at' => 'datetime',
            'ai_generated' => 'boolean',
        ];
    }
}
