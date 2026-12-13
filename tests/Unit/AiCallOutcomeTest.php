<?php

use App\Enums\AiCallOutcome;

test('only usable answers from the model consume quota', function () {
    $consuming = array_filter(AiCallOutcome::cases(), fn (AiCallOutcome $outcome) => $outcome->consumesQuota());

    expect(array_values($consuming))->toBe([AiCallOutcome::Success, AiCallOutcome::NoIngredients]);
});

test('only the quota and budget outcomes are blocked attempts', function () {
    $blocked = array_filter(AiCallOutcome::cases(), fn (AiCallOutcome $outcome) => $outcome->isBlocked());

    expect(array_values($blocked))->toBe([AiCallOutcome::QuotaExceeded, AiCallOutcome::BudgetExhausted]);
});

test('a rate-limited call is a failure that keeps the quota, with its own French message', function () {
    expect(AiCallOutcome::RateLimited->consumesQuota())->toBeFalse()
        ->and(AiCallOutcome::RateLimited->isBlocked())->toBeFalse()
        ->and(AiCallOutcome::RateLimited->label())->toBe('Trop de demandes')
        ->and(AiCallOutcome::RateLimited->userMessage())->toContain('Votre recette est conservée');
});
