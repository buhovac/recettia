<?php

use App\Services\Pricing\TierPricing;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;

/**
 * The words of the page, on one line, so a line break in the source changes nothing.
 */
function legalText(): string
{
    $source = str_replace('&nbsp;', ' ', file_get_contents(resource_path('js/pages/Legal.vue')));

    return preg_replace('/\s+/', ' ', $source);
}

/*
 * Pages are rendered in the browser (no SSR), so the HTML the server sends
 * has no headings. The props are checked through Inertia; the headings and
 * anchors are checked in the page source.
 */

test('the legal route is named legal and is public', function () {
    expect(Route::has('legal'))->toBeTrue()
        ->and(route('legal', absolute: false))->toBe('/legal');

    $this->get(route('legal'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Legal')
            ->where('auth.user', null)
            ->where('aiProvider', config('ai.default'))
            ->where('aiModel', config('ai.providers.openrouter.models.text.default')));
});

test('the legal page names the model the analysis really uses', function () {
    config(['ai.providers.openrouter.models.text.default' => 'test/model-x']);

    $this->get(route('legal'))
        ->assertInertia(fn ($page) => $page->where('aiModel', 'test/model-x'));
});

test('the legal page has one h1 and the three anchored sections', function () {
    $source = file_get_contents(resource_path('js/pages/Legal.vue'));

    expect(substr_count($source, '<h1'))->toBe(1)
        ->and($source)->toContain('<main id="main"')
        ->and($source)->toContain('Dernière mise à jour')
        ->and($source)->toContain('<section id="mentions-legales"')
        ->and($source)->toContain('<section id="confidentialite"')
        ->and($source)->toContain('<section id="transparence-ia"')
        ->and($source)->toContain('href="#mentions-legales"')
        ->and($source)->toContain('href="#confidentialite"')
        ->and($source)->toContain('href="#transparence-ia"');
});

test('every layout and the landing page show the legal link', function (string $file) {
    expect(file_get_contents(resource_path($file)))->toContain('<LegalFooter');
})->with([
    'landing page' => 'js/pages/Welcome.vue',
    'auth screens' => 'js/layouts/auth/AuthSimpleLayout.vue',
    'logged-in pages' => 'js/layouts/app/AppSidebarLayout.vue',
]);

test('the logged-in, auth and public layouts are the ones with the legal link', function () {
    expect(file_get_contents(resource_path('js/components/LegalFooter.vue')))->toContain(':href="legal()"')
        ->and(file_get_contents(resource_path('js/layouts/AppLayout.vue')))->toContain('layouts/app/AppSidebarLayout.vue')
        ->and(file_get_contents(resource_path('js/layouts/AuthLayout.vue')))->toContain('layouts/auth/AuthSimpleLayout.vue')
        ->and(file_get_contents(resource_path('js/pages/Pricing.vue')))->toContain('<LegalFooter');
});

test('the page describes the invoice processing and the price list', function () {
    expect(legalText())
        ->toContain("Lecture d'une facture fournisseur par l'IA </th>")
        ->toContain('le fichier entier (PDF, JPG ou PNG). recettIA ne masque rien : les noms, adresses et numéros de compte (IBAN)')
        ->toContain("Le fichier n'est jamais enregistré par recettIA")
        ->toContain('Votre liste de prix</th>')
        ->toContain('Aucun écran ne permet encore de supprimer un seul prix')
        ->toContain('La marge cible que vous choisissez');

    // True as long as no route deletes a price: change the page with the route.
    $deleting = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => in_array('DELETE', $route->methods(), true))
        ->map(fn ($route) => $route->uri());

    expect($deleting->filter(fn (string $uri) => str_contains($uri, 'price') || str_contains($uri, 'ingredient')))->toBeEmpty();
});

test('the transfer covers recipes, invoice texts and invoice files', function () {
    expect(legalText())->toContain(
        "le texte de votre recette, le texte de votre facture ou le fichier entier de la facture (PDF ou photo) quitte donc l'Union européenne",
    )->toContain('clauses contractuelles types');
});

test('the page says what administrators see and what the call log keeps', function () {
    expect(legalText())
        ->toContain("les administrateurs, qui voient le nom, l'adresse e-mail, le rôle, l'offre et le nombre d'appels à l'IA de chaque utilisateur")
        ->toContain('Jamais le texte de la recette ou de la facture, ni le fichier ou son nom.')
        ->toContain('« Lire la facture »')
        ->toContain("rien n'est envoyé à un fournisseur d'IA");
});

test('the quotas of the page are those of the pricing page', function () {
    config(['services.openrouter.quota_monthly' => 21, 'services.openrouter.quota_monthly_pro' => 210]);

    $expected = array_map(
        fn (array $tier): array => ['label' => $tier['label'], 'quota' => $tier['quota']],
        app(TierPricing::class)->toArray()['tiers'],
    );

    $this->get(route('legal'))->assertInertia(fn ($page) => $page
        ->where('tiers', $expected)
        ->where('tiers.0.quota', 21)
        ->where('tiers.1.quota', 210));

    expect(legalText())->toContain("dépend de l'offre du compte : {{ quotas }}")
        ->toContain("Rien n'est vendu et aucun paiement n'existe")
        ->toContain(':href="pricing()"')
        // No second copy of the numbers.
        ->not->toMatch('/\b(20|200) (appels|avec)/');
});

test('the session length of the page is the one the server applies', function () {
    config(['session.lifetime' => 90]);

    $this->get(route('legal'))->assertInertia(fn ($page) => $page->where('sessionMinutes', 90));

    expect(file_get_contents(config_path('session.php')))->toContain("env('SESSION_LIFETIME', 120)")
        ->and(legalText())->toContain('ces sessions ne sont pas effacées en même temps que le compte')
        ->and(legalText())->toContain('au plus tard {{ sessionMinutes }} minutes');
});

test('the dark colours apply to the legal page only', function () {
    // :global(html.dark) .legal compiles to html.dark alone, and .legal wins over it.
    expect(file_get_contents(resource_path('js/pages/Legal.vue')))->toContain(':global(html.dark .legal) {');
});

test('the recipe page warns against pasting personal data', function () {
    $source = file_get_contents(resource_path('js/pages/recipes/Analyze.vue'));
    $invoice = file_get_contents(resource_path('js/pages/invoices/Analyze.vue'));
    $style = fn (string $page): string => str($page)->match('/const noticeClass =\s+(\'[^\']+\')/')->toString();

    expect(preg_replace('/\s+/', ' ', $source))->toContain('Collez seulement la recette, sans données personnelles')
        ->and($source)->toContain('aria-describedby="privacy-notice ai-notice"')
        ->and($style($source))->not->toBe('')->toBe($style($invoice));
});

test('no page or component links to the Laravel starter kit', function () {
    $files = Finder::create()->files()->in(resource_path('js'))->name(['*.vue', '*.ts'])
        ->contains('/laravel\.com|github\.com\/laravel/');

    expect(iterator_count($files))->toBe(0);
});

test('the page says that no email is sent and how a lost password is handled', function () {
    expect(legalText())
        ->toContain("recettIA n'envoie aucun e-mail")
        ->toContain('Un auteur le change à la main')
        ->not->toContain('réinitialisation du mot de passe');
});

test('the page describes the web server logs and the error log', function () {
    expect(legalText())
        ->toContain('Journaux du serveur web</th>')
        ->toContain('adresse IP, date, adresse de la page et navigateur utilisé')
        ->toContain('14 jours, puis effacés par la rotation des journaux')
        ->toContain("Il ne garde jamais le texte d'une recette ou d'une facture.")
        // The access log also covers the visitors of a public menu.
        ->not->toContain('ne donne aucune donnée')
        ->and(file_get_contents(base_path('docs/deployment.md')))->toContain('kept 14 days by the server\'s log rotation');
});
