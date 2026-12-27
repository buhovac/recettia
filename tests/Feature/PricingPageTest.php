<?php

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;

/*
 * Pages are rendered in the browser (no SSR): the data is checked through
 * Inertia, the wording and the absence of any order in the page source.
 */

function pricingSource(): string
{
    return (string) preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/pages/Pricing.vue')));
}

/**
 * @return list<string>
 */
function cookieNames(TestResponse $response): array
{
    return array_map(fn (Cookie $cookie): string => $cookie->getName(), $response->headers->getCookies());
}

test('guests and users see the two tiers', function (bool $loggedIn) {
    config(['services.openrouter.quota_monthly' => 20, 'services.openrouter.quota_monthly_pro' => 200]);

    if ($loggedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->get('/tarifs')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pricing')
            ->where('canRegister', true)
            ->has('tiers', 2)
            ->where('tiers.0.label', 'Free')
            ->where('tiers.0.quota', 20)
            ->where('tiers.0.price_eur', '0.00')
            ->where('tiers.1.label', 'Pro')
            ->where('tiers.1.quota', 200)
            ->where('tiers.1.price_eur', '3.00')
            ->where('quotaMessage', fn (string $message) => str_contains($message, 'quota mensuel')));
})->with(['guest' => [false], 'user' => [true]]);

test('the page says that nothing is sold', function () {
    expect(pricingSource())
        ->toContain('recettIA est un projet pédagogique : aucune vente, aucun paiement. Ces offres illustrent le calcul de prix à partir des coûts mesurés.')
        ->toContain('prix indicatif');
});

test('the page has nothing to order with: no form, no button, two links only', function () {
    $source = pricingSource();

    expect($source)
        ->not->toMatch('/<(form|button|input|select)\b/')
        ->not->toContain('<Form')
        ->not->toContain('useForm')
        ->not->toContain('@click')
        ->not->toContain('router.')
        ->not->toMatch('/commander|acheter|souscrire|s.abonner|payer/i')
        // Every styled button is a link, to the dashboard or to the registration.
        ->and(substr_count($source, '<Button'))->toBe(2)
        ->and(substr_count($source, 'as-child'))->toBe(2)
        ->and($source)->toContain('Retour au tableau de bord')
        ->and($source)->toContain('Créer un compte');
});

test('the page loads nothing from another site and has one h1', function () {
    expect(pricingSource())->not->toMatch('#(https?:)?//[a-z]#i')
        ->and(substr_count(pricingSource(), '<h1'))->toBe(1)
        ->and(pricingSource())->toContain('<main id="main"');
});

test('the page sets no other cookie than the landing page', function () {
    $home = cookieNames($this->get(route('home')));
    $pricing = cookieNames($this->get(route('pricing')));

    expect($pricing)->toEqualCanonicalizing($home)
        ->and($pricing)->toHaveCount(2)
        ->and($pricing)->toContain('XSRF-TOKEN', config('session.cookie'));
});

test('the landing page and the shared footer link to the page', function (string $file) {
    expect(file_get_contents(resource_path($file)))->toContain(':href="pricing()"');
})->with(['js/pages/Welcome.vue', 'js/components/LegalFooter.vue', 'js/components/dashboard/AnalysesCard.vue']);
