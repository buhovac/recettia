<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * Period shown on the AI cost dashboard. Today counts as the last day.
 */
enum AiUsagePeriod: string
{
    case Week = '7d';
    case Month = '30d';
    case All = 'all';

    /**
     * Start of the first day of the period. Null means no lower bound.
     */
    public function startsAt(): ?CarbonImmutable
    {
        return match ($this) {
            self::Week => CarbonImmutable::today()->subDays(6),
            self::Month => CarbonImmutable::today()->subDays(29),
            self::All => null,
        };
    }
}
