<?php

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Ai\Agents\RecipeAnalysisAgent;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiUsage\SafeError;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response as ClientResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Exceptions\AiException;

/*
 * The legal page promises that neither the call log nor the server log holds the
 * text of a recipe or an invoice. A provider error can quote what it received.
 */

const SECRET_TEXT = 'Tarte de Madame Durand 0470 12 34 56 : 200 g de farine, 2 oeufs, 50 g de beurre';

beforeEach(function () {
    $this->logFile = storage_path('framework/testing/safe-error-'.getmypid().'.log');
    @unlink($this->logFile);
    config([
        'logging.default' => 'safe-error',
        'logging.channels.safe-error' => ['driver' => 'single', 'path' => $this->logFile, 'level' => 'debug'],
        'ai.providers.openrouter.key' => 'test-key',
    ]);
});

afterEach(function () {
    @unlink($this->logFile);
});

test('a provider answer that quotes the text reaches neither log', function (string $route, string $field, int $status, string $kept) {
    // The real SDK and HTTP client: only the network is replaced.
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['error' => ['type' => 'invalid_request', 'message' => SECRET_TEXT]], $status)]);

    $this->actingAs(User::factory()->create())
        ->post(route($route), [$field => SECRET_TEXT])
        ->assertRedirect();

    Http::assertSentCount(1);
    $error = AiCallLog::sole()->error;
    $output = file_get_contents($this->logFile);

    expect($error)->toContain($kept)->toContain('[removed]')
        ->and($output)->toContain('analysis failed.')->toContain($kept);

    foreach (['Tarte', 'Durand', '0470'] as $fragment) {
        expect($error)->not->toContain($fragment)
            ->and($output)->not->toContain($fragment);
    }
})->with([
    'recipe' => ['recipes.analyze.store', 'recipe_text'],
    'invoice' => ['invoices.analyze.store', 'invoice_text'],
])->with([
    'HTTP 400' => [400, 'HTTP 400'],
    'error in a 200 answer' => [200, 'OpenRouter Error: [invalid_request]'],
]);

test('an unexpected exception keeps its class and place only', function () {
    RecipeAnalysisAgent::fake(fn () => throw new RuntimeException('Cannot read: '.SECRET_TEXT, 0, new RuntimeException(SECRET_TEXT)))->preventStrayPrompts();

    $this->actingAs(User::factory()->create())->post(route('recipes.analyze.store'), ['recipe_text' => SECRET_TEXT]);

    expect(AiCallLog::sole()->error)->toBe('RuntimeException: [removed]')
        ->and(file_get_contents($this->logFile))->toContain('SafeErrorTest.php')->not->toContain('Durand')->not->toContain('Tarte');
});

test('the codes are kept without any outside text', function (Throwable $exception, string $expected) {
    expect(SafeError::describe($exception))->toBe($expected);
})->with([
    'request' => [fn () => new RequestException(new ClientResponse(new Response(500, [], SECRET_TEXT))), 'RequestException: HTTP 500 [removed]'],
    'curl' => [fn () => new RuntimeException('cURL error 7: '.SECRET_TEXT), 'RuntimeException: cURL error 7 [removed]'],
    'a type that is not a code' => [fn () => new AiException('OpenRouter Error: ['.SECRET_TEXT.'] x'), 'AiException: [removed]'],
]);

test('a failed query is logged without its values', function () {
    try {
        DB::table('dishes')->insert(['no_such_column' => SECRET_TEXT]);
    } catch (QueryException $exception) {
        expect($exception->getMessage())->toContain('Durand');
        report($exception);
    }

    expect(file_get_contents($this->logFile))
        ->toContain('Database query failed. QueryException: [removed]')
        ->toContain('no_such_column')
        ->not->toContain('Durand');
});

test('logged stack traces hold no arguments', function () {
    expect(ini_get('zend.exception_ignore_args'))->toBe('1');
});

test('the invoice text of a rejected answer is not logged', function () {
    InvoiceExtractionAgent::fake([['schema_version' => 1, 'supplier' => SECRET_TEXT, 'invoice_date' => null, 'lines' => [['name' => SECRET_TEXT, 'unit' => SECRET_TEXT]]]])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())->post(route('invoices.analyze.store'), ['invoice_text' => SECRET_TEXT]);

    expect(AiCallLog::sole()->error)->toContain('lines.0.unit not allowed')->not->toContain('Durand');
});
