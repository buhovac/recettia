<?php

namespace App\Console\Commands;

use App\Ai\Agents\PriceEstimateAgent;
use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Services\AiUsage\AiSpend;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\AgentResponse;
use Throwable;

/**
 * SPIKE (AN-003): ONE real model call asking for Belgian supermarket prices.
 * It costs real credit, more with --web (each search is billed): run it by hand only.
 */
#[Signature('price:try {ingredients* : Ingredient names, at most 8} {--web : Let the model search the supermarket sites (billed per search)} {--searches=3 : Maximum number of web searches, 1 to 5}')]
#[Description('SPIKE: ask the model for Belgian supermarket prices (real call, real cost)')]
class TryPriceEstimate extends Command
{
    public const FEATURE = 'price_estimate_spike';

    private const MAX_INGREDIENTS = 8;

    private const MAX_SEARCHES = 5;

    public function handle(AiSpend $spend): int
    {
        /** @var list<string> $ingredients */
        $ingredients = $this->argument('ingredients');
        $web = (bool) $this->option('web');
        $searches = filter_var($this->option('searches'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => self::MAX_SEARCHES],
        ]);

        if (count($ingredients) > self::MAX_INGREDIENTS || $searches === false) {
            $this->components->error('At most '.self::MAX_INGREDIENTS.' ingredients, and --searches from 1 to '.self::MAX_SEARCHES.'.');

            return self::FAILURE;
        }

        if ($spend->budgetExhausted()) {
            $this->components->error('The AI budget is exhausted: no call was made.');

            return self::FAILURE;
        }

        $model = (string) config('ai.providers.openrouter.models.text.default');
        $this->components->info('Real call to '.$model.($web ? " with web search (max {$searches})" : ' without web search').'…');

        $startedAt = hrtime(true);
        $response = null;
        $outcome = AiCallOutcome::Success;
        $error = null;

        try {
            $response = PriceEstimateAgent::make($web, $web ? $searches : 0)
                ->prompt(implode("\n", $ingredients));
        } catch (Throwable $exception) {
            $outcome = AiCallOutcome::ProviderDown;
            $error = Str::limit(class_basename($exception).': '.$exception->getMessage(), 490);
        }

        $log = $this->log($startedAt, $outcome, $response, $error);

        $this->components->twoColumnDetail('Outcome', $outcome->value);
        $this->components->twoColumnDetail('Model', $log->model);
        $this->components->twoColumnDetail('Tokens in / out', $log->tokens_in.' / '.$log->tokens_out);
        $this->components->twoColumnDetail('Cost (USD)', $log->cost_usd ?? 'not reported');
        $this->components->twoColumnDetail('Duration', $log->duration_ms.' ms');
        $this->components->twoColumnDetail('Web searches', (string) json_encode($response?->raw?->json('usage.server_tool_use') ?? 'none reported'));

        if ($response === null) {
            $this->components->error((string) $error);

            return self::FAILURE;
        }

        $this->line((string) json_encode($response->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }

    private function log(int $startedAt, AiCallOutcome $outcome, ?AgentResponse $response, ?string $error): AiCallLog
    {
        $cost = $response?->raw?->json('usage.cost');

        return AiCallLog::create([
            'user_id' => null,
            'feature' => self::FEATURE,
            'provider' => $response->meta->provider ?? (string) config('ai.default'),
            'model' => $response->meta->model ?? (string) config('ai.providers.openrouter.models.text.default'),
            'tokens_in' => $response->usage->inputTokens ?? 0,
            'tokens_out' => $response->usage->outputTokens ?? 0,
            'cost_usd' => is_numeric($cost) ? (string) $cost : null,
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'outcome' => $outcome,
            'error' => $error,
        ]);
    }
}
