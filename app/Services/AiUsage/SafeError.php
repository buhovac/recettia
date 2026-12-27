<?php

namespace App\Services\AiUsage;

use App\Models\User;
use App\Services\InvoiceAnalysis\InvalidInvoiceAnalysis;
use App\Services\RecipeAnalysis\InvalidRecipeAnalysis;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

/**
 * What a failed model call may leave in ai_call_logs.error and in the Laravel
 * log: never a text written by the provider, because it can echo the recipe,
 * the invoice or the file that was sent (the /legal page promises it).
 *
 * Only messages with a fixed wording are kept. For the others, the class and
 * the codes that help to find the cause are enough.
 */
final class SafeError
{
    /** Exceptions whose message is a fixed sentence, without any outside text. */
    private const FIXED_MESSAGES = [
        InvalidRecipeAnalysis::class,
        InvalidInvoiceAnalysis::class,
        ProviderConnectionException::class,
        InsufficientCreditsException::class,
        RateLimitedException::class,
        ProviderOverloadedException::class,
    ];

    public static function describe(Throwable $exception): string
    {
        $message = in_array($exception::class, self::FIXED_MESSAGES, true)
            ? $exception->getMessage()
            : trim(self::codes($exception).' [removed]');

        return Str::limit(class_basename($exception).': '.$message, 490);
    }

    /**
     * Writes an unexpected failure to the Laravel log. Not report(): it would log
     * the raw message and the previous exceptions.
     */
    public static function log(string $title, Throwable $exception, ?User $user): void
    {
        $previous = $exception->getPrevious();

        Log::error($title.' '.self::describe($exception), [
            'userId' => $user?->id,
            'at' => $exception->getFile().':'.$exception->getLine(),
            'previous' => $previous === null ? null : self::describe($previous),
        ]);
    }

    private static function codes(Throwable $exception): string
    {
        if ($exception instanceof RequestException) {
            return 'HTTP '.$exception->response->status();
        }

        // "cURL error 7", or the error type of "OpenRouter Error: [type] text".
        $found = preg_match('/^(cURL error \d{1,3}|OpenRouter Error: \[[a-z0-9_]{1,40}\])/', $exception->getMessage(), $match);

        return $found === 1 ? $match[1] : '';
    }
}
