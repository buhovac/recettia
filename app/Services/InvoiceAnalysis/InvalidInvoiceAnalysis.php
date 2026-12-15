<?php

namespace App\Services\InvoiceAnalysis;

use RuntimeException;

/**
 * The model response broke the JSON contract or a blocking business rule.
 *
 * Errors never quote the model output: they end up in ai_call_logs.error,
 * which must not hold any text of the invoice.
 */
class InvalidInvoiceAnalysis extends RuntimeException
{
    public const NO_LINES = 'no usable purchase line';

    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid invoice analysis: '.implode('; ', $errors));
    }

    /**
     * True when the answer was well formed but held no usable purchase line
     * (none found, or all dropped by the checks against the pasted text),
     * as opposed to a broken or truncated answer.
     */
    public function onlyLacksLines(): bool
    {
        return $this->errors === [self::NO_LINES];
    }
}
