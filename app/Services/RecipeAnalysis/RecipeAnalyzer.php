<?php

namespace App\Services\RecipeAnalysis;

use App\Ai\Agents\RecipeAnalysisAgent;
use App\Enums\AiCallOutcome;
use App\Enums\FakeAiScenario;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiProvider\AiProviderSettings;
use App\Services\AiProvider\FakeRecipeModel;
use App\Services\AiUsage\AiQuota;
use App\Services\AiUsage\AiSpend;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

/**
 * Sends a recipe to the model, validates the answer and logs the call.
 *
 * Every call writes one ai_call_logs row, whatever the outcome, and so does an
 * attempt blocked by the budget or the quota. The recipe text itself is never
 * logged.
 *
 * In simulated mode (AiProviderSettings), FakeRecipeModel replaces the model
 * call only: the rest runs as usual and the row is logged with is_fake = true.
 */
class RecipeAnalyzer
{
    public const FEATURE = 'recipe_analysis';

    public function __construct(
        private RecipeAnalysisValidator $validator,
        private AiSpend $spend,
        private AiQuota $quota,
        private AiProviderSettings $provider,
        private FakeRecipeModel $fakeModel,
    ) {}

    public function analyze(string $recipeText, ?User $user): RecipeAnalysisResult
    {
        $scenario = $this->provider->activeScenario();
        $blocked = $this->blockedOutcome($user, simulated: $scenario !== null);

        if ($blocked !== null) {
            $this->logBlocked($user, $blocked, $scenario !== null);

            return RecipeAnalysisResult::failure($blocked);
        }

        $startedAt = hrtime(true);
        $response = null;

        try {
            if ($scenario === null) {
                $response = RecipeAnalysisAgent::make()->prompt($recipeText);
                $output = $response->toArray();
            } else {
                $output = $this->fakeModel->answer($scenario);
            }

            $recipe = $this->validator->validate($output);

            $this->log($user, $startedAt, AiCallOutcome::Success, $response, scenario: $scenario);

            return RecipeAnalysisResult::success($recipe);
        } catch (Throwable $exception) {
            $outcome = $this->outcomeFor($exception);

            if ($outcome === AiCallOutcome::ProviderDown && $scenario === null) {
                report($exception);
            }

            $this->log($user, $startedAt, $outcome, $response, $exception, $scenario);

            return RecipeAnalysisResult::failure($outcome);
        }
    }

    /**
     * Budget first: a user must not wait for a quota reset that would change nothing.
     */
    private function blockedOutcome(?User $user, bool $simulated): ?AiCallOutcome
    {
        return match (true) {
            // A simulated call costs nothing: a spent budget must not block a demo.
            ! $simulated && $this->spend->budgetExhausted() => AiCallOutcome::BudgetExhausted,
            $user !== null && $this->quota->exhaustedFor($user) => AiCallOutcome::QuotaExceeded,
            default => null,
        };
    }

    private function outcomeFor(Throwable $exception): AiCallOutcome
    {
        return match (true) {
            $exception instanceof InvalidRecipeAnalysis && $exception->onlyLacksIngredients() => AiCallOutcome::NoIngredients,
            $exception instanceof InvalidRecipeAnalysis => AiCallOutcome::InvalidResponse,
            $exception instanceof InsufficientCreditsException => AiCallOutcome::CreditExhausted,
            // The SDK throws these for HTTP 429 and for 502/503/504/520/522/524 (529 on Anthropic).
            $exception instanceof RateLimitedException,
            $exception instanceof ProviderOverloadedException => AiCallOutcome::RateLimited,
            $exception instanceof ProviderConnectionException && $this->isTimeout($exception) => AiCallOutcome::Timeout,
            default => AiCallOutcome::ProviderDown,
        };
    }

    private function isTimeout(Throwable $exception): bool
    {
        $messages = $exception->getMessage().' '.$exception->getPrevious()?->getMessage();

        return Str::contains($messages, ['timed out', 'cURL error 28'], ignoreCase: true);
    }

    private function logBlocked(?User $user, AiCallOutcome $outcome, bool $isFake): void
    {
        AiCallLog::create([
            'user_id' => $user?->id,
            'is_fake' => $isFake,
            'feature' => self::FEATURE,
            'provider' => (string) config('ai.default'),
            'model' => (string) config('ai.providers.openrouter.models.text.default'),
            'tokens_in' => 0,
            'tokens_out' => 0,
            'cost_usd' => '0',
            'duration_ms' => 0,
            'outcome' => $outcome,
            'error' => 'Blocked before the model call: '.$outcome->value,
        ]);
    }

    private function log(
        ?User $user,
        int $startedAt,
        AiCallOutcome $outcome,
        ?AgentResponse $response,
        ?Throwable $exception = null,
        ?FakeAiScenario $scenario = null,
    ): void {
        $cost = $response?->raw?->json('usage.cost');

        if ($scenario !== null) {
            // A simulated call costs nothing and is never billed.
            AiCallLog::create([
                'user_id' => $user?->id,
                'is_fake' => true,
                'feature' => self::FEATURE,
                'provider' => FakeRecipeModel::PROVIDER,
                'model' => $this->fakeModel->modelName($scenario),
                'tokens_in' => 0,
                'tokens_out' => 0,
                'cost_usd' => '0',
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'outcome' => $outcome,
                'error' => $exception === null ? null : $this->errorText($exception),
            ]);

            return;
        }

        AiCallLog::create([
            'user_id' => $user?->id,
            'feature' => self::FEATURE,
            'provider' => $response->meta->provider ?? (string) config('ai.default'),
            'model' => $response->meta->model ?? (string) config('ai.providers.openrouter.models.text.default'),
            'tokens_in' => $response->usage->inputTokens ?? 0,
            'tokens_out' => $response->usage->outputTokens ?? 0,
            'cost_usd' => is_numeric($cost) ? (string) $cost : null,
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'outcome' => $outcome,
            'error' => $exception === null ? null : $this->errorText($exception),
        ]);
    }

    private function errorText(Throwable $exception): string
    {
        return Str::limit(class_basename($exception).': '.$exception->getMessage(), 490);
    }
}
