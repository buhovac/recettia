<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['weekly_menu_id', 'name', 'position'])]
class MenuSection extends Model
{
    /** @return BelongsTo<WeeklyMenu, $this> */
    public function weeklyMenu(): BelongsTo
    {
        return $this->belongsTo(WeeklyMenu::class);
    }

    /** @return BelongsToMany<Dish, $this> */
    public function dishes(): BelongsToMany
    {
        return $this->belongsToMany(Dish::class)->withPivot('position')->withTimestamps()->orderByPivot('position');
    }
}
