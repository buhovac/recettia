<?php

namespace App\Http\Requests;

use App\Services\InvoiceAnalysis\InvoiceValidator;
use App\Services\RecipeAnalysis\RecipeAnalysisValidator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The lines come back from the browser after the chef may have corrected them,
 * so they are validated again from scratch. The limits match the columns of
 * `ingredients`: purchase_quantity decimal(10,3), price decimal(10,2).
 */
class SaveInvoicePricesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lines' => ['bail', 'required', 'array', 'list', 'min:1', 'max:'.InvoiceValidator::MAX_LINES],
            // A name made only of spaces (a no-break space is not trimmed by the middleware) is no name.
            'lines.*.name' => ['bail', 'required', 'string', 'max:255', 'regex:/\S/u'],
            'lines.*.pack_quantity' => ['bail', 'required', 'numeric', 'gt:0', 'max:9999999.999', 'decimal:0,3'],
            'lines.*.unit' => ['bail', 'required', 'string', Rule::in(RecipeAnalysisValidator::ALLOWED_UNITS)],
            'lines.*.unit_price' => ['bail', 'required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'supplier' => ['nullable', 'string', 'max:255'],
            // 2000 is a floor for the timestamp column (MySQL stops at 1970), never a real invoice date.
            'invoice_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'Cochez au moins une ligne à enregistrer.',
            'lines.array' => 'Les lignes envoyées sont illisibles.',
            'lines.list' => 'Les lignes envoyées sont illisibles.',
            'lines.min' => 'Cochez au moins une ligne à enregistrer.',
            'lines.max' => 'Une facture ne peut pas dépasser '.InvoiceValidator::MAX_LINES.' lignes.',

            'lines.*.name.required' => 'Le nom du produit est obligatoire.',
            'lines.*.name.string' => 'Le nom du produit est illisible.',
            'lines.*.name.max' => 'Le nom du produit dépasse 255 caractères.',
            'lines.*.name.regex' => 'Le nom du produit est obligatoire.',

            'lines.*.pack_quantity.required' => 'Indiquez la taille du paquet.',
            'lines.*.pack_quantity.numeric' => 'La taille du paquet doit être un nombre.',
            'lines.*.pack_quantity.gt' => 'La taille du paquet doit être supérieure à 0.',
            'lines.*.pack_quantity.max' => 'La taille du paquet est trop grande (9 999 999,999 au plus).',
            'lines.*.pack_quantity.decimal' => 'La taille du paquet a 3 décimales au plus.',

            'lines.*.unit.required' => 'Choisissez une unité.',
            'lines.*.unit.string' => 'Choisissez une unité dans la liste.',
            'lines.*.unit.in' => 'Choisissez une unité dans la liste.',

            'lines.*.unit_price.required' => 'Indiquez le prix du paquet.',
            'lines.*.unit_price.numeric' => 'Le prix doit être un nombre.',
            'lines.*.unit_price.gt' => 'Le prix doit être supérieur à 0.',
            'lines.*.unit_price.max' => 'Le prix est trop grand (99 999 999,99 € au plus).',
            'lines.*.unit_price.decimal' => 'Le prix a 2 décimales au plus.',

            'supplier.string' => 'Le fournisseur est illisible.',
            'supplier.max' => 'Le nom du fournisseur dépasse 255 caractères.',

            'invoice_date.date_format' => 'La date de la facture est illisible.',
            'invoice_date.after_or_equal' => 'La date de la facture est trop ancienne.',
            'invoice_date.before_or_equal' => 'La date de la facture ne peut pas être dans le futur.',
        ];
    }
}
