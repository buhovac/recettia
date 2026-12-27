<?php

namespace App\Enums;

/**
 * Where the recipe and invoice analyses send their model call.
 */
enum AiProviderMode: string
{
    case Real = 'real';
    case Fake = 'fake';

    /**
     * Unknown or missing values are treated as real: a typo never fakes production.
     */
    public static function parse(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Real) : self::Real;
    }

    public function label(): string
    {
        return match ($this) {
            self::Real => 'Réel',
            self::Fake => 'Simulé',
        };
    }
}
