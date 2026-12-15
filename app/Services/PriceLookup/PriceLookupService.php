<?php

namespace App\Services\PriceLookup;

use App\Ai\Agents\PriceLookupAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Services\AiUsage\AiSpend;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

/**
 * Proposes a price for an ingredient: the code searches products, the model
 * only picks one among them, then the code reads the price and builds the
 * proposal (BR07, BR08). Nothing is saved.
 *
 * One ai_call_logs row per model call, whatever the outcome, and one for an
 * attempt blocked by the budget. The text sent to the model is never logged.
 * No call is made when there is nothing to choose from.
 *
 * This follows RecipeAnalyzer on purpose (experiment): if the experiment is
 * kept, the shared parts should move to one place.
 */
class PriceLookupService
{
    public const FEATURE = 'price_lookup';

    /**
     * Most candidates sent to the model.
     */
    public const MAX_CANDIDATES = 10;

    /**
     * Longest ingredient name, in characters.
     */
    public const MAX_NAME_LENGTH = 100;

    public function __construct(private AiSpend $spend) {}

    public function lookup(string $ingredientName, PriceLookupSource $source): PriceLookupResult
    {
        $ingredient = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $ingredientName)), self::MAX_NAME_LENGTH, '');

        if ($ingredient === '') {
            return PriceLookupResult::noProduct($ingredient);
        }

        if ($this->spend->budgetExhausted()) {
            $this->logBlocked(AiCallOutcome::BudgetExhausted);

            return PriceLookupResult::modelFailure($ingredient, AiCallOutcome::BudgetExhausted);
        }

        try {
            $candidates = array_slice($source->findProducts($ingredient, self::MAX_CANDIDATES), 0, self::MAX_CANDIDATES);
        } catch (PriceSourceUnavailable $exception) {
            return PriceLookupResult::sourceFailure($ingredient, $exception->getMessage());
        }

        if ($candidates === []) {
            return PriceLookupResult::noProduct($ingredient);
        }

        $startedAt = hrtime(true);
        $response = null;

        try {
            $response = PriceLookupAgent::make()->prompt(PriceLookupAgent::promptFor($ingredient, $candidates));
            [$chosen, $reason] = $this->readAnswer($response->toArray(), $candidates);
        } catch (Throwable $exception) {
            $outcome = $this->outcomeFor($exception);

            if ($outcome === AiCallOutcome::ProviderDown) {
                report($exception);
            }

            $this->log($startedAt, $outcome, $response, $exception);

            return PriceLookupResult::modelFailure($ingredient, $outcome, class_basename($exception));
        }

        $this->log($startedAt, AiCallOutcome::Success, $response);

        if ($chosen === null) {
            return PriceLookupResult::noMatch($ingredient, $reason);
        }

        try {
            $observation = $source->latestBelgianPrice($chosen->code);
        } catch (PriceSourceUnavailable $exception) {
            return PriceLookupResult::sourceFailure($ingredient, $exception->getMessage());
        }

        if ($observation === null) {
            return PriceLookupResult::noPrice($ingredient, $chosen, $reason);
        }

        return PriceLookupResult::found(PriceSuggestion::from($ingredient, $chosen, $observation, $reason));
    }

    /**
     * The model answer is untrusted: the code must be exactly one of the candidates' codes.
     *
     * @param  array<mixed>  $answer
     * @param  list<ProductCandidate>  $candidates
     * @return array{0: ?ProductCandidate, 1: string}
     *
     * @throws InvalidPriceLookupAnswer
     */
    private function readAnswer(array $answer, array $candidates): array
    {
        if (! array_key_exists('product_code', $answer)) {
            throw new InvalidPriceLookupAnswer('product_code is missing from the answer');
        }

        $reason = is_string($answer['reason'] ?? null) ? Str::limit(trim($answer['reason']), 300) : '';
        $code = $answer['product_code'];

        if ($code === null) {
            return [null, $reason];
        }

        if (! is_string($code)) {
            throw new InvalidPriceLookupAnswer('product_code is neither a string nor null');
        }

        foreach ($candidates as $candidate) {
            if ($candidate->code === $code) {
                return [$candidate, $reason];
            }
        }

        throw new InvalidPriceLookupAnswer('product_code is not in the list of candidates');
    }

    private function outcomeFor(Throwable $exception): AiCallOutcome
    {
        return match (true) {
            $exception instanceof InvalidPriceLookupAnswer => AiCallOutcome::InvalidResponse,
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

    private function logBlocked(AiCallOutcome $outcome): void
    {
        AiCallLog::create([
            'user_id' => null,
            'is_fake' => false,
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

    private function log(int $startedAt, AiCallOutcome $outcome, ?AgentResponse $response, ?Throwable $exception = null): void
    {
        $cost = $response?->raw?->json('usage.cost');

        AiCallLog::create([
            'user_id' => null,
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
