<?php

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use Illuminate\Http\Client\ConnectionException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;

const INVOICE_TEXT = <<<'TEXT'
GROSSISTE DUPONT SAS
Facture du 10/12/2026

Beurre doux 250 g       2,19 €
Farine T55 sac 1 kg     1.05
Total HT                3,24 €
TEXT;

beforeEach(function () {
    $this->travelTo('2026-11-30 12:00:00');
    config([
        'services.openrouter.budget_usd' => 0.5,
        'services.openrouter.quota_monthly' => 3,
    ]);
});

function invoiceModelAnswer(array $overrides = []): array
{
    return array_replace([
        'schema_version' => 1,
        'supplier' => 'Grossiste Dupont',
        'invoice_date' => '2026-12-10',
        'lines' => [
            ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => 'Beurre doux 250 g       2,19 €'],
            ['name' => 'Farine T55', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 sac 1 kg     1.05'],
        ],
    ], $overrides);
}

function invoicePriorLog(?User $user, array $attributes = []): AiCallLog
{
    return AiCallLog::factory()->create([
        'user_id' => $user?->id,
        'feature' => InvoiceAnalyzer::FEATURE,
        'cost_usd' => '0.00100000',
        'outcome' => AiCallOutcome::Success,
        'error' => null,
        ...$attributes,
    ]);
}

function invoiceAnalyzer(): InvoiceAnalyzer
{
    return app(InvoiceAnalyzer::class);
}

function expectInvoiceBlockedLog(AiCallOutcome $outcome, ?User $user): void
{
    $log = AiCallLog::query()->latest('id')->firstOrFail();

    expect($log->outcome)->toBe($outcome)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->user_id)->toBe($user?->id)
        ->and($log->tokens_in)->toBe(0)
        ->and($log->tokens_out)->toBe(0)
        ->and($log->cost_usd)->toBe('0.00000000')
        ->and($log->duration_ms)->toBe(0)
        ->and($log->is_fake)->toBeFalse();
}

test('a valid model answer is validated and logged once, without the invoice text', function () {
    InvoiceExtractionAgent::fake([invoiceModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create();

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, $user);

    expect($result->succeeded())->toBeTrue()
        ->and($result->outcome)->toBe(AiCallOutcome::Success)
        ->and($result->invoice?->supplier)->toBe('Grossiste Dupont')
        ->and($result->invoice?->lines)->toHaveCount(2)
        ->and($result->invoice?->lines[0]['unit_price'])->toBe('2.19')
        ->and($result->toArray())->toMatchArray(['outcome' => 'success', 'error' => null])
        ->and($result->toArray()['invoice']['lines'][1])->toMatchArray(['name' => 'Farine T55', 'unit_price' => '1.05']);

    InvoiceExtractionAgent::assertPrompted(INVOICE_TEXT);

    $log = AiCallLog::sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->outcome)->toBe(AiCallOutcome::Success)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->is_fake)->toBeFalse()
        ->and($log->error)->toBeNull();

    // Neither the invoice text nor any product, supplier or price may reach the log.
    $logged = json_encode($log->getAttributes());
    expect($logged)->not->toContain('Grossiste')
        ->and($logged)->not->toContain('Beurre')
        ->and($logged)->not->toContain('Farine')
        ->and($logged)->not->toContain('2,19');
});

test('a call without a user is allowed and logged without a user', function () {
    InvoiceExtractionAgent::fake([invoiceModelAnswer()])->preventStrayPrompts();

    expect(invoiceAnalyzer()->analyze(INVOICE_TEXT, null)->succeeded())->toBeTrue()
        ->and(AiCallLog::sole()->user_id)->toBeNull();
});

test('a line with a price not in the text is dropped and the warning reaches the page', function () {
    $answer = invoiceModelAnswer();
    $answer['lines'][1]['unit_price'] = 9.99;
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, User::factory()->create());

    expect($result->succeeded())->toBeTrue()
        ->and($result->invoice?->lines)->toHaveCount(1)
        ->and($result->toArray()['invoice']['warnings'][0])->toContain('« Farine T55 »');
    expect(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::Success);
});

test('a model answer that breaks the contract is rejected and logged', function () {
    $answer = invoiceModelAnswer();
    $answer['lines'][0]['unit'] = 'cup';
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, User::factory()->create());

    expect($result->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($result->invoice)->toBeNull()
        ->and($result->toArray()['error'])->toContain('conservé');

    $log = AiCallLog::sole();
    expect($log->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->error)->toContain('lines.0.unit not allowed');
});

test('a pack of zero is rejected as an invalid response (BR05)', function () {
    $answer = invoiceModelAnswer();
    $answer['lines'][0]['pack_quantity'] = 0;
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    expect(invoiceAnalyzer()->analyze(INVOICE_TEXT, null)->outcome)->toBe(AiCallOutcome::InvalidResponse);
});

test('an empty or truncated answer is an unusable response', function () {
    InvoiceExtractionAgent::fake([[]])->preventStrayPrompts();

    expect(invoiceAnalyzer()->analyze(INVOICE_TEXT, null)->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::InvalidResponse);
});

test('an answer with no usable line gets the no-line outcome, not a failure', function (array $answer) {
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, User::factory()->create());

    expect($result->outcome)->toBe(AiCallOutcome::NoIngredients)
        ->and($result->toArray()['error'])->toContain("Aucune ligne d'achat");
    expect(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::NoIngredients);
})->with([
    'no line found' => [invoiceModelAnswer(['lines' => []])],
    'every line dropped by the checks' => [invoiceModelAnswer(['lines' => [
        ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 4.5, 'raw_text' => 'Beurre doux 250 g       2,19 €'],
        ['name' => 'Cacao', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 7.5, 'raw_text' => 'Cacao 1 kg 7,50'],
    ]])],
]);

test('provider failures give a clear message and are logged', function (Throwable $exception, AiCallOutcome $expected) {
    InvoiceExtractionAgent::fake(fn () => throw $exception)->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, User::factory()->create());

    expect($result->outcome)->toBe($expected)
        ->and($result->invoice)->toBeNull()
        ->and($result->userMessage())->toContain('conservé');

    $log = AiCallLog::sole();
    expect($log->outcome)->toBe($expected)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->error)->toContain(class_basename($exception));
})->with([
    'timeout' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 28, new ConnectionException('cURL error 28: Operation timed out')),
        AiCallOutcome::Timeout,
    ],
    'connection refused' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 7, new ConnectionException('cURL error 7: Failed to connect')),
        AiCallOutcome::ProviderDown,
    ],
    'credit exhausted' => [
        fn () => InsufficientCreditsException::forProvider('openrouter', 402),
        AiCallOutcome::CreditExhausted,
    ],
    'rate limited (HTTP 429)' => [
        fn () => RateLimitedException::forProvider('openrouter', 429),
        AiCallOutcome::RateLimited,
    ],
    'provider overloaded (HTTP 503)' => [
        fn () => ProviderOverloadedException::forProvider('openrouter', 503),
        AiCallOutcome::RateLimited,
    ],
]);

test('an exhausted quota blocks the call before the model and logs the attempt', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);
    invoicePriorLog($user);

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, $user);

    expect($result->outcome)->toBe(AiCallOutcome::QuotaExceeded)
        ->and($result->invoice)->toBeNull()
        ->and($result->userMessage())->toBe("Vous avez atteint votre quota mensuel d'analyses. Il se renouvelle le 1er décembre 2026. Votre texte est conservé.");

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(2);
    expectInvoiceBlockedLog(AiCallOutcome::QuotaExceeded, $user);
});

test('an exhausted budget blocks everyone, admins included, and is checked before the quota', function (bool $isAdmin, int $quota) {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['is_admin' => $isAdmin, 'ai_quota_monthly' => $quota]);
    invoicePriorLog(null, ['cost_usd' => '0.50000000']);

    $result = invoiceAnalyzer()->analyze(INVOICE_TEXT, $user);

    expect($result->outcome)->toBe(AiCallOutcome::BudgetExhausted)
        ->and($result->userMessage())->toBe('Le budget IA du projet est épuisé. Votre texte est conservé : réessayez plus tard.');

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(2);
    expectInvoiceBlockedLog(AiCallOutcome::BudgetExhausted, $user);
})->with([
    'user' => [false, 5],
    'admin' => [true, 5],
    'user with no quota left' => [false, 0],
]);

test('the last invoice of the quota goes through and the next one is blocked', function () {
    InvoiceExtractionAgent::fake([invoiceModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);

    expect(invoiceAnalyzer()->analyze(INVOICE_TEXT, $user)->outcome)->toBe(AiCallOutcome::Success)
        ->and(app(AiQuota::class)->usedBy($user))->toBe(1)
        ->and(invoiceAnalyzer()->analyze(INVOICE_TEXT, $user)->outcome)->toBe(AiCallOutcome::QuotaExceeded);
});

test('an invoice reading and a recipe analysis share the same monthly quota', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);
    // A recipe analysis already used the only call of the month.
    AiCallLog::factory()->create([
        'user_id' => $user->id,
        'feature' => 'recipe_analysis',
        'outcome' => AiCallOutcome::Success,
    ]);

    expect(invoiceAnalyzer()->analyze(INVOICE_TEXT, $user)->outcome)->toBe(AiCallOutcome::QuotaExceeded);
});

test('the pasted text limit is 8000 characters', function () {
    expect(InvoiceAnalyzer::MAX_LENGTH)->toBe(8000);
});
