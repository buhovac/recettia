<?php

namespace App\Http\Requests;

use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AnalyzeInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'invoice_text' => ['required', 'string', 'min:10', 'max:'.InvoiceAnalyzer::MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'invoice_text.required' => 'Collez le texte de votre facture.',
            'invoice_text.min' => 'Le texte est trop court pour être une facture.',
            'invoice_text.max' => 'Le texte dépasse '.InvoiceAnalyzer::MAX_LENGTH.' caractères : collez seulement les lignes de produits.',
        ];
    }
}
