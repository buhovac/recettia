<?php

namespace App\Services\InvoiceAnalysis;

use App\Services\RecipeAnalysis\RecipeAnalysisValidator;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;

/**
 * Checks a model response against the JSON contract and the business rules,
 * then compares each line with the pasted text.
 *
 * Model output is untrusted input. An error rejects the whole response. The
 * BR07 check drops one line, with a warning: a line whose text is not in the
 * pasted text, or whose price is not in its own text, may have been invented.
 *
 * With no pasted text (an image or a PDF) the code has no document to compare
 * with: the line is no longer looked up in it, but the price must still be a
 * number of the line text the model returns. The page then tells the chef that
 * nothing could be confirmed by the code.
 */
class InvoiceValidator
{
    public const SUPPORTED_SCHEMA_VERSIONS = [1];

    public const MAX_LINES = 100;

    private const PACK_SCALE = 3;

    private const PRICE_SCALE = 2;

    /**
     * @param  array<mixed>  $data
     * @param  string|null  $pastedText  The text the chef pasted, or null when the invoice is a file.
     *
     * @throws InvalidInvoiceAnalysis
     */
    public function validate(array $data, ?string $pastedText): ValidatedInvoice
    {
        $errors = [];
        $warnings = [];

        if (! in_array($data['schema_version'] ?? null, self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            $errors[] = 'schema_version missing or not supported';
        }

        $supplier = $this->cleanText($data['supplier'] ?? null);
        $invoiceDate = $this->validateDate($data['invoice_date'] ?? null, $warnings);
        $lines = $this->validateLines($data['lines'] ?? null, $pastedText, $errors, $warnings);

        $unknownKeys = array_diff(array_keys($data), ['schema_version', 'supplier', 'invoice_date', 'lines']);

        if ($unknownKeys !== []) {
            $warnings[] = 'Champs inattendus ignorés dans la réponse de l\'IA : '.implode(', ', $unknownKeys).'.';
        }

        if ($errors !== []) {
            throw new InvalidInvoiceAnalysis($errors);
        }

        return new ValidatedInvoice(
            supplier: $supplier,
            invoiceDate: $invoiceDate,
            lines: $lines,
            warnings: $warnings,
            source: $pastedText === null ? InvoiceSource::File : InvoiceSource::Text,
        );
    }

    private function cleanText(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }

    /**
     * @param  list<string>  $warnings
     */
    private function validateDate(mixed $value, array &$warnings): ?string
    {
        $date = is_string($value) ? trim($value) : $value;

        if ($date === null || $date === '') {
            return null;
        }

        if (is_string($date)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $date;
        }

        $warnings[] = 'Date de la facture illisible : elle est ignorée, indiquez-la vous-même.';

        return null;
    }

    /**
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @return list<array{name: string, pack_quantity: string, unit: string, unit_price: string, raw_text: string}>
     */
    private function validateLines(mixed $items, ?string $pastedText, array &$errors, array &$warnings): array
    {
        if (! is_array($items)) {
            $errors[] = 'lines missing or not a list';

            return [];
        }

        if (count($items) > self::MAX_LINES) {
            $errors[] = 'lines has more than '.self::MAX_LINES.' items';

            return [];
        }

        $errorsBefore = count($errors);
        $normalisedText = $pastedText === null ? null : $this->normalise($pastedText);
        $lines = [];

        foreach (array_values($items) as $index => $item) {
            $item = is_array($item) ? $item : [];
            $name = is_string($item['name'] ?? null) ? trim($item['name']) : '';
            $unit = $item['unit'] ?? null;
            $packQuantity = $this->toDecimal($item['pack_quantity'] ?? null)?->toScale(self::PACK_SCALE, RoundingMode::HalfUp);
            $readPrice = $this->toDecimal($item['unit_price'] ?? null);
            $lineIsBroken = false;

            if ($name === '') {
                $errors[] = "lines.{$index}.name missing";
                $lineIsBroken = true;
            }

            // BR05: a pack of zero (or less) would divide by zero in the food cost.
            if ($packQuantity === null || ! $packQuantity->isPositive()) {
                $errors[] = "lines.{$index}.pack_quantity must be a number > 0";
                $lineIsBroken = true;
            }

            if (! is_string($unit) || ! in_array($unit, RecipeAnalysisValidator::ALLOWED_UNITS, true)) {
                $errors[] = "lines.{$index}.unit not allowed";
                $lineIsBroken = true;
            }

            if ($readPrice === null || ! $readPrice->isPositive()) {
                $errors[] = "lines.{$index}.unit_price must be a number > 0";
                $lineIsBroken = true;
            }

            if ($lineIsBroken) {
                continue;
            }

            // BR07: the code never trusts a price it cannot find in the text.
            $rawText = is_string($item['raw_text'] ?? null) ? trim($item['raw_text']) : '';
            $normalisedRaw = $this->normalise($rawText);

            // For a file there is no pasted text: an empty line text is caught by the price check below.
            if ($normalisedText !== null && ($normalisedRaw === '' || ! str_contains($normalisedText, $normalisedRaw))) {
                $warnings[] = "Ligne « {$name} » écartée : son texte n'a pas été retrouvé dans la facture collée.";

                continue;
            }

            if (! $this->containsNumber($rawText, $readPrice)) {
                $warnings[] = "Ligne « {$name} » écartée : le prix lu par l'IA ({$this->euros($readPrice)}) n'apparaît pas dans le texte de la ligne.";

                continue;
            }

            $price = $readPrice->toScale(self::PRICE_SCALE, RoundingMode::HalfUp);

            if (! $price->isPositive()) {
                $warnings[] = "Ligne « {$name} » écartée : le prix ({$this->euros($readPrice)}) est inférieur à un centime.";

                continue;
            }

            if (! $price->isEqualTo($readPrice)) {
                $warnings[] = "Ligne « {$name} » : le prix lu ({$this->euros($readPrice)}) a été arrondi au centime ({$this->euros($price)}).";
            }

            $lines[] = [
                'name' => $name,
                'pack_quantity' => $packQuantity->strippedOfTrailingZeros()->toString(),
                'unit' => $unit,
                'unit_price' => $price->toString(),
                'raw_text' => $rawText,
            ];
        }

        if ($lines === [] && count($errors) === $errorsBefore) {
            $errors[] = InvalidInvoiceAnalysis::NO_LINES;
        }

        return $lines;
    }

    /**
     * Only a JSON number counts: a number written as text is a broken answer.
     */
    private function toDecimal(mixed $value): ?BigDecimal
    {
        if (! is_int($value) && ! (is_float($value) && is_finite($value))) {
            return null;
        }

        try {
            return BigDecimal::of((string) $value);
        } catch (MathException) {
            return null;
        }
    }

    /**
     * Lower case, with every run of spaces (line breaks and no-break spaces
     * included) reduced to one space.
     */
    private function normalise(string $text): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    /**
     * True when a number of the text equals the price. Numbers are compared as
     * numbers, not as strings: 2,19 and 2.19 and 2,190 all equal 2.19, but 12,19
     * does not contain 2.19.
     */
    private function containsNumber(string $text, BigDecimal $price): bool
    {
        // Second reading without the thousands spaces: "1 250,00" is 1250.00.
        $readings = [
            $text,
            preg_replace('/(?<=\d)[ \x{00A0}\x{202F}](?=\d{3}(?!\d))/u', '', $text) ?? $text,
        ];

        foreach ($readings as $reading) {
            preg_match_all('/\d+(?:[.,]\d+)*/', $reading, $matches);

            foreach ($matches[0] as $token) {
                if ($this->parseNumber($token)?->isEqualTo($price)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Reads "2,19", "2.19", "1.234,50", "1,234.50" or "1.234.567". Null when the
     * separators make no sense, for example a date such as "10.12.2026".
     */
    private function parseNumber(string $token): ?BigDecimal
    {
        $parts = preg_split('/[.,]/', $token);
        preg_match_all('/[.,]/', $token, $found);
        $separators = $found[0];

        if ($parts === false || count($parts) === 1) {
            return BigDecimal::of($token);
        }

        // A single separator is the decimal one.
        if (count($separators) === 1) {
            return BigDecimal::of($parts[0].'.'.$parts[1]);
        }

        // The same separator several times can only group thousands.
        if (count(array_unique($separators)) === 1) {
            return $this->areThousandGroups(array_slice($parts, 1)) ? BigDecimal::of(implode('', $parts)) : null;
        }

        // Two kinds: the last one is decimal, the others group thousands.
        $fraction = array_pop($parts);
        $decimalSeparator = array_pop($separators);

        if (count(array_unique($separators)) !== 1
            || $separators[0] === $decimalSeparator
            || ! $this->areThousandGroups(array_slice($parts, 1))) {
            return null;
        }

        return BigDecimal::of(implode('', $parts).'.'.$fraction);
    }

    /**
     * @param  list<string>  $groups
     */
    private function areThousandGroups(array $groups): bool
    {
        foreach ($groups as $group) {
            if (strlen($group) !== 3) {
                return false;
            }
        }

        return true;
    }

    /**
     * French display of an amount for a warning, with only the digits that matter.
     */
    private function euros(BigDecimal $amount): string
    {
        $stripped = $amount->strippedOfTrailingZeros();
        $text = $stripped->getScale() < self::PRICE_SCALE
            ? $stripped->toScale(self::PRICE_SCALE)->toString()
            : $stripped->toString();

        return str_replace('.', ',', $text).' €';
    }
}
