<?php

namespace App\Enums;

use App\Services\AiUsage\AiQuota;

/**
 * How a model call ended. Matches the failure cases of the README (O5).
 */
enum AiCallOutcome: string
{
    case Success = 'success';
    case Timeout = 'timeout';
    case ProviderDown = 'provider_down';
    case CreditExhausted = 'credit_exhausted';
    case InvalidResponse = 'invalid_response';
    // Well-formed answer, but the text held no ingredient (e.g. only a dish name).
    case NoIngredients = 'no_ingredients';
    // HTTP 429 or provider overloaded (502/503/504…): too many requests for now.
    case RateLimited = 'rate_limited';
    // Blocked before the call: the model was never reached.
    case QuotaExceeded = 'quota_exceeded';
    case BudgetExhausted = 'budget_exhausted';

    /**
     * The one rule for quotas: only a usable answer from the model counts. A text
     * without ingredients got one (and was billed); failures (O5) did not.
     */
    public function consumesQuota(): bool
    {
        return match ($this) {
            self::Success, self::NoIngredients => true,
            self::Timeout, self::ProviderDown, self::CreditExhausted, self::InvalidResponse,
            self::RateLimited, self::QuotaExceeded, self::BudgetExhausted => false,
        };
    }

    /**
     * True when the attempt was refused before any model call.
     */
    public function isBlocked(): bool
    {
        return $this === self::QuotaExceeded || $this === self::BudgetExhausted;
    }

    /**
     * Short French label for the admin pages.
     */
    public function label(): string
    {
        return match ($this) {
            self::Success => 'Succès',
            self::Timeout => 'Délai dépassé',
            self::ProviderDown => 'Service indisponible',
            self::CreditExhausted => 'Crédit épuisé',
            self::InvalidResponse => 'Réponse invalide',
            self::NoIngredients => 'Aucun ingrédient',
            self::RateLimited => 'Trop de demandes',
            self::QuotaExceeded => 'Quota atteint',
            self::BudgetExhausted => 'Budget épuisé',
        };
    }

    /**
     * French message shown to the chef. Null on success.
     */
    public function userMessage(): ?string
    {
        return match ($this) {
            self::Success => null,
            self::Timeout => "L'analyse a pris trop de temps. Votre recette est conservée : réessayez dans un instant.",
            self::ProviderDown, self::CreditExhausted => "Le service d'IA est indisponible pour le moment. Votre recette est conservée : réessayez plus tard.",
            self::InvalidResponse => "La réponse de l'IA n'a pas pu être utilisée. Votre recette est conservée : réessayez.",
            self::NoIngredients => 'Aucun ingrédient trouvé dans ce texte. Collez la recette complète, avec ses ingrédients et leurs quantités.',
            self::RateLimited => "Le service d'IA reçoit trop de demandes en ce moment. Votre recette est conservée : réessayez dans une minute.",
            self::QuotaExceeded => "Vous avez atteint votre quota mensuel d'analyses. Il se renouvelle le ".AiQuota::resetDateLabel().'. Votre recette est conservée.',
            self::BudgetExhausted => 'Le budget IA du projet est épuisé. Votre recette est conservée : réessayez plus tard.',
        };
    }
}
