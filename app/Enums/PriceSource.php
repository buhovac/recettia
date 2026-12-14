<?php

namespace App\Enums;

/**
 * Where an ingredient's price comes from. Shown next to the price, so the chef
 * always knows whether a figure was typed, read from an invoice or looked up.
 */
enum PriceSource: string
{
    case Manual = 'manual';
    case Invoice = 'invoice';
    case OpenPrices = 'open_prices';
    case Website = 'website';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Saisi à la main',
            self::Invoice => 'Facture fournisseur',
            self::OpenPrices => 'Open Prices',
            self::Website => "Site d'un magasin",
        };
    }
}
