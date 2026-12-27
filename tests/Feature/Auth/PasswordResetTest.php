<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Features;
use Symfony\Component\Finder\Finder;

/*
 * Password reset by email is switched off: recettIA sends no email. A lost
 * password is reset by hand, on request (see /legal).
 */

test('the reset routes do not exist', function (string $method, string $uri) {
    Notification::fake();
    $user = User::factory()->create();

    $this->call($method, $uri, [
        'email' => $user->email,
        'token' => 'any-token',
        'password' => 'another-password-123',
        'password_confirmation' => 'another-password-123',
    ])->assertNotFound();

    Notification::assertNothingSent();
    expect(DB::table('password_reset_tokens')->count())->toBe(0)
        ->and(Hash::check('password', $user->refresh()->password))->toBeTrue();
})->with([
    'request form' => ['GET', '/forgot-password'],
    'send the link' => ['POST', '/forgot-password'],
    'reset form' => ['GET', '/reset-password/any-token'],
    'save the new password' => ['POST', '/reset-password'],
]);

test('the feature is off, and the table stays for the account deletion', function () {
    expect(Features::enabled(Features::resetPasswords()))->toBeFalse()
        ->and(Route::has('password.request'))->toBeFalse()
        ->and(Route::has('password.email'))->toBeFalse()
        ->and(Route::has('password.reset'))->toBeFalse()
        ->and(Route::has('password.update'))->toBeFalse()
        // Changing a known password in the settings still works.
        ->and(Route::has('user-password.update'))->toBeTrue()
        ->and(Schema::hasTable('password_reset_tokens'))->toBeTrue();
});

test('the login page offers no reset link', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('auth/Login')->missing('canResetPassword'));

    expect(file_get_contents(resource_path('js/pages/auth/Login.vue')))
        ->not->toContain('oublié')
        ->not->toContain('forgot-password')
        ->not->toContain('@/routes/password');
});

test('no code of the application sends an email', function () {
    $files = Finder::create()->files()->in([app_path(), base_path('routes'), base_path('bootstrap')])->name('*.php')
        ->contains('/Mail::|Mailable|Notification::|->notify\(|sendEmailVerificationNotification|sendPasswordResetNotification|Password::sendResetLink/');

    expect(iterator_count($files))->toBe(0)
        ->and(Features::enabled(Features::emailVerification()))->toBeFalse();
});
