<?php

use App\Actions\SaveInvoicePrices;
use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Enums\PriceSource;
use App\Models\AiCallLog;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\RateLimitedException;

const SCREEN_INVOICE_TEXT = <<<'TEXT'
GROSSISTE DUPONT SAS - client n° 48213
Facture du 10/12/2026

Beurre doux 250 g       2,19 €
Farine T55 sac 1 kg     1.05
Total HT                3,24 €
TEXT;

function screenModelAnswer(): array
{
    return [
        'schema_version' => 1,
        'supplier' => 'Grossiste Dupont',
        'invoice_date' => '2026-12-10',
        'lines' => [
            ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => 'Beurre doux 250 g       2,19 €'],
            ['name' => 'Farine T55', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 sac 1 kg     1.05'],
        ],
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function screenLine(array $overrides = []): array
{
    return [
        'name' => 'Beurre doux',
        'pack_quantity' => '250',
        'unit' => 'g',
        'unit_price' => '2.19',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function screenIngredient(User $user, string $name, array $attributes = []): Ingredient
{
    return $user->ingredients()->create([
        'name' => $name,
        'unit' => 'kg',
        'purchase_quantity' => '1',
        'price' => '4.50',
        'price_source' => PriceSource::Manual,
        'supplier' => 'Ancien fournisseur',
        ...$attributes,
    ]);
}

test('guests cannot reach the invoice routes', function () {
    $this->get(route('invoices.analyze'))->assertRedirect(route('login'));
    $this->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])->assertRedirect(route('login'));
    $this->post(route('invoices.prices.store'), ['lines' => [screenLine()]])->assertRedirect(route('login'));

    expect(Ingredient::count())->toBe(0);
});

test('a logged-in user sees the invoice page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('invoices.analyze'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('invoices/Analyze')
            ->where('analysis', null)
            ->where('maxLength', InvoiceAnalyzer::MAX_LENGTH)
            ->where('priceList', [])
            ->has('quota.remaining')
            ->has('quota.resets_on'));
});

test('the invoice page gets the price list of the user only, oldest first', function () {
    $user = User::factory()->create();
    screenIngredient($user, 'Beurre doux', ['unit' => 'g', 'purchase_quantity' => '250', 'price' => '2.19']);
    screenIngredient($user, 'Farine T55');
    screenIngredient(User::factory()->create(), 'Ingrédient d\'un autre utilisateur');

    $this->actingAs($user)
        ->get(route('invoices.analyze'))
        ->assertInertia(fn ($page) => $page
            ->has('priceList', 2)
            ->where('priceList.0', ['name' => 'Beurre doux', 'price' => '2.19', 'purchase_quantity' => '250', 'unit' => 'g'])
            ->where('priceList.1.name', 'Farine T55')
            ->where('priceList.1.purchase_quantity', '1'));
});

test('a successful analysis shows the lines and logs one call without the invoice text', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('invoices/Analyze')
            ->where('analysis.outcome', 'success')
            ->where('analysis.error', null)
            ->where('analysis.invoice.supplier', 'Grossiste Dupont')
            ->where('analysis.invoice.invoice_date', '2026-12-10')
            ->has('analysis.invoice.lines', 2)
            ->where('analysis.invoice.lines.0.name', 'Beurre doux')
            ->where('analysis.invoice.lines.0.pack_quantity', '250')
            ->where('analysis.invoice.lines.0.unit', 'g')
            ->where('analysis.invoice.lines.0.unit_price', '2.19')
            ->where('analysis.invoice.warnings', []));

    InvoiceExtractionAgent::assertPrompted(SCREEN_INVOICE_TEXT);

    $log = AiCallLog::sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->outcome)->toBe(AiCallOutcome::Success)
        ->and($log->error)->toBeNull()
        ->and(json_encode($log->getAttributes()))->not->toContain('Grossiste')->not->toContain('Beurre');

    // Analysing writes nothing to the price list: the chef has not confirmed.
    expect(Ingredient::count())->toBe(0);
});

test('the analysis leaves the session after the page is shown, and the text never reaches it', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])
        ->assertRedirect(route('invoices.analyze'));

    // Only the extracted lines are flashed, never the pasted text.
    $flashed = json_encode(session()->all());
    expect($flashed)->not->toContain('GROSSISTE DUPONT SAS')
        ->and($flashed)->not->toContain('Total HT')
        ->and($flashed)->not->toContain('client n°');

    $this->get(route('invoices.analyze'))->assertInertia(fn ($page) => $page->has('analysis.invoice'));
    $this->get(route('invoices.analyze'))->assertInertia(fn ($page) => $page->where('analysis', null));
});

test('the invoice text is validated before any model call', function (string $text, string $message) {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_text' => $text])
        ->assertSessionHasErrors(['invoice_text' => $message]);

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
})->with([
    'empty' => ['', 'Collez le texte de votre facture.'],
    'too short' => ['beurre', 'Le texte est trop court pour être une facture.'],
    'too long' => [str_repeat('a', InvoiceAnalyzer::MAX_LENGTH + 1), 'Le texte dépasse 8000 caractères : collez seulement les lignes de produits.'],
]);

test('a text of exactly the maximum length is accepted', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_text' => str_repeat('a', InvoiceAnalyzer::MAX_LENGTH)])
        ->assertSessionHasNoErrors();

    expect(AiCallLog::sole()->feature)->toBe('invoice_extraction');
});

test('a provider failure gives a clear message and is logged', function (Throwable $exception, AiCallOutcome $expected) {
    InvoiceExtractionAgent::fake(fn () => throw $exception)->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', $expected->value)
            ->where('analysis.invoice', null)
            ->where('analysis.error', fn (string $message) => str_contains($message, 'Votre texte est conservé')));

    expect(AiCallLog::sole()->outcome)->toBe($expected);
})->with([
    'timeout' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 28, new ConnectionException('cURL error 28: Operation timed out')),
        AiCallOutcome::Timeout,
    ],
    'connection refused' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 7, new ConnectionException('cURL error 7: Failed to connect')),
        AiCallOutcome::ProviderDown,
    ],
    'rate limited' => [
        fn () => RateLimitedException::forProvider('openrouter', 429),
        AiCallOutcome::RateLimited,
    ],
]);

test('an exhausted quota blocks the call and says so', function () {
    config(['services.openrouter.quota_monthly' => 1]);
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create();
    AiCallLog::factory()->create(['user_id' => $user->id, 'outcome' => AiCallOutcome::Success]);

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', 'quota_exceeded')
            ->where('quota.remaining', 0));

    InvoiceExtractionAgent::assertNeverPrompted();
});

test('saving creates a new ingredient and updates an existing one, case and spaces ignored', function () {
    $this->travelTo('2026-12-15 09:30:00');
    $user = User::factory()->create();
    $existing = screenIngredient($user, 'beurre doux');

    $this->actingAs($user)
        ->post(route('invoices.prices.store'), [
            'supplier' => 'Grossiste Dupont',
            'invoice_date' => '2026-12-10',
            'lines' => [
                screenLine(['name' => 'BEURRE   Doux']),
                screenLine(['name' => 'Farine T55', 'pack_quantity' => '1', 'unit' => 'kg', 'unit_price' => '1.05']),
            ],
        ])
        ->assertRedirect(route('prices.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', '2 prix enregistrés dans votre liste (1 mis à jour, 1 créé).');

    expect(Ingredient::count())->toBe(2);

    $updated = $existing->fresh();
    expect($updated->name)->toBe('beurre doux')
        ->and($updated->unit)->toBe('g')
        ->and($updated->purchase_quantity)->toBe('250.000')
        ->and($updated->price)->toBe('2.19')
        ->and($updated->price_source)->toBe(PriceSource::Invoice)
        ->and($updated->price_observed_at?->toDateTimeString())->toBe('2026-12-10 00:00:00')
        ->and($updated->supplier)->toBe('Grossiste Dupont');

    $created = Ingredient::where('name', 'Farine T55')->sole();
    expect($created->user_id)->toBe($user->id)
        ->and($created->unit)->toBe('kg')
        ->and($created->purchase_quantity)->toBe('1.000')
        ->and($created->price)->toBe('1.05')
        ->and($created->price_source)->toBe(PriceSource::Invoice)
        ->and($created->price_observed_at?->toDateTimeString())->toBe('2026-12-10 00:00:00')
        ->and($created->supplier)->toBe('Grossiste Dupont');
});

test('without an invoice date the observation date is now, and a missing supplier keeps the known one', function () {
    $this->travelTo('2026-12-15 09:30:00');
    $user = User::factory()->create();
    $existing = screenIngredient($user, 'Beurre doux');

    $this->actingAs($user)
        ->post(route('invoices.prices.store'), ['lines' => [screenLine(), screenLine(['name' => 'Crème'])]])
        ->assertSessionHasNoErrors();

    expect($existing->fresh()->price_observed_at?->toDateTimeString())->toBe('2026-12-15 09:30:00')
        ->and($existing->fresh()->supplier)->toBe('Ancien fournisseur')
        ->and(Ingredient::where('name', 'Crème')->sole()->supplier)->toBeNull();
});

test('a name matches whatever the accents and the case', function () {
    $user = User::factory()->create();
    $existing = screenIngredient($user, 'Crème fraîche');

    $result = app(SaveInvoicePrices::class)->handle($user, [screenLine(['name' => "\u{00A0}CRÈME   FRAÎCHE "])], null, null);

    expect($result)->toBe(['created' => 0, 'updated' => 1])
        ->and(Ingredient::count())->toBe(1)
        ->and($existing->fresh()->price)->toBe('2.19');
});

test('the same product twice in one request is created once, then updated', function () {
    $user = User::factory()->create();

    $result = app(SaveInvoicePrices::class)->handle($user, [
        screenLine(['unit_price' => '2.19']),
        screenLine(['name' => 'beurre DOUX', 'unit_price' => '2.30']),
    ], null, null);

    expect($result)->toBe(['created' => 1, 'updated' => 1])
        ->and(Ingredient::sole()->price)->toBe('2.30')
        ->and(Ingredient::sole()->name)->toBe('Beurre doux');
});

test('the largest values the columns hold are saved exactly', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('invoices.prices.store'), ['lines' => [screenLine(['pack_quantity' => '9999999.999', 'unit_price' => '99999999.99'])]])
        ->assertSessionHasNoErrors();

    expect(Ingredient::sole()->purchase_quantity)->toBe('9999999.999')
        ->and(Ingredient::sole()->price)->toBe('99999999.99');
});

test('numbers sent as JSON numbers are saved without a float drift', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('invoices.prices.store'), ['lines' => [screenLine(['pack_quantity' => 0.1, 'unit_price' => 1.1])]])
        ->assertRedirect();

    expect(Ingredient::sole()->purchase_quantity)->toBe('0.100')
        ->and(Ingredient::sole()->price)->toBe('1.10');
});

test('saving never touches the ingredient of another user', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $theirs = screenIngredient($other, 'Beurre doux');
    $before = $theirs->fresh()->getAttributes();

    $this->actingAs($user)
        ->post(route('invoices.prices.store'), ['supplier' => 'Grossiste Dupont', 'lines' => [screenLine()]])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', '1 prix enregistré dans votre liste (1 créé).');

    expect($theirs->fresh()->getAttributes())->toBe($before)
        ->and(Ingredient::count())->toBe(2)
        ->and(Ingredient::where('user_id', $user->id)->sole()->name)->toBe('Beurre doux')
        ->and(Ingredient::where('user_id', $user->id)->sole()->price_source)->toBe(PriceSource::Invoice);
});

test('fields that are not part of the contract are ignored', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)
        ->post(route('invoices.prices.store'), [
            'user_id' => $other->id,
            'lines' => [screenLine(['price_source' => 'manual', 'user_id' => $other->id, 'raw_text' => 'Beurre doux 250 g 2,19 €'])],
        ])
        ->assertSessionHasNoErrors();

    $ingredient = Ingredient::sole();
    expect($ingredient->user_id)->toBe($user->id)
        ->and($ingredient->price_source)->toBe(PriceSource::Invoice);
});

test('a failure while saving leaves the price list as it was', function () {
    $user = User::factory()->create();
    $existing = screenIngredient($user, 'Farine T55');

    Ingredient::creating(function (Ingredient $ingredient): void {
        if ($ingredient->name === 'Sel fin') {
            throw new RuntimeException('Simulated failure on the last line.');
        }
    });

    try {
        expect(fn () => app(SaveInvoicePrices::class)->handle($user, [
            screenLine(['name' => 'Farine T55', 'unit_price' => '1.05']),
            screenLine(['name' => 'Beurre doux']),
            screenLine(['name' => 'Sel fin']),
        ], null, null))->toThrow(RuntimeException::class);
    } finally {
        Ingredient::flushEventListeners();
    }

    expect(Ingredient::count())->toBe(1)
        ->and($existing->fresh()->price)->toBe('4.50')
        ->and($existing->fresh()->price_source)->toBe(PriceSource::Manual);
});

test('saving refuses lines the columns or the business rules cannot take', function (array $payload, string $errorKey) {
    $this->actingAs(User::factory()->create())
        ->post(route('invoices.prices.store'), $payload)
        ->assertSessionHasErrors($errorKey);

    expect(Ingredient::count())->toBe(0);
})->with([
    'no lines' => [['lines' => []], 'lines'],
    'lines missing' => [[], 'lines'],
    'lines is not a list' => [['lines' => 'beurre'], 'lines'],
    'name missing' => [['lines' => [screenLine(['name' => ''])]], 'lines.0.name'],
    'name only spaces' => [['lines' => [screenLine(['name' => "\u{00A0}\u{00A0}"])]], 'lines.0.name'],
    'name too long' => [['lines' => [screenLine(['name' => str_repeat('a', 256)])]], 'lines.0.name'],
    'price zero' => [['lines' => [screenLine(['unit_price' => '0'])]], 'lines.0.unit_price'],
    'price negative' => [['lines' => [screenLine(['unit_price' => '-1'])]], 'lines.0.unit_price'],
    'price not a number' => [['lines' => [screenLine(['unit_price' => '2,19'])]], 'lines.0.unit_price'],
    'price missing' => [['lines' => [screenLine(['unit_price' => ''])]], 'lines.0.unit_price'],
    'price overflows the column' => [['lines' => [screenLine(['unit_price' => '100000000'])]], 'lines.0.unit_price'],
    'price with 3 decimals' => [['lines' => [screenLine(['unit_price' => '2.195'])]], 'lines.0.unit_price'],
    'pack zero' => [['lines' => [screenLine(['pack_quantity' => '0'])]], 'lines.0.pack_quantity'],
    'pack negative' => [['lines' => [screenLine(['pack_quantity' => '-250'])]], 'lines.0.pack_quantity'],
    'pack overflows the column' => [['lines' => [screenLine(['pack_quantity' => '10000000'])]], 'lines.0.pack_quantity'],
    'pack with 4 decimals' => [['lines' => [screenLine(['pack_quantity' => '1.2345'])]], 'lines.0.pack_quantity'],
    'pack missing' => [['lines' => [screenLine(['pack_quantity' => ''])]], 'lines.0.pack_quantity'],
    'unit unknown' => [['lines' => [screenLine(['unit' => 'cup'])]], 'lines.0.unit'],
    'unit in capitals' => [['lines' => [screenLine(['unit' => 'KG'])]], 'lines.0.unit'],
    'unit missing' => [['lines' => [screenLine(['unit' => ''])]], 'lines.0.unit'],
    'second line wrong' => [['lines' => [screenLine(), screenLine(['unit_price' => '0'])]], 'lines.1.unit_price'],
    'more than 100 lines' => [['lines' => array_fill(0, 101, screenLine())], 'lines'],
    'supplier too long' => [['supplier' => str_repeat('a', 256), 'lines' => [screenLine()]], 'supplier'],
    'date in the future' => [['invoice_date' => '2999-01-01', 'lines' => [screenLine()]], 'invoice_date'],
    'date not a date' => [['invoice_date' => '10/12/2026', 'lines' => [screenLine()]], 'invoice_date'],
    'date impossible' => [['invoice_date' => '2026-02-31', 'lines' => [screenLine()]], 'invoice_date'],
    'date too old' => [['invoice_date' => '1900-01-01', 'lines' => [screenLine()]], 'invoice_date'],
]);

test('exactly 100 lines are accepted', function () {
    $lines = array_map(fn (int $i): array => screenLine(['name' => "Produit {$i}"]), range(1, 100));

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.prices.store'), ['lines' => $lines])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', '100 prix enregistrés dans votre liste (100 créés).');

    expect(Ingredient::count())->toBe(100);
});

test('today is an accepted invoice date', function () {
    $this->travelTo('2026-12-15 23:59:00');

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.prices.store'), ['invoice_date' => '2026-12-15', 'lines' => [screenLine()]])
        ->assertSessionHasNoErrors();

    expect(Ingredient::sole()->price_observed_at?->toDateTimeString())->toBe('2026-12-15 00:00:00');
});

test('the invoice text is nowhere in the database after an analysis and a save', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])
        ->assertInertia(fn ($page) => $page->has('analysis.invoice.lines', 2));

    $this->followingRedirects()
        ->post(route('invoices.prices.store'), ['supplier' => 'Grossiste Dupont', 'invoice_date' => '2026-12-10', 'lines' => [screenLine(), screenLine(['name' => 'Farine T55'])]])
        ->assertOk();

    expect(Ingredient::count())->toBe(2)
        ->and(AiCallLog::count())->toBe(1);

    // Every table, every column: what the chef saved is a price list, not an invoice.
    $everything = collect(Schema::getTableListing())
        ->map(fn (string $table): string => DB::table($table)->get()->toJson(JSON_UNESCAPED_UNICODE))
        ->implode("\n");

    expect($everything)->toContain('Beurre doux')
        ->and($everything)->not->toContain('GROSSISTE DUPONT SAS')
        ->and($everything)->not->toContain('client n°')
        ->and($everything)->not->toContain('48213')
        ->and($everything)->not->toContain('Total HT')
        ->and($everything)->not->toContain('250 g       2,19')
        ->and($everything)->not->toContain('sac 1 kg');
});

test('a second save of the same lines changes nothing but the counts', function () {
    $user = User::factory()->create();
    $payload = ['invoice_date' => '2026-12-10', 'lines' => [screenLine()]];

    $this->actingAs($user)
        ->post(route('invoices.prices.store'), $payload)
        ->assertInertiaFlash('toast.message', '1 prix enregistré dans votre liste (1 créé).');
    $this->post(route('invoices.prices.store'), $payload)
        ->assertInertiaFlash('toast.message', '1 prix enregistré dans votre liste (1 mis à jour).');

    expect(Ingredient::count())->toBe(1);
});

// ---------------------------------------------------------------------------
// A file (photo or PDF) instead of a pasted text.
// ---------------------------------------------------------------------------

const SCREEN_FILE_PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

const SCREEN_FILE_UNSUPPORTED = 'Format non pris en charge : envoyez un fichier JPG, PNG ou PDF.';

afterEach(function () {
    array_map('unlink', glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'screen-invoice-*') ?: []);
});

/**
 * An upload backed by a real temporary file, so that the server reads the real
 * content: a fake upload gets its type from its name, which proves nothing.
 */
function screenRealUpload(string $content, string $name, string $announcedType = 'image/jpeg', int $error = UPLOAD_ERR_OK): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'screen-invoice-');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, $announcedType, $error, true);
}

/**
 * A real file of exactly this many bytes, a PDF by its content.
 */
function screenPdfOfBytes(int $bytes): UploadedFile
{
    $header = "%PDF-1.4\n";

    return UploadedFile::fake()->createWithContent('facture.pdf', $header.str_repeat(' ', $bytes - strlen($header)));
}

function screenMegabytesLabel(int $kilobytes): string
{
    $tenths = intdiv($kilobytes * 10, 1024);

    return $tenths % 10 === 0 ? (string) intdiv($tenths, 10) : number_format($tenths / 10, 1, ',', '');
}

test('the invoice page tells the screen the biggest file it accepts', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('invoices.analyze'))
        ->assertInertia(fn ($page) => $page
            ->where('maxFileKb', InvoiceAnalyzer::maxFileKb())
            ->where('maxFileKb', fn (int $kb) => $kb > 0 && $kb <= 5120));
});

test('guests cannot send an invoice file', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->image('facture.jpg')])
        ->assertRedirect(route('login'));

    InvoiceExtractionAgent::assertNeverPrompted();
});

test('a JPG, a PNG or a PDF is read and the lines come back marked as read from a file', function (string $name, callable $makeFile, string $mime) {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create();

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_file' => $makeFile($name)])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('invoices/Analyze')
            ->where('analysis.outcome', 'success')
            ->where('analysis.error', null)
            ->where('analysis.invoice.source', 'file')
            ->where('analysis.invoice.supplier', 'Grossiste Dupont')
            ->has('analysis.invoice.lines', 2)
            ->where('analysis.invoice.lines.0.name', 'Beurre doux')
            ->where('analysis.invoice.lines.0.unit_price', '2.19')
            ->where('analysis.invoice.warnings', []));

    // One attachment, of the type found in the file, and a prompt without the file name.
    InvoiceExtractionAgent::assertPrompted(fn ($prompt) => $prompt->attachments->count() === 1
        && $prompt->attachments->first()->mimeType() === $mime
        && $prompt->prompt === 'Extract the purchase lines from the attached invoice.');

    $log = AiCallLog::sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->feature)->toBe('invoice_extraction')
        ->and($log->outcome)->toBe(AiCallOutcome::Success)
        ->and($log->error)->toBeNull()
        ->and(json_encode($log->getAttributes()))->not->toContain('Dupont')->not->toContain('Beurre');

    // Reading writes nothing to the price list: the chef has not ticked anything.
    expect(Ingredient::count())->toBe(0);
})->with([
    'jpg' => ['facture-dupont.jpg', fn (string $name) => UploadedFile::fake()->image($name, 40, 30), 'image/jpeg'],
    'jpeg' => ['facture-dupont.jpeg', fn (string $name) => UploadedFile::fake()->image($name, 40, 30), 'image/jpeg'],
    'png' => ['facture-dupont.png', fn (string $name) => UploadedFile::fake()->image($name, 40, 30), 'image/png'],
    'pdf' => ['facture-dupont.pdf', fn (string $name) => UploadedFile::fake()->createWithContent($name, SCREEN_FILE_PDF), 'application/pdf'],
]);

test('a PDF whose name says JPG is read as a PDF: the content decides', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => screenRealUpload(SCREEN_FILE_PDF, 'facture.jpg', 'image/jpeg')])
        ->assertSessionHasNoErrors();

    InvoiceExtractionAgent::assertPrompted(fn ($prompt) => $prompt->attachments->first()->mimeType() === 'application/pdf');
});

test('a file that is not a photo or a PDF is refused whatever its name and announced type', function (string $content, string $name, string $announcedType) {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => screenRealUpload($content, $name, $announcedType)])
        ->assertSessionHasErrors(['invoice_file' => SCREEN_FILE_UNSUPPORTED]);

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
})->with([
    'text renamed .jpg' => ["Beurre doux 250 g 2,19\nFarine 1 kg 1,05\n", 'facture.jpg', 'image/jpeg'],
    'text renamed .pdf' => ["Beurre doux 250 g 2,19\n", 'facture.pdf', 'application/pdf'],
    'Windows program renamed .jpg' => ["MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00".str_repeat("\x00", 200), 'facture.jpg', 'image/jpeg'],
    'PHP script renamed .png' => ['<?php echo shell_exec($_GET["c"]);', 'facture.png', 'image/png'],
    'SVG renamed .png' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'facture.png', 'image/png'],
    'a real .txt' => ["Beurre doux 250 g 2,19\n", 'facture.txt', 'text/plain'],
    'a real .exe' => ["MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00".str_repeat("\x00", 200), 'setup.exe', 'application/x-msdownload'],
    'an empty file' => ['', 'facture.pdf', 'application/pdf'],
]);

test('a GIF is not accepted: only JPG, PNG and PDF', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => screenRealUpload('GIF89a'.str_repeat("\x00", 60), 'facture.gif', 'image/gif')])
        ->assertSessionHasErrors(['invoice_file' => SCREEN_FILE_UNSUPPORTED]);

    InvoiceExtractionAgent::assertNeverPrompted();
});

test('a file exactly at the size limit is accepted and one byte more is refused', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();
    $limit = InvoiceAnalyzer::maxFileKb() * 1024;
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('invoices.analyze.store'), ['invoice_file' => screenPdfOfBytes($limit)])
        ->assertSessionHasNoErrors();

    InvoiceExtractionAgent::assertPromptedTimes(1);

    $this->actingAs($user)
        ->post(route('invoices.analyze.store'), ['invoice_file' => screenPdfOfBytes($limit + 1)])
        ->assertSessionHasErrors(['invoice_file' => 'Le fichier est trop gros : '.screenMegabytesLabel(InvoiceAnalyzer::maxFileKb()).' Mo au maximum.']);

    InvoiceExtractionAgent::assertPromptedTimes(1);
    expect(AiCallLog::count())->toBe(1);
});

test('a file too big is refused with the biggest size in the message, before any model call', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->create('facture.pdf', InvoiceAnalyzer::maxFileKb() + 1, 'application/pdf')])
        ->assertSessionHasErrors(['invoice_file' => 'Le fichier est trop gros : '.screenMegabytesLabel(InvoiceAnalyzer::maxFileKb()).' Mo au maximum.']);

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
});

test('a failed upload, for example above the PHP limit, gets its own message with the limit', function (int $phpError) {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $upload = screenRealUpload(SCREEN_FILE_PDF, 'facture.pdf', 'application/pdf', $phpError);
    $limit = screenMegabytesLabel(InvoiceAnalyzer::maxFileKb());

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => $upload])
        ->assertSessionHasErrors(['invoice_file' => "L'envoi du fichier a échoué. Il est peut-être plus gros que la limite de {$limit} Mo : choisissez un fichier plus léger, ou réessayez."]);

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
})->with([
    'above upload_max_filesize' => [UPLOAD_ERR_INI_SIZE],
    'above the form limit' => [UPLOAD_ERR_FORM_SIZE],
    'partly uploaded' => [UPLOAD_ERR_PARTIAL],
]);

test('the text and a file together are refused, and so is neither', function (array $payload, array $expectedErrors) {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), $payload)
        ->assertSessionHasErrors($expectedErrors);

    InvoiceExtractionAgent::assertNeverPrompted();
    expect(AiCallLog::count())->toBe(0);
})->with([
    'both' => [
        ['invoice_text' => SCREEN_INVOICE_TEXT, 'invoice_file' => UploadedFile::fake()->image('facture.jpg')],
        ['invoice_text' => 'Envoyez le texte de la facture ou un fichier, pas les deux à la fois.', 'invoice_file' => 'Envoyez le texte de la facture ou un fichier, pas les deux à la fois.'],
    ],
    'neither' => [
        [],
        ['invoice_text' => 'Collez le texte de votre facture.', 'invoice_file' => 'Choisissez un fichier à envoyer.'],
    ],
    'an empty text and no file' => [
        ['invoice_text' => '   '],
        ['invoice_text' => 'Collez le texte de votre facture.', 'invoice_file' => 'Choisissez un fichier à envoyer.'],
    ],
]);

test('an empty text beside a file does not count as a second invoice', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_text' => '', 'invoice_file' => UploadedFile::fake()->image('facture.png')])
        ->assertSessionHasNoErrors();

    InvoiceExtractionAgent::assertPromptedTimes(1);
});

test('only one file is accepted per request', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])
        ->assertSessionHasErrors(['invoice_file' => SCREEN_FILE_UNSUPPORTED]);

    InvoiceExtractionAgent::assertNeverPrompted();
});

test('a file sent as plain text is refused', function () {
    InvoiceExtractionAgent::fake()->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => 'facture.jpg'])
        ->assertSessionHasErrors(['invoice_file' => SCREEN_FILE_UNSUPPORTED]);

    InvoiceExtractionAgent::assertNeverPrompted();
});

test('a provider failure on a file says the file is still selected, not the text', function (Throwable $exception, AiCallOutcome $expected) {
    InvoiceExtractionAgent::fake(fn () => throw $exception)->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->image('facture.jpg')])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', $expected->value)
            ->where('analysis.invoice', null)
            ->where('analysis.error', fn (string $message) => str_contains($message, 'Votre fichier est toujours sélectionné') && ! str_contains($message, 'texte')));

    expect(AiCallLog::sole()->outcome)->toBe($expected);
})->with([
    'timeout' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 28, new ConnectionException('cURL error 28: Operation timed out')),
        AiCallOutcome::Timeout,
    ],
    'connection refused' => [
        fn () => ProviderConnectionException::forProvider('openrouter', 7, new ConnectionException('cURL error 7: Failed to connect')),
        AiCallOutcome::ProviderDown,
    ],
    'rate limited' => [
        fn () => RateLimitedException::forProvider('openrouter', 429),
        AiCallOutcome::RateLimited,
    ],
]);

test('a file with no readable line says so in its own words', function () {
    InvoiceExtractionAgent::fake([['schema_version' => 1, 'supplier' => null, 'invoice_date' => null, 'lines' => []]])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->image('facture.jpg')])
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', 'no_ingredients')
            ->where('analysis.error', "Aucune ligne d'achat lisible dans ce document. Vérifiez que la photo est nette et que les lignes de produits sont visibles."));
});

test('an exhausted quota blocks a file and says so', function () {
    config(['services.openrouter.quota_monthly' => 1]);
    InvoiceExtractionAgent::fake()->preventStrayPrompts();
    $user = User::factory()->create();
    AiCallLog::factory()->create(['user_id' => $user->id, 'outcome' => AiCallOutcome::Success]);

    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->image('facture.jpg')])
        ->assertInertia(fn ($page) => $page
            ->where('analysis.outcome', 'quota_exceeded')
            ->where('analysis.error', fn (string $message) => str_ends_with($message, 'Votre fichier est toujours sélectionné.'))
            ->where('quota.remaining', 0));

    InvoiceExtractionAgent::assertNeverPrompted();
});

test('the file is not kept anywhere: no disk, no session, no old input', function () {
    Storage::fake('local');
    Storage::fake('public');
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();
    $before = collect(File::allFiles(storage_path('app')))->map->getPathname()->sort()->values()->all();
    $upload = UploadedFile::fake()->createWithContent('Facture-Dupont-48213.pdf', SCREEN_FILE_PDF);

    $this->actingAs(User::factory()->create())
        ->post(route('invoices.analyze.store'), ['invoice_file' => $upload])
        ->assertRedirect(route('invoices.analyze'));

    $flashed = json_encode(session()->all());
    expect($flashed)->not->toContain('Facture-Dupont')
        ->and($flashed)->not->toContain('48213')
        ->and($flashed)->not->toContain(base64_encode(SCREEN_FILE_PDF))
        ->and($flashed)->not->toContain('%PDF')
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(Storage::disk('public')->allFiles())->toBe([])
        ->and(collect(File::allFiles(storage_path('app')))->map->getPathname()->sort()->values()->all())->toBe($before);

    // The refused file is not flashed back as old input either.
    $this->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->createWithContent('Facture-Dupont-48213.txt', 'Beurre 2,19')])
        ->assertSessionHasErrors('invoice_file');

    expect(json_encode(session()->all()))->not->toContain('Facture-Dupont')->not->toContain('48213')->not->toContain('Beurre 2,19');
});

test('the lines read from a file are saved like the lines read from a text', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();
    $user = User::factory()->create();

    $analysis = null;
    $this->actingAs($user)
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_file' => UploadedFile::fake()->image('facture.jpg')])
        ->assertInertia(function ($page) use (&$analysis) {
            $analysis = $page->toArray()['props']['analysis'];

            return $page->where('analysis.invoice.source', 'file');
        });

    // The chef ticks only the first line, as the page does after comparing it with the document.
    $line = $analysis['invoice']['lines'][0];

    $this->post(route('invoices.prices.store'), [
        'supplier' => $analysis['invoice']['supplier'],
        'invoice_date' => $analysis['invoice']['invoice_date'],
        'lines' => [Arr::only($line, ['name', 'pack_quantity', 'unit', 'unit_price'])],
    ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', '1 prix enregistré dans votre liste (1 créé).');

    $ingredient = Ingredient::sole();
    expect($ingredient->name)->toBe('Beurre doux')
        ->and($ingredient->price)->toBe('2.19')
        ->and($ingredient->price_source)->toBe(PriceSource::Invoice);
});

test('a pasted text still gives the text source', function () {
    InvoiceExtractionAgent::fake([screenModelAnswer()])->preventStrayPrompts();

    $this->actingAs(User::factory()->create())
        ->followingRedirects()
        ->post(route('invoices.analyze.store'), ['invoice_text' => SCREEN_INVOICE_TEXT])
        ->assertInertia(fn ($page) => $page->where('analysis.invoice.source', 'text'));

    InvoiceExtractionAgent::assertPrompted(fn ($prompt) => $prompt->prompt === SCREEN_INVOICE_TEXT && $prompt->attachments->isEmpty());
});
