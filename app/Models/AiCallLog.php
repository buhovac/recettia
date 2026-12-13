<?php

namespace App\Models;

use App\Enums\AiCallOutcome;
use Database\Factories\AiCallLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $feature
 * @property string $provider
 * @property string $model
 * @property int $tokens_in
 * @property int $tokens_out
 * @property string|null $cost_usd
 * @property int $duration_ms
 * @property AiCallOutcome $outcome
 * @property string|null $error
 * @property bool $is_fake
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'feature', 'provider', 'model', 'tokens_in', 'tokens_out', 'cost_usd', 'duration_ms', 'outcome', 'error', 'is_fake'])]
class AiCallLog extends Model
{
    /** @use HasFactory<AiCallLogFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Calls that count toward the user's quota.
     *
     * @param  Builder<AiCallLog>  $query
     */
    public function scopeConsumingQuota(Builder $query): void
    {
        $query->whereIn('outcome', array_filter(
            AiCallOutcome::cases(),
            fn (AiCallOutcome $outcome): bool => $outcome->consumesQuota(),
        ));
    }

    /**
     * Calls to the real provider: the only ones that cost money or use quota.
     *
     * @param  Builder<AiCallLog>  $query
     */
    public function scopeReal(Builder $query): void
    {
        $query->where('is_fake', false);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tokens_in' => 'integer',
            'tokens_out' => 'integer',
            'cost_usd' => 'decimal:8',
            'duration_ms' => 'integer',
            'outcome' => AiCallOutcome::class,
            'is_fake' => 'boolean',
        ];
    }
}
