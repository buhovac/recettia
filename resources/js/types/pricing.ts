/** Amounts are decimal strings computed by the server (TierPricing). */
export type PricingTier = {
    value: string;
    label: string;
    quota: number;
    price_eur: string;
    worst_cost_usd: string;
    typical_cost_usd: string;
    worst_cost_eur: string;
};

export type PricingUnitCost = { label: string; cost_usd: string };

export type PricingCalculation = {
    highest_unit_cost_usd: string;
    average_unit_cost_usd: string;
    usd_to_eur: string;
    fixed_monthly_eur: string;
    paying_users: number;
    fixed_share_eur: string;
    margin_pct: number;
    rounding_eur: string;
    cost_eur: string;
    exact_price_eur: string;
    price_eur: string;
    real_margin_pct: string;
};
