<?php

namespace App\Services\InvoiceAnalysis;

use App\Enums\AiCallOutcome;
use App\Services\AiUsage\AiQuota;

final readonly class InvoiceAnalysisResult
{
    private function __construct(
        public AiCallOutcome $outcome,
        public ?ValidatedInvoice $invoice,
    ) {}

    public static function success(ValidatedInvoice $invoice): self
    {
        return new self(AiCallOutcome::Success, $invoice);
    }

    public static function failure(AiCallOutcome $outcome): self
    {
        return new self($outcome, null);
    }

    public function succeeded(): bool
    {
        return $this->outcome === AiCallOutcome::Success;
    }

    /**
     * French message for the chef. AiCallOutcome::userMessage() talks about
     * recipes, so the invoice screen needs its own wording. Null on success.
     */
    public function userMessage(): ?string
    {
        return match ($this->outcome) {
            AiCallOutcome::Success => null,
            AiCallOutcome::Timeout => 'La lecture a pris trop de temps. Votre texte est conservé : réessayez dans un instant.',
            AiCallOutcome::ProviderDown, AiCallOutcome::CreditExhausted => "Le service d'IA est indisponible pour le moment. Votre texte est conservé : réessayez plus tard.",
            AiCallOutcome::InvalidResponse => "La réponse de l'IA n'a pas pu être utilisée. Votre texte est conservé : réessayez.",
            AiCallOutcome::NoIngredients => "Aucune ligne d'achat exploitable dans ce texte. Collez les lignes de la facture avec le nom du produit, la quantité et le prix.",
            AiCallOutcome::RateLimited => "Le service d'IA reçoit trop de demandes en ce moment. Votre texte est conservé : réessayez dans une minute.",
            AiCallOutcome::QuotaExceeded => "Vous avez atteint votre quota mensuel d'analyses. Il se renouvelle le ".AiQuota::resetDateLabel().'. Votre texte est conservé.',
            AiCallOutcome::BudgetExhausted => 'Le budget IA du projet est épuisé. Votre texte est conservé : réessayez plus tard.',
        };
    }

    /**
     * Shape sent to the page.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'outcome' => $this->outcome->value,
            'error' => $this->userMessage(),
            'invoice' => $this->invoice?->toArray(),
        ];
    }
}
