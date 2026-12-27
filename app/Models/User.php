<?php

namespace App\Models;

use App\Enums\Tier;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property bool $is_admin
 * @property int|null $ai_quota_monthly
 * @property Tier $tier
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
// Email verification is disabled until SMTP is configured: without the MustVerifyEmail
// contract, the `verified` middleware lets every logged-in user through and no
// verification email is sent on registration. To re-enable, add back
// `implements MustVerifyEmail` (Illuminate\Contracts\Auth\MustVerifyEmail) and
// Features::emailVerification() in config/fortify.php.
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Same default as the database, so a model that was just created is not null.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_admin' => false,
        'tier' => 'free',
    ];

    /**
     * @return HasMany<AiCallLog, $this>
     */
    public function aiCallLogs(): HasMany
    {
        return $this->hasMany(AiCallLog::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
            'ai_quota_monthly' => 'integer',
            'tier' => Tier::class,
        ];
    }

    /** @return HasMany<Dish, $this> */
    public function dishes(): HasMany
    {
        return $this->hasMany(Dish::class);
    }

    /** @return HasMany<Ingredient, $this> */
    public function ingredients(): HasMany
    {
        return $this->hasMany(Ingredient::class);
    }

    /** @return HasMany<WeeklyMenu, $this> */
    public function weeklyMenus(): HasMany
    {
        return $this->hasMany(WeeklyMenu::class);
    }
}
