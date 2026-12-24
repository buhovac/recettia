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
 * Two stages. First the products that have a Belgian price in the category of
 * the ingredient: the model may answer that none fits. Only if that gives no
 * price, the first products of the world search: their Belgian price, else the
 * latest price in another country, said as such.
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
     * Products asked from the world search: their categories decide where to look in Belgium.
     */
    public const SEARCH_LIMIT = 20;

    /**
     * Category tags tried, at most.
     */
    public const MAX_CATEGORY_TAGS = 3;

    /**
     * Belgian candidates wanted: the lists are added, smallest first, until there are this many.
     */
    public const MIN_BELGIAN_CANDIDATES = 5;

    /**
     * Longest ingredient name, in characters.
     */
    public const MAX_NAME_LENGTH = 100;

    public function __construct(private AiSpend $spend, private CategoryFinder $categories) {}

    public function lookup(string $ingredientName, PriceLookupSource $source): PriceLookupResult
    {
        $ingredient = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $ingredientName)), self::MAX_NAME_LENGTH, '');

        if ($ingredient === '') {
            return PriceLookupResult::noProduct($ingredient);
        }

        $blocked = $this->blockedByBudget($ingredient);

        if ($blocked !== null) {
            return $blocked;
        }

        try {
            $pool = array_slice($source->findProducts($ingredient, self::SEARCH_LIMIT), 0, self::SEARCH_LIMIT);

            if ($pool === []) {
                return PriceLookupResult::noProduct($ingredient);
            }

            [$belgian, $categoryTag] = $this->belgianCandidates($pool, $source);
        } catch (PriceSourceUnavailable $exception) {
            return PriceLookupResult::sourceFailure($ingredient, $exception->getMessage());
        }

        if ($belgian !== []) {
            $result = $this->consult(PriceLookupStage::BelgianCategory, $categoryTag, $ingredient, $belgian, $source);

            if (! $this->isDeadEnd($result)) {
                return $result;
            }

            // A second model call: the budget may have run out since the first.
            $blocked = $this->blockedByBudget($ingredient);

            if ($blocked !== null) {
                return $blocked;
            }
        }

        // Kept on the widened result: it says which Belgian list was tried first.
        return $this->consult(PriceLookupStage::Widened, $belgian === [] ? null : $categoryTag, $ingredient, array_slice($pool, 0, self::MAX_CANDIDATES), $source);
    }

    /**
     * The Belgian stage gave nothing: the model found no fitting product, or the
     * one it chose has no usable price. A failure is not a dead end: it is reported.
     */
    private function isDeadEnd(PriceLookupResult $result): bool
    {
        return in_array($result->status, [PriceLookupStatus::NoMatch, PriceLookupStatus::NoPrice], true);
    }

    /**
     * The Belgian products to show the model, and the tag of the first list they come from.
     *
     * Every tag is asked (3 at most), even when the first one already gives enough products:
     * the first tag is the rarest in the world search, not always the right one (for an onion,
     * a broad vegetable tag can come first and a small, precise onion tag second). Then the
     * lists that are not empty are ordered from the smallest, which is the most specific in
     * Belgium, and added in that order, without duplicates, until there are enough.
     *
     * @param  list<ProductCandidate>  $pool
     * @return array{0: list<ProductCandidate>, 1: ?string}
     *
     * @throws PriceSourceUnavailable
     */
    private function belgianCandidates(array $pool, PriceLookupSource $source): array
    {
        $lists = [];

        foreach ($this->categories->fromCandidates($pool, self::MAX_CATEGORY_TAGS) as $tag) {
            $products = array_slice($source->belgianProductsInCategory($tag, self::MAX_CANDIDATES), 0, self::MAX_CANDIDATES);

            if ($products === []) {
                continue;
            }

            $lists[] = ['tag' => $tag, 'products' => $products];
        }

        // The sort is stable: lists of the same size stay in the order of the tags.
        usort($lists, fn (array $a, array $b): int => count($a['products']) <=> count($b['products']));

        return $this->filled($lists);
    }

    /**
     * @param  list<array{tag: string, products: list<ProductCandidate>}>  $lists
     * @return array{0: list<ProductCandidate>, 1: ?string}
     */
    private function filled(array $lists): array
    {
        $candidates = [];
        $firstTag = null;

        foreach ($lists as $list) {
            if (count($candidates) >= self::MIN_BELGIAN_CANDIDATES) {
                break;
            }

            foreach ($list['products'] as $product) {
                if (! array_key_exists($product->code, $candidates)) {
                    $candidates[$product->code] = $product;
                    $firstTag ??= $list['tag'];
                }
            }
        }

        return [array_slice(array_values($candidates), 0, self::MAX_CANDIDATES), $firstTag];
    }

    /**
     * One model call on these candidates, then the price of the product it chose.
     * Every outcome is a result: the caller decides if another stage is worth trying.
     *
     * @param  list<ProductCandidate>  $candidates
     */
    private function consult(PriceLookupStage $stage, ?string $categoryTag, string $ingredient, array $candidates, PriceLookupSource $source): PriceLookupResult
    {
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
            return PriceLookupResult::noMatch($ingredient, $reason, $stage, $categoryTag);
        }

        return $this->priced($stage, $categoryTag, $ingredient, $chosen, $reason, $source);
    }

    /**
     * The code reads the price of the product the model chose: Belgian first. The widened
     * stage falls back to the latest price in any country, which carries its country.
     */
    private function priced(PriceLookupStage $stage, ?string $categoryTag, string $ingredient, ProductCandidate $chosen, string $reason, PriceLookupSource $source): PriceLookupResult
    {
        try {
            $observation = $source->latestBelgianPrice($chosen->code);

            // Only the widened stage looks abroad, and only when Belgium has no usable price.
            if ($observation === null && $stage === PriceLookupStage::Widened) {
                $observation = $source->latestPrice($chosen->code);
            }
        } catch (PriceSourceUnavailable $exception) {
            return PriceLookupResult::sourceFailure($ingredient, $exception->getMessage());
        }

        if ($observation === null) {
            return PriceLookupResult::noPrice($ingredient, $chosen, $reason, $stage, $categoryTag);
        }

        return PriceLookupResult::found(PriceSuggestion::from($ingredient, $chosen, $observation, $reason), $stage, $categoryTag);
    }

    /**
     * Null while there is budget left. Otherwise the attempt is logged and the lookup stops.
     */
    private function blockedByBudget(string $ingredient): ?PriceLookupResult
    {
        if (! $this->spend->budgetExhausted()) {
            return null;
        }

        $this->logBlocked(AiCallOutcome::BudgetExhausted);

        return PriceLookupResult::modelFailure($ingredient, AiCallOutcome::BudgetExhausted);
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
