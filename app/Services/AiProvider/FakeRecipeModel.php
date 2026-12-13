<?php

namespace App\Services\AiProvider;

use App\Enums\FakeAiScenario;
use Illuminate\Http\Client\ConnectionException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\RateLimitedException;

/**
 * Stands in for the model call only. It returns what the model would return,
 * or throws what the SDK would throw, so validation, outcome mapping, logging
 * and messages all run for real. No network call, no waiting.
 */
class FakeRecipeModel
{
    public const PROVIDER = 'fake';

    /**
     * @return array<string, mixed> The raw structured output, before validation.
     */
    public function answer(FakeAiScenario $scenario): array
    {
        return match ($scenario) {
            FakeAiScenario::Success => self::cannedAnalysis(),
            FakeAiScenario::NoIngredients => [...self::cannedAnalysis(), 'ingredients' => [], 'allergens' => []],
            // The validator rejects it, as it would a broken or truncated answer.
            FakeAiScenario::InvalidJson => ['schema_version' => 1, 'dish' => 'not an object'],
            // Same exceptions as HandlesFailoverErrors in laravel/ai.
            FakeAiScenario::Timeout => throw ProviderConnectionException::forProvider(
                self::PROVIDER, 28, new ConnectionException('cURL error 28: Operation timed out (simulated)'),
            ),
            FakeAiScenario::ProviderDown => throw ProviderConnectionException::forProvider(
                self::PROVIDER, 7, new ConnectionException('cURL error 7: Failed to connect (simulated)'),
            ),
            FakeAiScenario::CreditExhausted => throw InsufficientCreditsException::forProvider(self::PROVIDER, 402),
            FakeAiScenario::RateLimited => throw RateLimitedException::forProvider(self::PROVIDER, 429),
        };
    }

    /**
     * Model name written to ai_call_logs, so the dashboard shows the scenario.
     */
    public function modelName(FakeAiScenario $scenario): string
    {
        return 'fake/'.$scenario->value;
    }

    /**
     * @return array<string, mixed>
     */
    private static function cannedAnalysis(): array
    {
        return [
            'schema_version' => 1,
            'dish' => ['name' => 'Risotto aux crevettes (simulé)', 'portions' => 4],
            'ingredients' => [
                ['name' => 'riz arborio', 'quantity' => 320, 'unit' => 'g', 'note' => null],
                ['name' => 'crevettes décortiquées', 'quantity' => 400, 'unit' => 'g', 'note' => null],
                ['name' => 'beurre', 'quantity' => 60, 'unit' => 'g', 'note' => null],
                ['name' => 'vin blanc sec', 'quantity' => 15, 'unit' => 'cl', 'note' => null],
                ['name' => 'céleri', 'quantity' => 1, 'unit' => 'piece', 'note' => '1 branche'],
            ],
            'allergens' => [
                ['code' => 'crustaceans', 'source_ingredients' => ['crevettes décortiquées']],
                ['code' => 'milk', 'source_ingredients' => ['beurre']],
                ['code' => 'sulphites', 'source_ingredients' => ['vin blanc sec']],
                ['code' => 'celery', 'source_ingredients' => ['céleri']],
            ],
        ];
    }
}
