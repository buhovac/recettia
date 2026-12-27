<?php

namespace App\Services\InvoiceAnalysis;

use App\Ai\Agents\InvoiceExtractionAgent;
use App\Enums\AiCallOutcome;
use App\Enums\FakeAiScenario;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\AiProvider\AiProviderSettings;
use App\Services\AiProvider\FakeInvoiceModel;
use App\Services\AiProvider\FakeRecipeModel;
use App\Services\AiUsage\AiQuota;
use App\Services\AiUsage\AiSpend;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;
use Throwable;

/**
 * Sends a supplier invoice, pasted as text or sent as a photo or a PDF, to the
 * model, validates the answer and logs the call.
 *
 * Every call writes one ai_call_logs row, whatever the outcome, and so does an
 * attempt blocked by the budget or the quota. Neither the invoice text nor the
 * file (its content or its name) is ever logged.
 *
 * In simulated mode (AiProviderSettings), FakeInvoiceModel replaces the model
 * call: the text or the file is not even read, and the row has is_fake = true.
 *
 * A file lives only as long as the request: it is read from PHP's temporary
 * upload, sent as base64 in the model request, and never stored anywhere.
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

    /**
     * Biggest file, in kilobytes (5 MB). maxFileKb() lowers it to what PHP accepts.
     */
    public const MAX_FILE_KB = 5120;

    /**
     * What the server detects in the file itself (never what the browser claims).
     * The screen request enforces it.
     */
    public const FILE_MIME_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];

    /**
     * The same fixed sentence for every file: it never holds the file name,
     * which can hold personal data.
     */
    private const FILE_PROMPT = 'Extract the purchase lines from the attached invoice.';

    public function __construct(
        private InvoiceValidator $validator,
        private AiSpend $spend,
        private AiQuota $quota,
        private AiProviderSettings $provider,
        private FakeInvoiceModel $fakeModel,
    ) {}

    /**
     * The biggest file the screen accepts, in kilobytes: 5 MB, or less when PHP
     * itself refuses bigger uploads (upload_max_filesize and post_max_size).
     */
    public static function maxFileKb(): int
    {
        $phpLimitKb = intdiv((int) min(SymfonyUploadedFile::getMaxFilesize(), PHP_INT_MAX), 1024);

        return max(1, min(self::MAX_FILE_KB, $phpLimitKb));
    }

    public function analyze(string $invoiceText, ?User $user): InvoiceAnalysisResult
    {
        return $this->run(
            InvoiceSource::Text,
            $user,
            fn (): StructuredAgentResponse => InvoiceExtractionAgent::make()->prompt($invoiceText),
            $invoiceText,
        );
    }

    /**
     * Same as analyze(), for a photo (JPEG, PNG) or a PDF. The code has no text to
     * compare the model's lines with: they are all marked as read from a file,
     * and only the chef can confirm a price.
     */
    public function analyzeFile(UploadedFile $file, ?User $user): InvoiceAnalysisResult
    {
        // The request already refused anything else: this is a programming error.
        $mimeType = $file->getMimeType();

        if (! in_array($mimeType, self::FILE_MIME_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported invoice file type.');
        }

        return $this->run(
            InvoiceSource::File,
            $user,
            // Read the file only now: a blocked call must not load 5 MB for nothing.
            fn (): StructuredAgentResponse => InvoiceExtractionAgent::make()->prompt(self::FILE_PROMPT, [$this->attachmentFor($file, $mimeType)]),
            null,
            // Whatever an error message may echo, it must not carry the file name.
            [$file->getClientOriginalName()],
        );
    }

    /**
     * The attachment the model receives. It is built from the bytes and the MIME
     * type found by the server, never from Image::fromUpload() or
     * Document::fromUpload(): those copy the name chosen by the user's browser
     * into the object, and the OpenRouter gateway sends it for a document.
     */
    private function attachmentFor(UploadedFile $file, string $mimeType): Base64Image|Base64Document
    {
        $base64 = base64_encode($file->getContent());

        return $mimeType === 'application/pdf'
            ? Document::fromBase64($base64, $mimeType)
            : Image::fromBase64($base64, $mimeType);
    }

    /**
     * What the text and the file share: budget, quota, the call, the check of the
     * answer, the log, and the sorting of every failure.
     *
     * @param  Closure(): StructuredAgentResponse  $ask  Calls the model. Not run when the call is blocked or simulated.
     * @param  string|null  $pastedText  The text to compare the answer with, null for a file.
     * @param  list<string>  $redact  Strings a logged error must not carry.
     */
    private function run(InvoiceSource $source, ?User $user, Closure $ask, ?string $pastedText, array $redact = []): InvoiceAnalysisResult
    {
        $scenario = $this->provider->activeScenario();
        $simulated = $scenario !== null;
        $blocked = $this->blockedOutcome($user, $simulated);

        if ($blocked !== null) {
            $this->logBlocked($user, $blocked, $simulated);

            return InvoiceAnalysisResult::failure($blocked, $source, $simulated);
        }

        $startedAt = hrtime(true);
        $response = null;

        try {
            if ($scenario === null) {
                $response = $ask();
                $output = $response->toArray();
            } else {
                $output = $this->fakeModel->answer($scenario);
                // A file still has no text to compare with, as in real mode.
                $pastedText = $pastedText === null ? null : $this->fakeModel->documentText();
            }

            $invoice = $this->validator->validate($output, $pastedText);

            $this->log($user, $startedAt, AiCallOutcome::Success, $response, scenario: $scenario);

            return InvoiceAnalysisResult::success($invoice, $simulated);
        } catch (Throwable $exception) {
            $outcome = $this->outcomeFor($exception);

            if ($outcome === AiCallOutcome::ProviderDown && ! $simulated) {
                $this->reportRedacted($exception, $user, $redact);
            }

            $this->log($user, $startedAt, $outcome, $response, $exception, $redact, $scenario);

            return InvoiceAnalysisResult::failure($outcome, $source, $simulated);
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

    /**
     * @param  list<string>  $redact
     */
    private function log(
        ?User $user,
        int $startedAt,
        AiCallOutcome $outcome,
        ?AgentResponse $response,
        ?Throwable $exception = null,
        array $redact = [],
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
                'error' => $exception === null ? null : $this->errorText($exception, $redact),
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
            'error' => $exception === null ? null : $this->errorText($exception, $redact),
        ]);
    }

    /**
     * Writes an unexpected failure to the Laravel log. Not report(): it would log
     * the raw message, the previous exceptions and a trace whose arguments can
     * hold the start of the pasted text.
     *
     * @param  list<string>  $redact
     */
    private function reportRedacted(Throwable $exception, ?User $user, array $redact): void
    {
        $previous = $exception->getPrevious();

        Log::error('Invoice analysis failed. '.$this->errorText($exception, $redact), [
            'userId' => $user?->id,
            'at' => $exception->getFile().':'.$exception->getLine(),
            'previous' => $previous === null ? null : $this->errorText($previous, $redact),
        ]);
    }

    /**
     * An error message from the provider could echo what was sent: the file name,
     * or a piece of the base64 content. Neither may reach ai_call_logs or
     * the Laravel log. The name may come back without its extension, or escaped
     * for JSON or a URL.
     *
     * @param  list<string>  $redact
     */
    private function errorText(Throwable $exception, array $redact): string
    {
        // JSON may write "/" as "\/", which would cut the base64 into short pieces.
        $message = preg_replace('~(?:[A-Za-z0-9+/=]|\\\\/){60,}~', '[removed]', $exception->getMessage()) ?? '';

        foreach (array_filter($redact) as $name) {
            $stem = pathinfo($name, PATHINFO_FILENAME);

            // A very short stem ("a.pdf") would remove letters everywhere.
            foreach (mb_strlen($stem) >= 4 ? [$name, $stem] : [$name] as $secret) {
                $message = str_ireplace(
                    [$secret, trim((string) json_encode($secret), '"'), rawurlencode($secret), urlencode($secret)],
                    '[removed]',
                    $message,
                );
            }
        }

        return Str::limit(class_basename($exception).': '.$message, 490);
    }
}
