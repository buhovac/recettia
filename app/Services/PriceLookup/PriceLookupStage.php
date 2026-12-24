<?php

namespace App\Services\PriceLookup;

/**
 * Which list of products the model was consulted on for a result.
 */
enum PriceLookupStage: string
{
    // Products with a recent Belgian price, in a category of the ingredient.
    case BelgianCategory = 'belgian_category';
    // The first products of the world search, after the Belgian ones did not give a price.
    case Widened = 'widened';
}
