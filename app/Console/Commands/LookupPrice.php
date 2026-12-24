<?php

namespace App\Console\Commands;

use App\Services\PriceLookup\OpenPricesSource;
use App\Services\PriceLookup\PriceLookupResult;
use App\Services\PriceLookup\PriceLookupService;
use App\Services\PriceLookup\PriceLookupStage;
use App\Services\PriceLookup\PriceLookupStatus;
use App\Services\PriceLookup\PriceSuggestion;
use App\Services\PriceLookup\SamplePriceSource;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Proposes the price of ONE ingredient from Open Prices and prints it. Nothing is
 * saved. It makes one or two real model calls (real cost) unless there is no
 * product to choose from: run it by hand, never from a test or a scheduler.
 */
#[Signature('prices:lookup {ingredient : Ingredient name, for example "beurre"} {--sample : Use made-up sample data instead of Open Prices}')]
#[Description("Propose le prix d'un ingrédient depuis Open Prices (appel réel au modèle, rien n'est enregistré)")]
class LookupPrice extends Command
{
    /**
     * Country names for display, with "where": the prepositions differ.
     *
     * @var array<string, array{name: string, in: string}>
     */
    private const COUNTRIES = [
        'BE' => ['name' => 'Belgique', 'in' => 'en Belgique'],
        'FR' => ['name' => 'France', 'in' => 'en France'],
        'NL' => ['name' => 'Pays-Bas', 'in' => 'aux Pays-Bas'],
        'DE' => ['name' => 'Allemagne', 'in' => 'en Allemagne'],
        'LU' => ['name' => 'Luxembourg', 'in' => 'au Luxembourg'],
        'ES' => ['name' => 'Espagne', 'in' => 'en Espagne'],
        'IT' => ['name' => 'Italie', 'in' => 'en Italie'],
        'GB' => ['name' => 'Royaume-Uni', 'in' => 'au Royaume-Uni'],
        'CH' => ['name' => 'Suisse', 'in' => 'en Suisse'],
    ];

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

        $this->components->info('Appel réel au modèle '.config('ai.providers.openrouter.models.text.default').' (1 ou 2 appels ; il choisit le produit, jamais le prix)...');

        $result = $service->lookup($ingredient, $sample ? new SamplePriceSource : new OpenPricesSource);

        if ($result->suggestion !== null) {
            $this->printSuggestion($result->suggestion);
            $this->printStage($result);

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

        $this->printStage($result);

        return self::SUCCESS;
    }

    /**
     * Which list of products the model chose from, and whether the Belgian one failed.
     */
    private function printStage(PriceLookupResult $result): void
    {
        $line = match (true) {
            $result->stage === PriceLookupStage::BelgianCategory => "Produits belges de la catégorie « {$result->categoryTag} »",
            $result->stage === PriceLookupStage::Widened && $result->categoryTag !== null => "Recherche élargie : aucun produit belge ne convenait (catégorie essayée : « {$result->categoryTag} »)",
            $result->stage === PriceLookupStage::Widened => 'Recherche élargie : aucun produit belge trouvé par catégorie',
            default => null,
        };

        if ($line !== null) {
            $this->line('Étape : '.$line);
        }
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

        $this->components->twoColumnDetail('Pays', $this->countryName($suggestion->countryCode));

        if ($suggestion->location !== null) {
            $this->components->twoColumnDetail('Lieu', $suggestion->location);
        }

        $this->components->twoColumnDetail('Lien', $suggestion->productUrl ?? '(aucun : donnée d\'exemple)');
        $this->components->twoColumnDetail('Crédit', $suggestion->credit);

        if (! $suggestion->isBelgian()) {
            $this->components->warn('Aucun prix belge pour ce produit : prix relevé '.$this->countryWhere($suggestion->countryCode).' (à titre indicatif).');
        }

        if ($suggestion->isSample) {
            $this->components->warn("DONNÉES D'EXEMPLE : ce ne sont pas de vrais prix.");
        } else {
            $this->line('Prix de détail relevé par des contributeurs, TVA comprise : ce n\'est pas un prix de gros. Rien n\'est enregistré.');
        }
    }

    private function countryName(?string $code): string
    {
        return $code === null ? 'inconnu' : (self::COUNTRIES[$code]['name'] ?? $code);
    }

    /**
     * "en France", "aux Pays-Bas"... A country with no name here is shown by its code.
     */
    private function countryWhere(?string $code): string
    {
        return match (true) {
            $code === null => 'dans un pays non indiqué',
            isset(self::COUNTRIES[$code]) => self::COUNTRIES[$code]['in'],
            default => "dans le pays « {$code} »",
        };
    }

    /**
     * French decimal comma for display only.
     */
    private function decimal(string $value): string
    {
        return str_replace('.', ',', $value);
    }
}
