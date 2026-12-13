<?php

namespace Database\Factories;

use App\Enums\AiCallOutcome;
use App\Models\AiCallLog;
use App\Models\User;
use App\Services\RecipeAnalysis\RecipeAnalyzer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiCallLog>
 */
class AiCallLogFactory extends Factory
{
    /**
     * Mostly successful calls, with every kind of failure from time to time.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $outcome = fake()->boolean(80)
            ? AiCallOutcome::Success
            : fake()->randomElement(array_filter(
                AiCallOutcome::cases(),
                // A blocked attempt has no tokens, cost or duration.
                fn (AiCallOutcome $outcome): bool => ! $outcome->isBlocked(),
            ));

        return [
            'user_id' => User::factory(),
            'feature' => RecipeAnalyzer::FEATURE,
            'provider' => 'openrouter',
            'model' => fake()->randomElement(['openai/gpt-6-luna', 'deepseek/deepseek-v4.1-flash']),
            'tokens_in' => fake()->numberBetween(350, 1500),
            'tokens_out' => fake()->numberBetween(150, 3000),
            'cost_usd' => self::cost(0.0005, 0.01),
            'duration_ms' => fake()->numberBetween(800, 20000),
            'outcome' => $outcome,
            'error' => $outcome === AiCallOutcome::Success ? null : 'Demo error: '.$outcome->value,
            'is_fake' => false,
        ];
    }

    /**
     * A call answered by the simulated provider: free, no tokens.
     */
    public function simulated(): static
    {
        return $this->state(fn (): array => [
            'is_fake' => true,
            'provider' => 'fake',
            'model' => 'fake/success',
            'tokens_in' => 0,
            'tokens_out' => 0,
            'cost_usd' => '0',
        ]);
    }

    /**
     * Random cost in USD, as a decimal string.
     */
    public static function cost(float $min, float $max): string
    {
        return number_format(fake()->randomFloat(8, $min, $max), 8, '.', '');
    }
}
