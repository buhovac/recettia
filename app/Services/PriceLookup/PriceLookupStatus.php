<?php

namespace App\Services\PriceLookup;

enum PriceLookupStatus: string
{
    // A suggestion was built.
    case Found = 'found';
    // The source knows no product for this text: the model was not called.
    case NoProduct = 'no_product';
    // The model said no candidate fits the ingredient.
    case NoMatch = 'no_match';
    // The product has no usable Belgian price.
    case NoPrice = 'no_price';
    // The model or a source failed (budget included).
    case Failed = 'failed';
}
