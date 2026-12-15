<?php

use App\Services\InvoiceAnalysis\InvalidInvoiceAnalysis;
use App\Services\InvoiceAnalysis\InvoiceSource;
use App\Services\InvoiceAnalysis\InvoiceValidator;

const INVOICE_PASTED_TEXT = <<<'TEXT'
GROSSISTE DUPONT SAS
Facture du 10/12/2026

Beurre doux 250 g       2,19 €
Farine T55 sac 1 kg     1.05
Huile d'olive 75 cl     6,990
Crème liquide 1 l       3,20 EUR
Total HT                12,44 €
TEXT;

function validInvoicePayload(array $overrides = []): array
{
    return array_replace([
        'schema_version' => 1,
        'supplier' => 'Grossiste Dupont',
        'invoice_date' => '2026-12-10',
        'lines' => [
            ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => 'Beurre doux 250 g 2,19 €'],
            ['name' => 'Farine T55', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 sac 1 kg     1.05'],
            ['name' => "Huile d'olive", 'pack_quantity' => 75, 'unit' => 'cl', 'unit_price' => 6.99, 'raw_text' => "huile d'olive 75 cl 6,990"],
            ['name' => 'Crème liquide', 'pack_quantity' => 1.0, 'unit' => 'l', 'unit_price' => 3.2, 'raw_text' => 'Crème liquide 1 l       3,20 EUR'],
        ],
    ], $overrides);
}

/**
 * One line of the payload with its own text, validated against that same text.
 */
function invoiceLineKept(string $rawText, int|float $price): bool
{
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Produit', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => $price, 'raw_text' => $rawText],
    ]]);

    try {
        (new InvoiceValidator)->validate($payload, "Facture\n{$rawText}\nTotal");
    } catch (InvalidInvoiceAnalysis) {
        return false;
    }

    return true;
}

function invoiceErrors(array $payload, string $text = INVOICE_PASTED_TEXT): array
{
    try {
        (new InvoiceValidator)->validate($payload, $text);
    } catch (InvalidInvoiceAnalysis $exception) {
        return $exception->errors;
    }

    return [];
}

test('a valid payload is accepted and amounts are decimal strings', function () {
    $invoice = (new InvoiceValidator)->validate(validInvoicePayload(), INVOICE_PASTED_TEXT);

    expect($invoice->supplier)->toBe('Grossiste Dupont')
        ->and($invoice->invoiceDate)->toBe('2026-12-10')
        ->and($invoice->warnings)->toBe([])
        ->and($invoice->lines)->toHaveCount(4)
        ->and($invoice->lines[0])->toBe([
            'name' => 'Beurre doux',
            'pack_quantity' => '250',
            'unit' => 'g',
            'unit_price' => '2.19',
            'raw_text' => 'Beurre doux 250 g 2,19 €',
        ])
        // 1.05 stays 1.05, 6,990 becomes 6.99, 3,20 keeps its zero, a float 1.0 becomes "1".
        ->and(array_column($invoice->lines, 'unit_price'))->toBe(['2.19', '1.05', '6.99', '3.20'])
        ->and(array_column($invoice->lines, 'pack_quantity'))->toBe(['250', '1', '75', '1'])
        // The unit is kept as printed: the price is for one pack in that unit.
        ->and(array_column($invoice->lines, 'unit'))->toBe(['g', 'kg', 'cl', 'l'])
        ->and($invoice->toArray())->toMatchArray([
            'supplier' => 'Grossiste Dupont',
            'invoice_date' => '2026-12-10',
            'warnings' => [],
        ]);
});

test('a decimal pack size keeps its decimals and loses its trailing zeros', function (int|float $given, string $expected) {
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Crème liquide', 'pack_quantity' => $given, 'unit' => 'l', 'unit_price' => 3.2, 'raw_text' => 'Crème liquide 1 l       3,20 EUR'],
    ]]);

    expect((new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT)->lines[0]['pack_quantity'])->toBe($expected);
})->with([
    'half' => [0.5, '0.5'],
    'three decimals' => [0.125, '0.125'],
    'whole as float' => [2.0, '2'],
    'more than three decimals is rounded' => [1.2346, '1.235'],
]);

test('every price format of the text is accepted', function (string $rawText, int|float $price) {
    expect(invoiceLineKept($rawText, $price))->toBeTrue();
})->with([
    'comma' => ['Beurre 250 g 2,19', 2.19],
    'dot' => ['Beurre 250 g 2.19', 2.19],
    'three decimals' => ['Beurre 250 g 2,190', 2.19],
    'with the euro sign' => ['Beurre 250 g 2.19 €', 2.19],
    'euro sign glued' => ['Beurre 250 g 2,19€', 2.19],
    'followed by EUR' => ['Beurre 250 g 2,19 EUR', 2.19],
    'per kilogram' => ['Beurre 250 g 2,19 €/kg', 2.19],
    'integer price' => ['Sel 1 kg 3 €', 3],
    'thousands space' => ['Cuve 1 250,00 €', 1250],
    'thousands dot, decimal comma' => ['Cuve 1.250,00 €', 1250],
    'thousands comma, decimal dot' => ['Cuve 1,250.00 €', 1250],
    'price among other numbers' => ['Beurre 250 g x4 2,19 TVA 5,5%', 2.19],
]);

test('a price that is not a number of the line drops the line', function (string $rawText, int|float $price) {
    expect(invoiceLineKept($rawText, $price))->toBeFalse();
})->with([
    'absent' => ['Beurre 250 g 2,19', 2.91],
    'only part of another number' => ['Beurre 250 g 12,19', 2.19],
    'decimal point out by a factor 100' => ['Beurre 250 g 2,19', 219],
    'a date, not a price' => ['Beurre 250 g 10.12.2026', 10.12],
    'no number at all' => ['Beurre 250 g offert', 2.19],
]);

test('a line whose price is not in its text is dropped with a warning, the others are kept', function () {
    $payload = validInvoicePayload();
    $payload['lines'][1]['unit_price'] = 9.99;

    $invoice = (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);

    expect(array_column($invoice->lines, 'name'))->toBe(['Beurre doux', "Huile d'olive", 'Crème liquide'])
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('« Farine T55 »')
        ->and($invoice->warnings[0])->toContain('9,99 €')
        ->and($invoice->warnings[0])->toContain('écartée');
});

test('a line whose text is not in the pasted text is dropped with a warning', function () {
    $payload = validInvoicePayload();
    $payload['lines'][0]['raw_text'] = 'Beurre demi-sel 250 g 2,19 €';

    $invoice = (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);

    expect($invoice->lines)->toHaveCount(3)
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('« Beurre doux »')
        ->and($invoice->warnings[0])->toContain("n'a pas été retrouvé");
});

test('the text comparison ignores case and the number of spaces', function () {
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => "BEURRE   DOUX\n250 g\u{00A0}2,19 €"],
    ]]);

    expect((new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT)->lines)->toHaveCount(1);
});

test('an empty or missing raw_text drops the line', function (mixed $rawText) {
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => $rawText],
        ['name' => 'Farine T55', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 sac 1 kg     1.05'],
    ]]);

    $invoice = (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);

    expect(array_column($invoice->lines, 'name'))->toBe(['Farine T55'])
        ->and($invoice->warnings)->toHaveCount(1);
})->with([
    'empty' => [''],
    'spaces only' => ['   '],
    'null' => [null],
    'not a string' => [250],
]);

test('when every line is dropped the answer is rejected as having no line', function () {
    $payload = validInvoicePayload();

    foreach ($payload['lines'] as $index => $line) {
        $payload['lines'][$index]['raw_text'] .= ' invented';
    }

    try {
        (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);
        $this->fail('The answer should have been rejected.');
    } catch (InvalidInvoiceAnalysis $exception) {
        expect($exception->errors)->toBe([InvalidInvoiceAnalysis::NO_LINES])
            ->and($exception->onlyLacksLines())->toBeTrue();
    }
});

test('an empty list of lines is rejected as having no line', function () {
    expect(invoiceErrors(validInvoicePayload(['lines' => []])))->toBe([InvalidInvoiceAnalysis::NO_LINES]);
});

test('blocking rules reject the whole response', function (array $payload, string $expectedError) {
    expect(invoiceErrors($payload))->toContain($expectedError);
})->with(function () {
    $line = fn (array $changes): array => validInvoicePayload(['lines' => [
        array_replace(validInvoicePayload()['lines'][0], $changes),
    ]]);

    return [
        'unsupported schema version' => [validInvoicePayload(['schema_version' => 2]), 'schema_version missing or not supported'],
        'missing schema version' => [array_diff_key(validInvoicePayload(), ['schema_version' => 1]), 'schema_version missing or not supported'],
        'empty response' => [[], 'schema_version missing or not supported'],
        'lines missing' => [array_diff_key(validInvoicePayload(), ['lines' => 1]), 'lines missing or not a list'],
        'lines not a list' => [validInvoicePayload(['lines' => 'Beurre 2,19']), 'lines missing or not a list'],
        'more than 100 lines' => [validInvoicePayload(['lines' => array_fill(0, 101, validInvoicePayload()['lines'][0])]), 'lines has more than 100 items'],
        'missing name' => [$line(['name' => '  ']), 'lines.0.name missing'],
        'zero pack (BR05)' => [$line(['pack_quantity' => 0]), 'lines.0.pack_quantity must be a number > 0'],
        'negative pack' => [$line(['pack_quantity' => -250]), 'lines.0.pack_quantity must be a number > 0'],
        'pack as text' => [$line(['pack_quantity' => '250']), 'lines.0.pack_quantity must be a number > 0'],
        'pack that rounds to zero' => [$line(['pack_quantity' => 0.0004]), 'lines.0.pack_quantity must be a number > 0'],
        'unknown unit' => [$line(['unit' => 'cup']), 'lines.0.unit not allowed'],
        'unit in capitals' => [$line(['unit' => 'KG']), 'lines.0.unit not allowed'],
        'missing unit' => [$line(['unit' => null]), 'lines.0.unit not allowed'],
        'zero price' => [$line(['unit_price' => 0]), 'lines.0.unit_price must be a number > 0'],
        'negative price' => [$line(['unit_price' => -2.19]), 'lines.0.unit_price must be a number > 0'],
        'price as text' => [$line(['unit_price' => '2,19']), 'lines.0.unit_price must be a number > 0'],
    ];
});

test('exactly 100 lines are accepted', function () {
    $lines = array_fill(0, 100, validInvoicePayload()['lines'][0]);

    expect((new InvoiceValidator)->validate(validInvoicePayload(['lines' => $lines]), INVOICE_PASTED_TEXT)->lines)->toHaveCount(100);
});

test('a broken line rejects the answer even when the other lines are good', function () {
    $payload = validInvoicePayload();
    $payload['lines'][2]['pack_quantity'] = 0;

    expect(invoiceErrors($payload))->toBe(['lines.2.pack_quantity must be a number > 0']);
});

test('errors never quote the model output or the invoice', function () {
    $payload = validInvoicePayload();
    $payload['lines'][0]['unit'] = 'Grossiste Dupont';
    $payload['lines'][0]['unit_price'] = 'Beurre doux 2,19';

    $errors = invoiceErrors($payload);

    expect($errors)->toBe(['lines.0.unit not allowed', 'lines.0.unit_price must be a number > 0']);
});

test('the invoice date must be a real YYYY-MM-DD date, otherwise it is dropped with a warning', function (mixed $date) {
    $invoice = (new InvoiceValidator)->validate(validInvoicePayload(['invoice_date' => $date]), INVOICE_PASTED_TEXT);

    expect($invoice->invoiceDate)->toBeNull()
        ->and($invoice->lines)->toHaveCount(4)
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('Date de la facture');
})->with([
    'day-first format' => ['10/12/2026'],
    'impossible day' => ['2026-02-30'],
    'impossible month' => ['2026-13-01'],
    'with a time' => ['2026-12-10T08:00:00'],
    'not a string' => [20261210],
]);

test('a missing or null date and supplier give null without a warning', function () {
    $payload = array_diff_key(validInvoicePayload(), ['supplier' => 1, 'invoice_date' => 1]);

    $invoice = (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);

    expect($invoice->supplier)->toBeNull()
        ->and($invoice->invoiceDate)->toBeNull()
        ->and($invoice->warnings)->toBe([]);

    $invoice = (new InvoiceValidator)->validate(validInvoicePayload(['supplier' => '  ', 'invoice_date' => null]), INVOICE_PASTED_TEXT);

    expect($invoice->supplier)->toBeNull()
        ->and($invoice->invoiceDate)->toBeNull()
        ->and($invoice->warnings)->toBe([]);
});

test('a price with more than two decimals is rounded with a warning', function () {
    $text = 'Sucre 1 kg 1,255';
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Sucre', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.255, 'raw_text' => $text],
    ]]);

    $invoice = (new InvoiceValidator)->validate($payload, $text);

    expect($invoice->lines[0]['unit_price'])->toBe('1.26')
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('1,255 €')
        ->and($invoice->warnings[0])->toContain('1,26 €');
});

test('a price below one cent is dropped with a warning, not rejected', function () {
    $text = "Poivre 1 g 0,004\nSel 1 kg 0,90";
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Poivre', 'pack_quantity' => 1, 'unit' => 'g', 'unit_price' => 0.004, 'raw_text' => 'Poivre 1 g 0,004'],
        ['name' => 'Sel', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 0.9, 'raw_text' => 'Sel 1 kg 0,90'],
    ]]);

    $invoice = (new InvoiceValidator)->validate($payload, $text);

    expect(array_column($invoice->lines, 'name'))->toBe(['Sel'])
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('« Poivre »');
});

test('unexpected top-level fields become a warning', function () {
    $payload = validInvoicePayload();
    $payload['total'] = 12.44;

    $invoice = (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);

    expect($invoice->lines)->toHaveCount(4)
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('total');
});

/**
 * A payload as the model would read it from a photo: no pasted text exists, so
 * the only text the code has is the raw_text of each line.
 */
function fileModeInvoicePayload(array $lineChanges = []): array
{
    return validInvoicePayload(['lines' => [
        array_replace(
            ['name' => 'Beurre doux', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => 'Beurre doux 250 g 2,19 €'],
            $lineChanges,
        ),
        ['name' => 'Farine T55', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 sac 1 kg     1.05'],
    ]]);
}

test('a pasted text gives the text source and a file gives the file source', function () {
    $fromText = (new InvoiceValidator)->validate(validInvoicePayload(), INVOICE_PASTED_TEXT);
    $fromFile = (new InvoiceValidator)->validate(fileModeInvoicePayload(), null);

    expect($fromText->source)->toBe(InvoiceSource::Text)
        ->and($fromText->toArray()['source'])->toBe('text')
        ->and($fromFile->source)->toBe(InvoiceSource::File)
        ->and($fromFile->toArray()['source'])->toBe('file');
});

test('with a file, lines are accepted without any pasted text to compare with', function () {
    $invoice = (new InvoiceValidator)->validate(fileModeInvoicePayload(), null);

    expect($invoice->lines)->toHaveCount(2)
        ->and($invoice->warnings)->toBe([])
        ->and($invoice->lines[0])->toBe([
            'name' => 'Beurre doux',
            'pack_quantity' => '250',
            'unit' => 'g',
            'unit_price' => '2.19',
            'raw_text' => 'Beurre doux 250 g 2,19 €',
        ])
        ->and($invoice->supplier)->toBe('Grossiste Dupont')
        ->and($invoice->invoiceDate)->toBe('2026-12-10');
});

test('a line whose text is not in the pasted text is dropped, but kept for a file', function () {
    $payload = fileModeInvoicePayload(['raw_text' => 'Beurre demi-sel 250 g 2,19 €']);

    $fromText = (new InvoiceValidator)->validate($payload, INVOICE_PASTED_TEXT);
    $fromFile = (new InvoiceValidator)->validate($payload, null);

    expect(array_column($fromText->lines, 'name'))->toBe(['Farine T55'])
        ->and($fromText->warnings[0])->toContain("n'a pas été retrouvé")
        ->and(array_column($fromFile->lines, 'name'))->toBe(['Beurre doux', 'Farine T55'])
        ->and($fromFile->warnings)->toBe([]);
});

test('with a file, a price that is not in its own line text drops the line with a warning (BR07)', function () {
    $invoice = (new InvoiceValidator)->validate(fileModeInvoicePayload(['unit_price' => 9.99]), null);

    expect(array_column($invoice->lines, 'name'))->toBe(['Farine T55'])
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('« Beurre doux »')
        ->and($invoice->warnings[0])->toContain('9,99 €')
        ->and($invoice->warnings[0])->toContain('écartée')
        ->and($invoice->source)->toBe(InvoiceSource::File);
});

test('with a file, the price formats of the line text are read as for a pasted text', function (string $rawText, int|float $price, bool $kept) {
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Produit', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => $price, 'raw_text' => $rawText],
        ['name' => 'Farine T55', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 sac 1 kg 1,05'],
    ]]);

    $names = array_column((new InvoiceValidator)->validate($payload, null)->lines, 'name');

    expect(in_array('Produit', $names, true))->toBe($kept);
})->with([
    'comma' => ['Beurre 250 g 2,19', 2.19, true],
    'thousands space' => ['Cuve 1 250,00 €', 1250, true],
    'only part of another number' => ['Beurre 250 g 12,19', 2.19, false],
    'a date, not a price' => ['Beurre 250 g 10.12.2026', 10.12, false],
    'decimal point out by a factor 100' => ['Beurre 250 g 2,19', 219, false],
]);

test('with a file, an empty or missing line text drops the line with a warning', function (mixed $rawText) {
    $invoice = (new InvoiceValidator)->validate(fileModeInvoicePayload(['raw_text' => $rawText]), null);

    expect(array_column($invoice->lines, 'name'))->toBe(['Farine T55'])
        ->and($invoice->warnings)->toHaveCount(1)
        ->and($invoice->warnings[0])->toContain('« Beurre doux »');
})->with([
    'empty' => [''],
    'spaces only' => ['   '],
    'null' => [null],
    'not a string' => [250],
]);

test('with a file, the blocking rules still reject the whole response', function (array $lineChanges, string $expectedError) {
    try {
        (new InvoiceValidator)->validate(fileModeInvoicePayload($lineChanges), null);
        $this->fail('The answer should have been rejected.');
    } catch (InvalidInvoiceAnalysis $exception) {
        expect($exception->errors)->toContain($expectedError);
    }
})->with([
    'zero pack (BR05)' => [['pack_quantity' => 0], 'lines.0.pack_quantity must be a number > 0'],
    'negative pack' => [['pack_quantity' => -250], 'lines.0.pack_quantity must be a number > 0'],
    'unknown unit' => [['unit' => 'cup'], 'lines.0.unit not allowed'],
    'zero price' => [['unit_price' => 0], 'lines.0.unit_price must be a number > 0'],
    'price as text' => [['unit_price' => '2,19'], 'lines.0.unit_price must be a number > 0'],
    'missing name' => [['name' => '  '], 'lines.0.name missing'],
]);

test('with a file, the schema, the line maximum and the no-line rule still apply', function () {
    $errorsFor = function (array $payload): array {
        try {
            (new InvoiceValidator)->validate($payload, null);
        } catch (InvalidInvoiceAnalysis $exception) {
            return $exception->errors;
        }

        return [];
    };

    $line = fileModeInvoicePayload()['lines'][0];

    expect($errorsFor(validInvoicePayload(['schema_version' => 2])))->toContain('schema_version missing or not supported')
        ->and($errorsFor(validInvoicePayload(['lines' => array_fill(0, 101, $line)])))->toBe(['lines has more than 100 items'])
        ->and($errorsFor(validInvoicePayload(['lines' => []])))->toBe([InvalidInvoiceAnalysis::NO_LINES])
        // Every line dropped because its price is not in its own text: nothing usable is left.
        ->and($errorsFor(validInvoicePayload(['lines' => [array_replace($line, ['unit_price' => 7.77])]])))->toBe([InvalidInvoiceAnalysis::NO_LINES]);

    $hundred = (new InvoiceValidator)->validate(validInvoicePayload(['lines' => array_fill(0, 100, $line)]), null);

    expect($hundred->lines)->toHaveCount(100);
});

test('with a file, a price with more than two decimals is rounded with a warning and a price below one cent is dropped', function () {
    $payload = validInvoicePayload(['lines' => [
        ['name' => 'Sucre', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.255, 'raw_text' => 'Sucre 1 kg 1,255'],
        ['name' => 'Poivre', 'pack_quantity' => 1, 'unit' => 'g', 'unit_price' => 0.004, 'raw_text' => 'Poivre 1 g 0,004'],
    ]]);

    $invoice = (new InvoiceValidator)->validate($payload, null);

    expect(array_column($invoice->lines, 'unit_price'))->toBe(['1.26'])
        ->and($invoice->warnings)->toHaveCount(2)
        ->and($invoice->warnings[0])->toContain('arrondi')
        ->and($invoice->warnings[1])->toContain('« Poivre »');
});
