<?php

namespace App\Services\PriceLookup;

use RuntimeException;
use Throwable;

/**
 * A price source did not answer or answered something unusable. It is never
 * turned into a price: the lookup fails and says so.
 */
class PriceSourceUnavailable extends RuntimeException
{
    public static function unreachable(string $source, ?Throwable $previous = null): self
    {
        return new self($source.' is unreachable or did not answer in time', 0, $previous);
    }

    public static function httpError(string $source, int $status): self
    {
        return new self($source.' answered with HTTP '.$status);
    }

    public static function unexpectedResponse(string $source): self
    {
        return new self($source.' sent an unexpected response');
    }
}
