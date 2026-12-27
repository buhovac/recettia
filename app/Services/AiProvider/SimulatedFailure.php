<?php

namespace App\Services\AiProvider;

use App\Enums\FakeAiScenario;
use Illuminate\Http\Client\ConnectionException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

/**
 * The exception the SDK would throw for a scenario where the provider fails,
 * shared by every simulated model. Same exceptions as HandlesFailoverErrors in
 * laravel/ai.
 */
final class SimulatedFailure
{
    /**
     * Null for the scenarios where the provider answers.
     */
    public static function for(FakeAiScenario $scenario, string $provider): ?Throwable
    {
        return match ($scenario) {
            FakeAiScenario::Timeout => ProviderConnectionException::forProvider(
                $provider, 28, new ConnectionException('cURL error 28: Operation timed out (simulated)'),
            ),
            FakeAiScenario::ProviderDown => ProviderConnectionException::forProvider(
                $provider, 7, new ConnectionException('cURL error 7: Failed to connect (simulated)'),
            ),
            FakeAiScenario::CreditExhausted => InsufficientCreditsException::forProvider($provider, 402),
            FakeAiScenario::RateLimited => RateLimitedException::forProvider($provider, 429),
            FakeAiScenario::Success, FakeAiScenario::InvalidJson, FakeAiScenario::NoIngredients => null,
        };
    }
}
