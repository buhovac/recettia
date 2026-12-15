<?php

namespace App\Services\PriceLookup;

use RuntimeException;

/**
 * The model answer broke the contract: wrong shape, or a code that is not in
 * the list of candidates it was given.
 */
class InvalidPriceLookupAnswer extends RuntimeException {}
