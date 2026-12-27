<?php

namespace App\Enums;

/**
 * What a user may spend on AI calls (O6, D-005). Nothing is sold: an admin
 * changes the tier by hand. Both tiers open the same features.
 */
enum Tier: string
{
    case Free = 'free';
    case Pro = 'pro';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Pro => 'Pro',
        };
    }

    /**
     * AI calls per calendar month, recipes and invoices together.
     */
    public function monthlyQuota(): int
    {
        return max(0, config()->integer(match ($this) {
            self::Free => 'services.openrouter.quota_monthly',
            self::Pro => 'services.openrouter.quota_monthly_pro',
        }));
    }

    /**
     * Shape sent to the pages.
     *
     * @return array{value: string, label: string}
     */
    public function toOption(): array
    {
        return ['value' => $this->value, 'label' => $this->label()];
    }
}
