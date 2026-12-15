<?php

namespace App\Services\InvoiceAnalysis;

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\User;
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
 * Sends the pasted text of an invoice to the model, validates the answer and
 * logs the call.
 *
 * Every call writes one ai_call_logs row, whatever the outcome, and so does an
 * attempt blocked by the budget or the quota. The invoice text itself is never
 * logged. There is no simulated mode for invoices.
 *
 * This follows RecipeAnalyzer on purpose (experiment): if the experiment is
 * kept, the shared parts should move to one place.
 */
class InvoiceAnalyzer
{
    public const FEATURE = 'invoice_extraction';

    /**
     * Longest pasted text, in characters. The caller (the screen request) enforces it.
     */
    public const MAX_LENGTH = 8000;

    public function __construct(
        private InvoiceValidator $validator,
        private AiSpend $spend,
        private AiQuota $quota,
    ) {}

    public function analyze(string $invoiceText, ?User $user): InvoiceAnalysisResult
    {
        $blocked = $this->blockedOutcome($user);

        if ($blocked !== null) {
            $this->logBlocked($user, $blocked);

            return InvoiceAnalysisResult::failure($blocked);
        }

        $startedAt = hrtime(true);
        $response = null;

        try {
            $response = InvoiceExtractionAgent::make()->prompt($invoiceText);
            $invoice = $this->validator->validate($response->toArray(), $invoiceText);

            $this->log($user, $startedAt, AiCallOutcome::Success, $response);

            return InvoiceAnalysisResult::success($invoice);
        } catch (Throwable $exception) {
            $outcome = $this->outcomeFor($exception);

            if ($outcome === AiCallOutcome::ProviderDown) {
                report($exception);
            }

            $this->log($user, $startedAt, $outcome, $response, $exception);

            return InvoiceAnalysisResult::failure($outcome);
        }
    }

    /**
     * Budget first: a user must not wait for a quota reset that would change nothing.
     */
    private function blockedOutcome(?User $user): ?AiCallOutcome
    {
        return match (true) {
            $this->spend->budgetExhausted() => AiCallOutcome::BudgetExhausted,
            $user !== null && $this->quota->exhaustedFor($user) => AiCallOutcome::QuotaExceeded,
            default => null,
        };
    }

    private function outcomeFor(Throwable $exception): AiCallOutcome
    {
        return match (true) {
            $exception instanceof InvalidInvoiceAnalysis && $exception->onlyLacksLines() => AiCallOutcome::NoIngredients,
            $exception instanceof InvalidInvoiceAnalysis => AiCallOutcome::InvalidResponse,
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

    private function logBlocked(?User $user, AiCallOutcome $outcome): void
    {
        AiCallLog::create([
            'user_id' => $user?->id,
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

    private function log(
        ?User $user,
        int $startedAt,
        AiCallOutcome $outcome,
        ?AgentResponse $response,
        ?Throwable $exception = null,
    ): void {
        $cost = $response?->raw?->json('usage.cost');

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
