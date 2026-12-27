<?php

namespace App\Services\Pricing;

use App\Enums\Tier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The indicative price of each tier, computed from observed AI costs (O6).
 *
 * The one source for the numbers of D-005 and of the /tarifs page: change a
 * constant here, then D-005 and the README (PricingConsistencyTest compares them).
 * Amounts are decimal strings, never floats.
 */
class TierPricing
{
    /** Observed cost of one call, in USD. Sources in D-005. */
    public const UNIT_COSTS_USD = [
        'Recette courte (6 ingrédients)' => '0.00015',
        'Recette longue (13 ingrédients)' => '0.0006',
        'Facture en PDF (1 page)' => '0.0014',
        'Facture en photo' => '0.002',
    ];

    /** Assumption: euros for one US dollar. */
    public const USD_TO_EUR = '0.90';

    /** Assumption: server (5 €) and domain (1 €), per month. */
    public const FIXED_MONTHLY_EUR = '6.00';

    /** Assumption: Pro users who share the fixed cost. */
    public const PAYING_USERS = 10;

    /** Target margin, in percent of the price. */
    public const MARGIN_PCT = 70;

    /** The price is rounded up to a multiple of this amount, so the real margin never falls below the target. */
    public const ROUNDING_EUR = '0.50';

    public function highestUnitCostUsd(): BigDecimal
    {
        return BigDecimal::max(...array_values(self::UNIT_COSTS_USD));
    }

    public function averageUnitCostUsd(): BigDecimal
    {
        return BigDecimal::sum(...array_values(self::UNIT_COSTS_USD))
            ->dividedBy(count(self::UNIT_COSTS_USD), 7, RoundingMode::HalfUp);
    }

    /**
     * Every figure of the page: the tiers, then the Pro price step by step.
     *
     * @return array{
     *     tiers: list<array{value: string, label: string, quota: int, price_eur: string, worst_cost_usd: string, typical_cost_usd: string, worst_cost_eur: string}>,
     *     unit_costs: list<array{label: string, cost_usd: string}>,
     *     calculation: array{highest_unit_cost_usd: string, average_unit_cost_usd: string, usd_to_eur: string, fixed_monthly_eur: string, paying_users: int, fixed_share_eur: string, margin_pct: int, rounding_eur: string, cost_eur: string, exact_price_eur: string, price_eur: string, real_margin_pct: string}
     * }
     */
    public function toArray(): array
    {
        $fixedShare = BigDecimal::of(self::FIXED_MONTHLY_EUR)->dividedBy(self::PAYING_USERS, 2, RoundingMode::HalfUp);
        $cost = $this->worstCostEur(Tier::Pro)->plus($fixedShare);
        $exactPrice = $cost->multipliedBy(100)->dividedBy(100 - self::MARGIN_PCT, 4, RoundingMode::HalfUp);
        $price = $exactPrice
            ->dividedBy(self::ROUNDING_EUR, 0, RoundingMode::Up)
            ->multipliedBy(self::ROUNDING_EUR);
        $realMargin = $price->isZero()
            ? BigDecimal::zero()
            : $price->minus($cost)->multipliedBy(100)->dividedBy($price, 1, RoundingMode::HalfUp);

        return [
            'tiers' => array_map(fn (Tier $tier): array => [
                ...$tier->toOption(),
                'quota' => $tier->monthlyQuota(),
                'price_eur' => self::text($tier === Tier::Pro ? $price : BigDecimal::zero()),
                'worst_cost_usd' => self::text($this->highestUnitCostUsd()->multipliedBy($tier->monthlyQuota())),
                'typical_cost_usd' => self::text($this->averageUnitCostUsd()->multipliedBy($tier->monthlyQuota())),
                'worst_cost_eur' => self::text($this->worstCostEur($tier)),
            ], Tier::cases()),
            'unit_costs' => array_map(
                fn (string $label, string $cost): array => ['label' => $label, 'cost_usd' => $cost],
                array_keys(self::UNIT_COSTS_USD),
                array_values(self::UNIT_COSTS_USD),
            ),
            'calculation' => [
                'highest_unit_cost_usd' => self::text($this->highestUnitCostUsd()),
                'average_unit_cost_usd' => self::text($this->averageUnitCostUsd()),
                'usd_to_eur' => self::USD_TO_EUR,
                'fixed_monthly_eur' => self::FIXED_MONTHLY_EUR,
                'paying_users' => self::PAYING_USERS,
                'fixed_share_eur' => self::text($fixedShare),
                'margin_pct' => self::MARGIN_PCT,
                'rounding_eur' => self::ROUNDING_EUR,
                'cost_eur' => self::text($cost),
                'exact_price_eur' => self::text($exactPrice),
                'price_eur' => self::text($price),
                'real_margin_pct' => $realMargin->strippedOfTrailingZeros()->toString(),
            ],
        ];
    }

    private function worstCostEur(Tier $tier): BigDecimal
    {
        return $this->highestUnitCostUsd()
            ->multipliedBy($tier->monthlyQuota())
            ->multipliedBy(self::USD_TO_EUR);
    }

    /**
     * At least two decimals, and no useless zero after them.
     */
    private static function text(BigDecimal $amount): string
    {
        $short = $amount->strippedOfTrailingZeros();

        return $short->toScale(max(2, $short->getScale()))->toString();
    }
}
