<?php

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Enums\AiProviderMode;
use App\Enums\AiUsagePeriod;
use App\Enums\FakeAiScenario;
use App\Models\AiCallLog;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\AiProvider\AiProviderSettings;
use App\Services\AiUsage\AiQuota;
use App\Services\AiUsage\AiSpend;
use App\Services\AiUsage\AiUsageReport;
use App\Services\InvoiceAnalysis\InvoiceAnalysisResult;
use App\Services\InvoiceAnalysis\InvoiceSource;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\ProviderConnectionException;

const DEMO_INVOICE_TEXT = 'Tomates pelées 2,5 kg 5,40 € chez un vrai fournisseur';

beforeEach(function () {
    // The agent itself is NOT faked: a model call would reach the HTTP client and fail the test.
    Http::preventStrayRequests();
    Http::fake();
    config([
        'ai.providers.openrouter.key' => 'test-key',
        'services.openrouter.quota_monthly' => 5,
        'services.openrouter.budget_usd' => 0.5,
    ]);
});

function simulateInvoice(FakeAiScenario $scenario): void
{
    app(AiProviderSettings::class)->save(AiProviderMode::Fake, $scenario);
}

/**
 * @return array<string, mixed>
 */
function demoInvoicePayload(string $kind): array
{
    return match ($kind) {
        'pdf' => ['invoice_file' => UploadedFile::fake()->createWithContent('facture.pdf', "%PDF-1.4\n1 0 obj\n<< >>\nendobj\n%%EOF\n")],
        'image' => ['invoice_file' => UploadedFile::fake()->image('facture.png', 20, 20)],
        default => ['invoice_text' => DEMO_INVOICE_TEXT],
    };
}

test('each scenario runs the real invoice path, without any request or cost', function (FakeAiScenario $scenario, string $kind) {
    simulateInvoice($scenario);
    $user = User::factory()->create();
    AiCallLog::factory()->for($user)->create(['feature' => 'invoice_extraction', 'outcome' => AiCallOutcome::Success, 'cost_usd' => '0.01000000']);
    $before = app(AiUsageReport::class)->build(AiUsagePeriod::Month);

    $expected = $scenario->expectedOutcome();
    $source = $kind === 'text' ? InvoiceSource::Text : InvoiceSource::File;
    // The message of the real failure path.
    $message = $expected === AiCallOutcome::Success ? null : InvoiceAnalysisResult::failure($expected, $source)->userMessage();

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), demoInvoicePayload($kind))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('invoices/Analyze')
            ->where('aiDemoMode', true)
            ->where('analysis.simulated', true)
            ->where('analysis.outcome', $expected->value)
            ->where('analysis.error', $message)
            ->where('quota.remaining', 4));

    Http::assertNothingSent();

    $log = AiCallLog::query()->where('is_fake', true)->sole();
    expect($log->feature)->toBe('invoice_extraction')
        ->and($log->user_id)->toBe($user->id)
        ->and($log->outcome)->toBe($expected)
        ->and($log->provider)->toBe('fake')
        ->and($log->model)->toBe('fake/'.$scenario->value)
        ->and($log->cost_usd)->toBe('0.00000000')
        ->and($log->tokens_in)->toBe(0)
        ->and($log->tokens_out)->toBe(0)
        ->and(app(AiQuota::class)->usedBy($user))->toBe(1);

    $after = app(AiUsageReport::class)->build(AiUsagePeriod::Month);
    expect($after['totals'])->toBe($before['totals'])
        ->and($after['budget'])->toBe($before['budget'])
        ->and($after['by_feature'])->toBe($before['by_feature'])
        ->and($after['by_feature'])->toHaveCount(1)
        ->and($after['by_feature'][0]['calls'])->toBe(1)
        ->and($before['simulated']['calls'])->toBe(0)
        ->and($after['simulated'])->toBe([
            'calls' => 1,
            'by_outcome' => [['outcome' => $expected->value, 'label' => $expected->label(), 'calls' => 1]],
        ])
        ->and(collect($after['recent'])->where('is_fake', true))->toHaveCount(1);
})->with(FakeAiScenario::cases())->with(['pdf', 'image', 'text']);

test('the simulated success is a canned invoice, marked line by line', function (string $kind) {
    simulateInvoice(FakeAiScenario::Success);

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), demoInvoicePayload($kind))
        ->assertInertia(fn ($page) => $page
            ->where('analysis.invoice.source', $kind === 'text' ? 'text' : 'file')
            ->where('analysis.invoice.supplier', fn (string $name) => str_ends_with($name, '(simulé)'))
            ->where('analysis.invoice.invoice_date', '2026-11-02')
            ->where('analysis.invoice.warnings', [])
            ->has('analysis.invoice.lines', 5)
            ->where('analysis.invoice.lines', fn ($lines) => collect($lines)->every(
                fn (array $line) => str_ends_with($line['name'], '(simulé)') && $line['raw_text'] !== '',
            )));

    expect(Ingredient::count())->toBe(0);
})->with(['pdf', 'text']);

test('the invoice page has the demo notice and the AI label', function () {
    $page = file_get_contents(resource_path('js/pages/invoices/Analyze.vue'));
    $notice = file_get_contents(resource_path('js/components/AiDemoNotice.vue'));

    expect($page)->toContain('<AiDemoNotice subject="prix" :simulated="resultSimulated" />')
        ->toMatch('/data-ai-generated="true"[^>]*>.{0,250}Lignes lues.{0,80}Généré par IA/s')
        ->and(preg_replace('/\s+/', ' ', $notice))
        ->toContain('Mode démonstration&nbsp;:</strong> résultat simulé, ne pas utiliser pour de vrais {{ subject }}.')
        // The recipe page passes nothing and keeps its wording.
        ->toContain("subject: 'allergènes'");
});

test('an invalid file is still refused in simulated mode', function () {
    simulateInvoice(FakeAiScenario::Success);

    // A real file: a fake upload gets its type from its name, not its content.
    $path = tempnam(sys_get_temp_dir(), 'demo-invoice-');
    file_put_contents($path, 'just text');

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => new UploadedFile($path, 'facture.pdf', 'application/pdf', null, true)])
        ->assertSessionHasErrors('invoice_file');

    unlink($path);

    expect(AiCallLog::count())->toBe(0);
});

test('real mode never uses the canned invoice', function (?string $configured) {
    if ($configured !== null) {
        config(['services.ai_provider.mode' => $configured]);
    }

    InvoiceExtractionAgent::fake([[
        'schema_version' => 1,
        'supplier' => 'Vrai Fournisseur',
        'invoice_date' => null,
        'lines' => [['name' => 'Tomates pelées', 'pack_quantity' => 2.5, 'unit' => 'kg', 'unit_price' => 5.4, 'raw_text' => 'Tomates pelées 2,5 kg 5,40 €']],
    ]])->preventStrayPrompts();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), demoInvoicePayload('pdf'))
        ->assertInertia(fn ($page) => $page
            ->where('aiDemoMode', false)
            ->where('analysis.simulated', false)
            ->where('analysis.invoice.supplier', 'Vrai Fournisseur')
            ->has('analysis.invoice.lines', 1));

    InvoiceExtractionAgent::assertPrompted(fn () => true);
    expect(AiCallLog::sole()->is_fake)->toBeFalse()
        ->and(app(AiQuota::class)->usedBy($user))->toBe(1);
})->with(['phpunit.xml default' => [null], 'unknown value' => ['simulated']]);

test('a spent budget does not block a simulated invoice, the quota still does', function () {
    AiCallLog::factory()->create(['outcome' => AiCallOutcome::Success, 'cost_usd' => '0.60000000']);
    simulateInvoice(FakeAiScenario::Success);
    expect(app(AiSpend::class)->budgetExhausted())->toBeTrue();

    $this->actingAs(User::factory()->create())->followingRedirects()
        ->post(route('invoices.analyze.store'), demoInvoicePayload('pdf'))
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'success'));

    $this->actingAs(User::factory()->create(['ai_quota_monthly' => 0]))->followingRedirects()
        ->post(route('invoices.analyze.store'), demoInvoicePayload('pdf'))
        ->assertInertia(fn ($page) => $page->where('analysis.outcome', 'quota_exceeded'));

    expect(AiCallLog::query()->where('is_fake', true)->count())->toBe(2);
    Http::assertNothingSent();
});

test('the file name and the base64 content never reach the Laravel log', function () {
    $path = storage_path('framework/testing/invoice-redaction-'.getmypid().'.log');
    @unlink($path);
    config(['logging.default' => 'redaction', 'logging.channels.redaction' => ['driver' => 'single', 'path' => $path, 'level' => 'debug']]);

    $name = 'Facture Dupont été 48213.png';
    $base64 = str_repeat('QUJD/', 40);
    $echo = $name.' '.json_encode(['file' => $name, 'data' => $base64]).' '.rawurlencode($name)." data:image/png;base64,{$base64}";

    InvoiceExtractionAgent::fake(fn () => throw ProviderConnectionException::forProvider(
        'openrouter', 7, new ConnectionException("cURL error 7: Failed to connect {$echo}"),
    ))->preventStrayPrompts();
    $post = fn () => $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->image($name, 20, 20)]);
    $post();

    InvoiceExtractionAgent::fake(fn () => throw new RuntimeException("Bad request {$echo}"))->preventStrayPrompts();
    $post();

    $output = file_get_contents($path);
    unlink($path);

    expect($output)->toContain('Invoice analysis failed. RuntimeException: [removed]')
        ->toContain('cURL error 7')
        ->toContain('[removed]')
        ->not->toContain('Bad request')
        ->not->toContain('Dupont')
        ->not->toContain('48213')
        ->not->toContain('QUJD');

    foreach (AiCallLog::pluck('error') as $error) {
        expect($error)->not->toContain('Dupont')->not->toContain('QUJD');
    }
});
