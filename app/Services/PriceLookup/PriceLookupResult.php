<?php

namespace App\Services\PriceLookup;

use App\Enums\AiCallOutcome;

final readonly class PriceLookupResult
{
    private function __construct(
        public PriceLookupStatus $status,
        public string $ingredient,
        public ?PriceSuggestion $suggestion = null,
        // Set when the model call failed or was blocked; null when a source failed.
        public ?AiCallOutcome $outcome = null,
        // The model's words about its choice, when it made one.
        public ?string $reason = null,
        // The product the model chose, when it chose one.
        public ?ProductCandidate $product = null,
        // Technical detail of a failure, for the person running the command.
        public ?string $detail = null,
    ) {}

    public static function found(PriceSuggestion $suggestion): self
    {
        return new self(PriceLookupStatus::Found, $suggestion->ingredientName, $suggestion, reason: $suggestion->reason);
    }

    public static function noProduct(string $ingredient): self
    {
        return new self(PriceLookupStatus::NoProduct, $ingredient);
    }

    public static function noMatch(string $ingredient, string $reason): self
    {
        return new self(PriceLookupStatus::NoMatch, $ingredient, reason: $reason);
    }

    public static function noPrice(string $ingredient, ProductCandidate $product, string $reason): self
    {
        return new self(PriceLookupStatus::NoPrice, $ingredient, reason: $reason, product: $product);
    }

    public static function modelFailure(string $ingredient, AiCallOutcome $outcome, ?string $detail = null): self
    {
        return new self(PriceLookupStatus::Failed, $ingredient, outcome: $outcome, detail: $detail);
    }

    public static function sourceFailure(string $ingredient, string $detail): self
    {
        return new self(PriceLookupStatus::Failed, $ingredient, detail: $detail);
    }

    public function succeeded(): bool
    {
        return $this->status !== PriceLookupStatus::Failed;
    }

    /**
     * French sentence for the person running the lookup. Null when a suggestion was found.
     */
    public function message(): ?string
    {
        return match ($this->status) {
            PriceLookupStatus::Found => null,
            PriceLookupStatus::NoProduct => "Aucun produit trouvé pour « {$this->ingredient} » : pas de proposition de prix.",
            PriceLookupStatus::NoMatch => "Aucun des produits trouvés ne correspond à « {$this->ingredient} » : pas de proposition de prix.",
            PriceLookupStatus::NoPrice => 'Aucun prix relevé en Belgique pour « '.($this->product->name ?? '?').' » : pas de proposition de prix.',
            PriceLookupStatus::Failed => $this->failureMessage(),
        };
    }

    private function failureMessage(): string
    {
        return match ($this->outcome) {
            null => 'La source de prix (Open Food Facts ou Open Prices) ne répond pas pour le moment.',
            AiCallOutcome::BudgetExhausted => "Le budget IA du projet est épuisé : le modèle n'a pas été appelé.",
            AiCallOutcome::InvalidResponse => "La réponse du modèle n'a pas pu être utilisée (code produit absent de la liste ou réponse mal formée).",
            default => "Le service d'IA n'a pas pu répondre ({$this->outcome->label()}).",
        };
    }
}
