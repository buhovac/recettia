<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A menu of the chef. Once public, diners reach it through its QR code, whose
 * link holds the random qr_token, not the id, so menus cannot be guessed.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property Carbon|null $week_start
 * @property bool $is_public
 * @property string $qr_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int $sections_count Only after withCount('sections').
 */
#[Fillable(['user_id', 'name', 'week_start', 'is_public'])]
class WeeklyMenu extends Model
{
    protected static function booted(): void
    {
        static::creating(function (WeeklyMenu $menu): void {
            $menu->qr_token ??= Str::random(32);
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MenuSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(MenuSection::class)->orderBy('position');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'is_public' => 'boolean',
        ];
    }
}
