<?php

namespace App\Services\InvoiceAnalysis;

/**
 * Where the invoice came from. A pasted text can be compared with the model's
 * answer by the code; an image or a PDF cannot, so only the chef checks it.
 */
enum InvoiceSource: string
{
    case Text = 'text';
    case File = 'file';
}
