<?php

namespace App\Console\Commands;

use App\Services\PriceLookup\OpenPricesSource;
use App\Services\PriceLookup\PriceLookupService;
use App\Services\PriceLookup\PriceLookupStatus;
use App\Services\PriceLookup\PriceSuggestion;
use App\Services\PriceLookup\SamplePriceSource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Proposes the price of ONE ingredient from Open Prices and prints it. Nothing is
 * saved. It makes one real model call (real cost) unless there is no product to
 * choose from: run it by hand, never from a test or a scheduler.
 */
#[Signature('prices:lookup {ingredient : Ingredient name, for example "beurre"} {--sample : Use made-up sample data instead of Open Prices}')]
#[Description("Propose le prix d'un ingrédient depuis Open Prices (appel réel au modèle, rien n'est enregistré)")]
class LookupPrice extends Command
{
    public function handle(PriceLookupService $service): int
    {
        $ingredient = trim((string) $this->argument('ingredient'));

        if ($ingredient === '' || mb_strlen($ingredient) > PriceLookupService::MAX_NAME_LENGTH) {
            $this->components->error("Donnez un nom d'ingrédient de 1 à ".PriceLookupService::MAX_NAME_LENGTH.' caractères.');

            return self::FAILURE;
        }

        $sample = (bool) $this->option('sample');

        if ($sample) {
            $this->components->warn("DONNÉES D'EXEMPLE : ce ne sont pas de vrais prix.");
        }

        $this->components->info('Appel réel au modèle '.config('ai.providers.openrouter.models.text.default').' (il choisit le produit, jamais le prix)...');

        $result = $service->lookup($ingredient, $sample ? new SamplePriceSource : new OpenPricesSource);

        if ($result->suggestion !== null) {
            $this->printSuggestion($result->suggestion);

            return self::SUCCESS;
        }

        if ($result->status === PriceLookupStatus::Failed) {
            $this->components->error((string) $result->message());

            if ($result->detail !== null) {
                $this->line('Détail technique : '.$result->detail);
            }

            return self::FAILURE;
        }

        $this->components->warn((string) $result->message());

        if ($result->reason !== null && $result->reason !== '') {
            $this->line('Raison du modèle : '.$result->reason);
        }

        return self::SUCCESS;
    }

    private function printSuggestion(PriceSuggestion $suggestion): void
    {
        $this->components->twoColumnDetail('Ingrédient', $suggestion->ingredientName);
        $this->components->twoColumnDetail('Produit choisi', $suggestion->productName.' (code '.$suggestion->productCode.')');
        $this->components->twoColumnDetail('Pourquoi', $suggestion->reason !== '' ? $suggestion->reason : '(aucune raison donnée)');
        $this->components->twoColumnDetail(
            "Prix d'un paquet",
            $this->decimal($suggestion->price).' '.$suggestion->currency.' pour '.$this->decimal($suggestion->packageSize).' '.$suggestion->packageUnit,
        );
        $this->components->twoColumnDetail('Source', $suggestion->sourceLabel());
        $this->components->twoColumnDetail('Date du relevé', $suggestion->observedOn->format('d/m/Y'));

        if ($suggestion->location !== null) {
            $this->components->twoColumnDetail('Lieu', $suggestion->location);
        }

        $this->components->twoColumnDetail('Lien', $suggestion->productUrl ?? '(aucun : donnée d\'exemple)');
        $this->components->twoColumnDetail('Crédit', $suggestion->credit);

        if ($suggestion->isSample) {
            $this->components->warn("DONNÉES D'EXEMPLE : ce ne sont pas de vrais prix.");
        } else {
            $this->line('Prix de détail relevé par des contributeurs, TVA comprise : ce n\'est pas un prix de gros. Rien n\'est enregistré.');
        }
    }

    /**
     * French decimal comma for display only.
     */
    private function decimal(string $value): string
    {
        return str_replace('.', ',', $value);
    }
}
