<?php

namespace App\Enums;

/**
 * What the simulated provider does instead of calling the model.
 */
enum FakeAiScenario: string
{
    case Success = 'success';
    case Timeout = 'timeout';
    case ProviderDown = 'provider_down';
    case CreditExhausted = 'credit_exhausted';
    case InvalidJson = 'invalid_json';
    case NoIngredients = 'no_ingredients';
    case RateLimited = 'rate_limited';

    /**
     * Unknown or missing values fall back to a successful answer.
     */
    public static function parse(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Success) : self::Success;
    }

    /**
     * The outcome the real analyzer is expected to log for this scenario.
     */
    public function expectedOutcome(): AiCallOutcome
    {
        return match ($this) {
            self::Success => AiCallOutcome::Success,
            self::Timeout => AiCallOutcome::Timeout,
            self::ProviderDown => AiCallOutcome::ProviderDown,
            self::CreditExhausted => AiCallOutcome::CreditExhausted,
            self::InvalidJson => AiCallOutcome::InvalidResponse,
            self::NoIngredients => AiCallOutcome::NoIngredients,
            self::RateLimited => AiCallOutcome::RateLimited,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Success => 'Succès',
            self::Timeout => 'Délai dépassé',
            self::ProviderDown => 'Service indisponible',
            self::CreditExhausted => 'Crédit épuisé',
            self::InvalidJson => 'Réponse invalide',
            self::NoIngredients => 'Aucun ingrédient',
            self::RateLimited => 'Trop de demandes',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Success => 'Renvoie toujours le même résultat : un risotto aux crevettes avec ses allergènes, ou une facture de 5 lignes.',
            self::Timeout => "Échoue comme si le service n'avait pas répondu à temps, sans attendre.",
            self::ProviderDown => 'Échoue comme si le service était injoignable.',
            self::CreditExhausted => 'Échoue comme si le crédit du fournisseur était épuisé.',
            self::InvalidJson => 'Renvoie une réponse que la validation du serveur refuse.',
            self::NoIngredients => "Renvoie une réponse bien formée, mais sans aucun ingrédient (recette) ni aucune ligne d'achat (facture).",
            self::RateLimited => 'Échoue comme si le fournisseur limitait le nombre de demandes.',
        };
    }
}
