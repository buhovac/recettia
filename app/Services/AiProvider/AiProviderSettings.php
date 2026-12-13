<?php

namespace App\Services\AiProvider;

use App\Enums\AiProviderMode;
use App\Enums\FakeAiScenario;
use App\Models\AppSetting;

/**
 * Real or simulated model calls, chosen at runtime by an admin.
 *
 * A value saved in app_settings wins; otherwise config (AI_PROVIDER and
 * AI_FAKE_SCENARIO) applies. Missing or unknown values mean the real provider.
 */
class AiProviderSettings
{
    public const MODE_KEY = 'ai_provider';

    public const SCENARIO_KEY = 'ai_fake_scenario';

    /** @var array<string, string|null>|null Read once per request. */
    private ?array $stored = null;

    public function mode(): AiProviderMode
    {
        return AiProviderMode::parse($this->stored(self::MODE_KEY) ?? config('services.ai_provider.mode'));
    }

    public function scenario(): FakeAiScenario
    {
        return FakeAiScenario::parse($this->stored(self::SCENARIO_KEY) ?? config('services.ai_provider.fake_scenario'));
    }

    public function isFake(): bool
    {
        return $this->mode() === AiProviderMode::Fake;
    }

    /**
     * The scenario to play, or null when the real provider must be called.
     */
    public function activeScenario(): ?FakeAiScenario
    {
        return $this->isFake() ? $this->scenario() : null;
    }

    /**
     * True when a value is saved in the database, false when config applies.
     */
    public function isStored(): bool
    {
        return $this->stored(self::MODE_KEY) !== null;
    }

    public function save(AiProviderMode $mode, FakeAiScenario $scenario): void
    {
        AppSetting::query()->updateOrCreate(['key' => self::MODE_KEY], ['value' => $mode->value]);
        AppSetting::query()->updateOrCreate(['key' => self::SCENARIO_KEY], ['value' => $scenario->value]);

        $this->stored = null;
    }

    private function stored(string $key): ?string
    {
        $this->stored ??= AppSetting::query()
            ->whereIn('key', [self::MODE_KEY, self::SCENARIO_KEY])
            ->pluck('value', 'key')
            ->all();

        return $this->stored[$key] ?? null;
    }
}
