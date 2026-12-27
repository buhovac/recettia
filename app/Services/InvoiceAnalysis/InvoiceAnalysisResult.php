<?php

namespace App\Services\InvoiceAnalysis;

use App\Enums\AiCallOutcome;
use App\Services\AiUsage\AiQuota;

final readonly class InvoiceAnalysisResult
{
    private function __construct(
        public AiCallOutcome $outcome,
        public ?ValidatedInvoice $invoice,
        public InvoiceSource $source,
        public bool $simulated,
    ) {}

    public static function success(ValidatedInvoice $invoice, bool $simulated = false): self
    {
        return new self(AiCallOutcome::Success, $invoice, $invoice->source, $simulated);
    }

    /**
     * The source tells the chef what is still there to try again: the text they
     * pasted, or the file they selected.
     */
    public static function failure(AiCallOutcome $outcome, InvoiceSource $source, bool $simulated = false): self
    {
        return new self($outcome, null, $source, $simulated);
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
        $kept = $this->source === InvoiceSource::File
            ? 'Votre fichier est toujours sélectionné'
            : 'Votre texte est conservé';

        return match ($this->outcome) {
            AiCallOutcome::Success => null,
            AiCallOutcome::Timeout => "La lecture a pris trop de temps. {$kept} : réessayez dans un instant.",
            AiCallOutcome::ProviderDown, AiCallOutcome::CreditExhausted => "Le service d'IA est indisponible pour le moment. {$kept} : réessayez plus tard.",
            AiCallOutcome::InvalidResponse => "La réponse de l'IA n'a pas pu être utilisée. {$kept} : réessayez.",
            AiCallOutcome::NoIngredients => $this->source === InvoiceSource::File
                ? "Aucune ligne d'achat lisible dans ce document. Vérifiez que la photo est nette et que les lignes de produits sont visibles."
                : "Aucune ligne d'achat exploitable dans ce texte. Collez les lignes de la facture avec le nom du produit, la quantité et le prix.",
            AiCallOutcome::RateLimited => "Le service d'IA reçoit trop de demandes en ce moment. {$kept} : réessayez dans une minute.",
            AiCallOutcome::QuotaExceeded => "Vous avez atteint votre quota mensuel d'analyses. Il se renouvelle le ".AiQuota::resetDateLabel().". {$kept}.",
            AiCallOutcome::BudgetExhausted => "Le budget IA du projet est épuisé. {$kept} : réessayez plus tard.",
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
            // The page keeps its demo notice beside these lines, even once the mode is back to real.
            'simulated' => $this->simulated,
        ];
    }
}
