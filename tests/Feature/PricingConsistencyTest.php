<?php

use App\Services\Pricing\TierPricing;

/*
 * /tarifs, D-005 and the README must show the same numbers. The page reads
 * TierPricing; here the documents are compared with what it computes.
 */

beforeEach(function () {
    config(['services.openrouter.quota_monthly' => 20, 'services.openrouter.quota_monthly_pro' => 200]);
});

/** One document on one line, without table padding or bold marks. */
function documentText(string $path): string
{
    return (string) preg_replace('/\s+/', ' ', str_replace('**', '', (string) file_get_contents(base_path($path))));
}

function french(string $amount): string
{
    return str_replace('.', ',', $amount);
}

test('the formula gives the Pro price step by step', function () {
    $pricing = app(TierPricing::class)->toArray();

    expect($pricing['tiers'][0]['price_eur'])->toBe('0.00')
        ->and($pricing['tiers'][0]['worst_cost_usd'])->toBe('0.04')
        ->and($pricing['tiers'][1]['worst_cost_usd'])->toBe('0.40')
        ->and($pricing['tiers'][1]['worst_cost_eur'])->toBe('0.36')
        ->and($pricing['calculation'])->toMatchArray([
            'average_unit_cost_usd' => '0.0010375',
            'fixed_share_eur' => '0.60',
            'cost_eur' => '0.96',
            'exact_price_eur' => '3.20',
            'price_eur' => '3.50',
            'real_margin_pct' => '72.6',
        ]);
});

test('rounding up keeps the real margin at or above the target', function (int $proQuota) {
    config(['services.openrouter.quota_monthly_pro' => $proQuota]);
    $c = app(TierPricing::class)->toArray()['calculation'];

    // From the price itself, not from the displayed margin, which is rounded.
    $margin = ((float) $c['price_eur'] - (float) $c['cost_eur']) / (float) $c['price_eur'] * 100;

    expect($margin)->toBeGreaterThanOrEqual(TierPricing::MARGIN_PCT - 1e-9)
        ->and((float) $c['price_eur'] - (float) $c['exact_price_eur'])->toBeLessThan((float) TierPricing::ROUNDING_EUR);
    // 250 calls give exactly 3.50: an exact multiple is not rounded further.
})->with([0, 1, 20, 200, 250, 251, 1000]);

test('D-005 has the numbers of the page', function () {
    $document = documentText('docs/decisions/D-005-offres-et-prix.md');
    ['tiers' => $tiers, 'unit_costs' => $unitCosts, 'calculation' => $c] = app(TierPricing::class)->toArray();
    $c = array_map(fn (string|int $value): string => french((string) $value), $c);
    $share = french((string) ($c['margin_pct'] / 100)).'0';

    foreach ($tiers as $tier) {
        expect($document)
            ->toContain("| {$tier['label']} | {$tier['quota']} | ".french($tier['price_eur']).' € |')
            ->toContain("| {$tier['label']} | ".french($tier['typical_cost_usd']).' $ | '.french($tier['worst_cost_usd']).' $ | '.french($tier['worst_cost_eur']).' € |');
    }

    foreach ($unitCosts as $cost) {
        expect($document)->toContain("| {$cost['label']} | ".french($cost['cost_usd']).' $ |');
    }

    $pro = array_map(fn (string|int $value): string => french((string) $value), $tiers[1]);

    expect($document)
        ->toContain("÷ 4 = {$c['average_unit_cost_usd']} \$")
        ->toContain("| `frais_fixes` | {$c['fixed_monthly_eur']} € par mois |")
        ->toContain("| `utilisateurs_pro` | {$c['paying_users']} |")
        ->toContain("| `marge` | {$c['margin_pct']} % |")
        ->toContain("{$pro['quota']} × {$c['highest_unit_cost_usd']} \$ = {$pro['worst_cost_usd']} \$, puis {$pro['worst_cost_usd']} × {$c['usd_to_eur']} = {$pro['worst_cost_eur']} €")
        ->toContain("{$c['fixed_monthly_eur']} ÷ {$c['paying_users']} = {$c['fixed_share_eur']} €")
        ->toContain("{$pro['worst_cost_eur']} + {$c['fixed_share_eur']} = {$c['cost_eur']} €")
        ->toContain("{$c['cost_eur']} ÷ (1 − {$share}) = {$c['exact_price_eur']} €")
        ->toContain("Arrondi au multiple supérieur de {$c['rounding_eur']} € : {$c['price_eur']} € par mois")
        ->toContain("÷ {$c['price_eur']} = {$c['real_margin_pct']} %");
});

test('the README has the numbers of the page', function () {
    $readme = documentText('README.md');
    ['tiers' => [$free, $pro], 'calculation' => $c] = app(TierPricing::class)->toArray();

    expect($readme)
        ->toContain("| Free tier: AI calls per month | `AI_QUOTA_MONTHLY` | {$free['quota']} |")
        ->toContain("| Pro tier: AI calls per month | `AI_QUOTA_MONTHLY_PRO` | {$pro['quota']} |")
        ->toContain("| {$free['quota']} × \${$c['highest_unit_cost_usd']} | \${$free['worst_cost_usd']} |")
        ->toContain("| {$pro['quota']} × \${$c['highest_unit_cost_usd']} | \${$pro['worst_cost_usd']} |")
        ->toContain("| {$c['price_eur']} € |")
        ->toContain("| {$c['real_margin_pct']} % |");
});
