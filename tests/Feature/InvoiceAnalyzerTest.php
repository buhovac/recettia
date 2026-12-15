<?php

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\InvoiceAnalysis\InvoiceAnalysisResult;
use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use App\Services\InvoiceAnalysis\InvoiceSource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Base64Image;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;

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

// ---------------------------------------------------------------------------
// A file (photo or PDF) instead of a pasted text.
// ---------------------------------------------------------------------------

const FILE_INVOICE_SECRET_NAME = 'Facture-Dupont-client-48213';

const FILE_INVOICE_PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

/**
 * What the model reads on the photo: every line holds its own price, as the code requires.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fileInvoiceAnswer(array $overrides = []): array
{
    return invoiceModelAnswer($overrides);
}

/**
 * An upload whose name holds personal data, to prove the name never leaves the server.
 */
function fileInvoiceUpload(string $kind): UploadedFile
{
    return match ($kind) {
        'jpg' => UploadedFile::fake()->image(FILE_INVOICE_SECRET_NAME.'.jpg', 30, 20),
        'png' => UploadedFile::fake()->image(FILE_INVOICE_SECRET_NAME.'.png', 30, 20),
        'pdf' => UploadedFile::fake()->createWithContent(FILE_INVOICE_SECRET_NAME.'.pdf', FILE_INVOICE_PDF),
    };
}

/**
 * Fakes the agent and keeps what the model would have received.
 *
 * @param  array{prompt: ?string, attachments: ?Collection<int, mixed>}  $received
 */
function fileInvoiceFakeAgent(array &$received, ?array $answer = null): void
{
    InvoiceExtractionAgent::fake(function (string $prompt, Collection $attachments) use (&$received, $answer): array {
        $received = ['prompt' => $prompt, 'attachments' => $attachments];

        return $answer ?? fileInvoiceAnswer();
    })->preventStrayPrompts();
}

test('a photo or a PDF is read, validated, marked as a file and logged once', function (string $kind) {
    $received = ['prompt' => null, 'attachments' => null];
    fileInvoiceFakeAgent($received);
    $user = User::factory()->create();

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload($kind), $user);

    expect($result->succeeded())->toBeTrue()
        ->and($result->source)->toBe(InvoiceSource::File)
        ->and($result->invoice?->source)->toBe(InvoiceSource::File)
        ->and($result->invoice?->lines)->toHaveCount(2)
        ->and($result->toArray()['invoice']['source'])->toBe('file')
        ->and($result->toArray())->toMatchArray(['outcome' => 'success', 'error' => null]);

    $log = AiCallLog::sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->outcome)->toBe(AiCallOutcome::Success)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->is_fake)->toBeFalse()
        ->and($log->error)->toBeNull();

    // Neither the file name nor anything read on the invoice reaches the log.
    $logged = json_encode($log->getAttributes());
    expect($logged)->not->toContain('Dupont')
        ->and($logged)->not->toContain('48213')
        ->and($logged)->not->toContain('Grossiste')
        ->and($logged)->not->toContain('Beurre')
        ->and($logged)->not->toContain('2,19');
})->with(['jpg', 'png', 'pdf']);

test('a photo is attached as an image and a PDF as a document, with the type found by the server', function (string $kind, string $class, string $mime) {
    $received = ['prompt' => null, 'attachments' => null];
    fileInvoiceFakeAgent($received);
    $upload = fileInvoiceUpload($kind);

    invoiceAnalyzer()->analyzeFile($upload, User::factory()->create());

    expect($received['attachments'])->toHaveCount(1);

    $attachment = $received['attachments']->first();

    expect($attachment)->toBeInstanceOf($class)
        ->and($attachment->mimeType())->toBe($mime)
        // The model gets the exact bytes of the upload, nothing re-encoded.
        ->and(base64_decode($attachment->base64, true))->toBe(file_get_contents($upload->getPathname()))
        // Image::fromUpload() and Document::fromUpload() would copy the browser's file name here.
        ->and($attachment->name())->toBeNull();

    // The prompt is one fixed sentence: no file name, no invoice data.
    expect($received['prompt'])->toBe('Extract the purchase lines from the attached invoice.');
})->with([
    'jpg' => ['jpg', Base64Image::class, 'image/jpeg'],
    'png' => ['png', Base64Image::class, 'image/png'],
    'pdf' => ['pdf', Base64Document::class, 'application/pdf'],
]);

test('the type sent to the model is the one the server finds in the file, not the one the browser announces', function () {
    $path = tempnam(sys_get_temp_dir(), 'inv');
    $image = imagecreatetruecolor(12, 8);
    imagepng($image, $path);

    try {
        // The browser says a text file called .jpg: the content is a PNG.
        $upload = new UploadedFile($path, FILE_INVOICE_SECRET_NAME.'.jpg', 'text/plain', null, true);
        $received = ['prompt' => null, 'attachments' => null];
        fileInvoiceFakeAgent($received);

        invoiceAnalyzer()->analyzeFile($upload, null);

        expect($upload->getClientMimeType())->toBe('text/plain')
            ->and($received['attachments']->first())->toBeInstanceOf(Base64Image::class)
            ->and($received['attachments']->first()->mimeType())->toBe('image/png');
    } finally {
        @unlink($path);
    }
});

test('a file of a type the server does not accept never reaches the model', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $upload = UploadedFile::fake()->createWithContent('notes.txt', 'beurre 2,19');

    expect(fn () => invoiceAnalyzer()->analyzeFile($upload, User::factory()->create()))
        ->toThrow(InvalidArgumentException::class);

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
});

test('the real OpenRouter request holds the file and not its name', function (string $kind) {
    config(['ai.providers.openrouter.key' => 'test-key-not-real']);
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response([
        'id' => 'gen-test',
        'model' => 'openai/gpt-6-luna',
        'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => json_encode(fileInvoiceAnswer())]]],
        'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 80, 'total_tokens' => 200, 'cost' => 0.0002],
    ])]);
    $upload = fileInvoiceUpload($kind);

    $result = invoiceAnalyzer()->analyzeFile($upload, User::factory()->create());

    expect($result->succeeded())->toBeTrue();

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($kind, $upload): bool {
        $body = json_encode($request->data());
        $parts = $request->data()['messages'][1]['content'] ?? [];
        $base64 = base64_encode(file_get_contents($upload->getPathname()));

        // The file name, in any spelling, is nowhere in the request.
        expect($body)->not->toContain('Dupont')->not->toContain('48213')->not->toContain('Facture-');

        expect($parts[0])->toBe(['type' => 'text', 'text' => 'Extract the purchase lines from the attached invoice.']);

        if ($kind === 'pdf') {
            expect($parts[1])->toBe(['type' => 'file', 'file' => ['filename' => 'document.pdf', 'file_data' => 'data:application/pdf;base64,'.$base64]]);
        } else {
            $mime = $kind === 'jpg' ? 'image/jpeg' : 'image/png';
            expect($parts[1])->toBe(['type' => 'image_url', 'image_url' => ['url' => "data:{$mime};base64,{$base64}"]]);
        }

        return count($parts) === 2;
    });

    // The cost and the tokens of the answer are logged as for a text.
    $log = AiCallLog::sole();
    expect($log->tokens_in)->toBe(120)
        ->and($log->tokens_out)->toBe(80)
        ->and($log->cost_usd)->toBe('0.00020000')
        ->and(json_encode($log->getAttributes()))->not->toContain('Dupont');
})->with(['jpg', 'png', 'pdf']);

test('the file is never written to a disk or kept in the session', function (string $kind) {
    Storage::fake('local');
    Storage::fake('public');
    $before = collect(File::allFiles(storage_path('app')))->map->getPathname()->sort()->values()->all();
    $received = ['prompt' => null, 'attachments' => null];
    fileInvoiceFakeAgent($received);

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload($kind), User::factory()->create());

    expect($result->succeeded())->toBeTrue()
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(Storage::disk('local')->allDirectories())->toBe([])
        ->and(collect(File::allFiles(storage_path('app')))->map->getPathname()->sort()->values()->all())->toBe($before)
        ->and(json_encode(session()->all()))->not->toContain('Dupont');
})->with(['jpg', 'png', 'pdf']);

test('an exhausted quota blocks a file before the model, without reading the file', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);
    invoicePriorLog($user);

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('jpg'), $user);

    expect($result->outcome)->toBe(AiCallOutcome::QuotaExceeded)
        ->and($result->source)->toBe(InvoiceSource::File)
        ->and($result->invoice)->toBeNull()
        ->and($result->userMessage())->toBe("Vous avez atteint votre quota mensuel d'analyses. Il se renouvelle le 1er décembre 2026. Votre fichier est toujours sélectionné.");

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(2);
    expectInvoiceBlockedLog(AiCallOutcome::QuotaExceeded, $user);
});

test('an exhausted budget blocks a file for everyone and is checked before the quota', function (bool $isAdmin) {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create(['is_admin' => $isAdmin, 'ai_quota_monthly' => 0]);
    invoicePriorLog(null, ['cost_usd' => '0.50000000']);

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('pdf'), $user);

    expect($result->outcome)->toBe(AiCallOutcome::BudgetExhausted)
        ->and($result->userMessage())->toBe('Le budget IA du projet est épuisé. Votre fichier est toujours sélectionné : réessayez plus tard.');

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(2);
    expectInvoiceBlockedLog(AiCallOutcome::BudgetExhausted, $user);
})->with(['user' => [false], 'admin' => [true]]);

test('a file counts as one analysis of the monthly quota, like a text', function () {
    InvoiceExtractionAgent::fake([fileInvoiceAnswer()])->preventStrayPrompts();
    $user = User::factory()->create(['ai_quota_monthly' => 1]);

    expect(invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('png'), $user)->outcome)->toBe(AiCallOutcome::Success)
        ->and(app(AiQuota::class)->usedBy($user))->toBe(1)
        ->and(invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('png'), $user)->outcome)->toBe(AiCallOutcome::QuotaExceeded);
});

test('a line of a file whose price is not in its own text is dropped, and the lines come out marked as read from a file', function () {
    $answer = fileInvoiceAnswer();
    $answer['lines'][1]['unit_price'] = 9.99;
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('jpg'), User::factory()->create());

    expect($result->succeeded())->toBeTrue()
        ->and($result->invoice?->lines)->toHaveCount(1)
        ->and($result->toArray()['invoice']['warnings'][0])->toContain('« Farine T55 »')
        ->and($result->toArray()['invoice']['source'])->toBe('file');
});

test('a file answer that breaks the contract is rejected and logged, with a message about the file', function () {
    $answer = fileInvoiceAnswer();
    $answer['lines'][0]['pack_quantity'] = 0;
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('pdf'), User::factory()->create());

    expect($result->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($result->userMessage())->toBe("La réponse de l'IA n'a pas pu être utilisée. Votre fichier est toujours sélectionné : réessayez.");

    $log = AiCallLog::sole();
    expect($log->outcome)->toBe(AiCallOutcome::InvalidResponse)
        ->and($log->error)->toContain('lines.0.pack_quantity must be a number > 0');
});

test('a file with no readable line gets the no-line outcome and its own message', function (array $answer) {
    InvoiceExtractionAgent::fake([$answer])->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('jpg'), User::factory()->create());

    expect($result->outcome)->toBe(AiCallOutcome::NoIngredients)
        ->and($result->userMessage())->toBe("Aucune ligne d'achat lisible dans ce document. Vérifiez que la photo est nette et que les lignes de produits sont visibles.");
    expect(AiCallLog::sole()->outcome)->toBe(AiCallOutcome::NoIngredients);
})->with([
    'no line found' => [fileInvoiceAnswer(['lines' => []])],
    'every line dropped by the price check' => [fileInvoiceAnswer(['lines' => [
        ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 4.5, 'raw_text' => 'Beurre doux 250 g       2,19 €'],
    ]])],
]);

test('provider failures on a file are classified like those on a text and talk about the file', function (Throwable $exception, AiCallOutcome $expected) {
    InvoiceExtractionAgent::fake(fn () => throw $exception)->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('png'), User::factory()->create());

    expect($result->outcome)->toBe($expected)
        ->and($result->invoice)->toBeNull()
        ->and($result->userMessage())->toContain('Votre fichier est toujours sélectionné')
        ->and($result->userMessage())->not->toContain('texte');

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

test('an error message that echoes the file name or the file content does not reach the log', function () {
    $content = str_repeat('QUJD', 30);
    InvoiceExtractionAgent::fake(fn () => throw new RuntimeException('Bad request for '.FILE_INVOICE_SECRET_NAME.".jpg data:image/jpeg;base64,{$content} end"))->preventStrayPrompts();

    $result = invoiceAnalyzer()->analyzeFile(fileInvoiceUpload('jpg'), User::factory()->create());

    expect($result->outcome)->toBe(AiCallOutcome::ProviderDown);

    $error = AiCallLog::sole()->error;
    expect($error)->toContain('RuntimeException: Bad request for')
        ->and($error)->not->toContain('Dupont')
        ->and($error)->not->toContain('48213')
        ->and($error)->not->toContain($content)
        ->and($error)->toContain('[removed]');
});

test('the text outcomes keep their wording about the pasted text', function () {
    expect(InvoiceAnalysisResult::failure(AiCallOutcome::Timeout, InvoiceSource::Text)->userMessage())
        ->toBe('La lecture a pris trop de temps. Votre texte est conservé : réessayez dans un instant.')
        ->and(InvoiceAnalysisResult::failure(AiCallOutcome::NoIngredients, InvoiceSource::Text)->userMessage())
        ->toBe("Aucune ligne d'achat exploitable dans ce texte. Collez les lignes de la facture avec le nom du produit, la quantité et le prix.");
});

test('the file limit is 5 MB, or what PHP accepts when that is less', function () {
    expect(InvoiceAnalyzer::MAX_FILE_KB)->toBe(5120)
        ->and(InvoiceAnalyzer::maxFileKb())->toBeLessThanOrEqual(5120)
        ->and(InvoiceAnalyzer::maxFileKb())->toBeGreaterThan(0)
        ->and(InvoiceAnalyzer::maxFileKb())->toBe(min(5120, intdiv((int) SymfonyUploadedFile::getMaxFilesize(), 1024)));
});
