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
        // Which list the model was last consulted on. Null when it was not consulted or failed.
        public ?PriceLookupStage $stage = null,
        /**
         * The category tag of the Belgian list the model was shown. With the Belgian stage
         * this list gave the result; with the widened stage it is the list that did not
         * (null when the Belgian stage found no product at all).
         */
        public ?string $categoryTag = null,
    ) {}

    public static function found(PriceSuggestion $suggestion, ?PriceLookupStage $stage = null, ?string $categoryTag = null): self
    {
        return new self(PriceLookupStatus::Found, $suggestion->ingredientName, $suggestion, reason: $suggestion->reason, stage: $stage, categoryTag: $categoryTag);
    }

    public static function noProduct(string $ingredient): self
    {
        return new self(PriceLookupStatus::NoProduct, $ingredient);
    }

    public static function noMatch(string $ingredient, string $reason, ?PriceLookupStage $stage = null, ?string $categoryTag = null): self
    {
        return new self(PriceLookupStatus::NoMatch, $ingredient, reason: $reason, stage: $stage, categoryTag: $categoryTag);
    }

    public static function noPrice(string $ingredient, ProductCandidate $product, string $reason, ?PriceLookupStage $stage = null, ?string $categoryTag = null): self
    {
        return new self(PriceLookupStatus::NoPrice, $ingredient, reason: $reason, product: $product, stage: $stage, categoryTag: $categoryTag);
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
            PriceLookupStatus::NoPrice => $this->noPriceMessage(),
            PriceLookupStatus::Failed => $this->failureMessage(),
        };
    }

    /**
     * The widened stage also looked for a price in the other countries.
     */
    private function noPriceMessage(): string
    {
        $where = $this->stage === PriceLookupStage::Widened ? 'en Belgique ni dans un autre pays' : 'en Belgique';

        return "Aucun prix relevé {$where} pour « ".($this->product->name ?? '?').' » : pas de proposition de prix.';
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
