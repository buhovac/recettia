<?php

use Illuminate\Support\Facades\Route;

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
