<?php

namespace App\Services\InvoiceAnalysis;

/**
 * A model response that passed validation. Amounts are decimal strings, never
 * floats: pack_quantity without trailing zeros, unit_price with 2 decimals.
 * The price is for ONE pack of pack_quantity unit.
 *
 * For a file, the code could not compare the lines with the document: the page
 * reads `source` to tell the chef that only they can check the prices.
 */
final readonly class ValidatedInvoice
{
    /**
     * @param  list<array{name: string, pack_quantity: string, unit: string, unit_price: string, raw_text: string}>  $lines
     * @param  list<string>  $warnings
     */
    public function __construct(
        public ?string $supplier,
        public ?string $invoiceDate,
        public array $lines,
        public array $warnings,
        public InvoiceSource $source = InvoiceSource::Text,
    ) {}

    /**
     * @return array{supplier: ?string, invoice_date: ?string, lines: list<array{name: string, pack_quantity: string, unit: string, unit_price: string, raw_text: string}>, warnings: list<string>, source: string}
     */
    public function toArray(): array
    {
        return [
            'supplier' => $this->supplier,
            'invoice_date' => $this->invoiceDate,
            'lines' => $this->lines,
            'warnings' => $this->warnings,
            'source' => $this->source->value,
        ];
    }
}
