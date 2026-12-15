<?php

namespace App\Http\Requests;

use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * An invoice is either a pasted text or a file (JPG, PNG or PDF), never both.
 *
 * The file type is read from the content of the file by the server: the type
 * the browser announces and the file extension prove nothing. The file is never
 * stored, so the validation of its size and type is all there is between the
 * upload and the model.
 */
class AnalyzeInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'invoice_text' => [
                'bail',
                'required_without:invoice_file',
                'prohibits:invoice_file',
                'nullable',
                'string',
                'min:10',
                'max:'.InvoiceAnalyzer::MAX_LENGTH,
            ],
            'invoice_file' => [
                'bail',
                'required_without:invoice_text',
                'prohibits:invoice_text',
                'nullable',
                'file',
                // The two checks read the content: the extension of the name counts for nothing.
                'mimes:jpg,jpeg,png,pdf',
                'mimetypes:'.implode(',', InvoiceAnalyzer::FILE_MIME_TYPES),
                'max:'.InvoiceAnalyzer::maxFileKb(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $unsupported = 'Format non pris en charge : envoyez un fichier JPG, PNG ou PDF.';
        $both = 'Envoyez le texte de la facture ou un fichier, pas les deux à la fois.';
        $maxMegabytes = self::megabytes(InvoiceAnalyzer::maxFileKb());

        return [
            'invoice_text.required_without' => 'Collez le texte de votre facture.',
            'invoice_text.prohibits' => $both,
            'invoice_text.min' => 'Le texte est trop court pour être une facture.',
            'invoice_text.max' => 'Le texte dépasse '.InvoiceAnalyzer::MAX_LENGTH.' caractères : collez seulement les lignes de produits.',

            'invoice_file.required_without' => 'Choisissez un fichier à envoyer.',
            'invoice_file.prohibits' => $both,
            'invoice_file.file' => $unsupported,
            'invoice_file.mimes' => $unsupported,
            'invoice_file.mimetypes' => $unsupported,
            'invoice_file.max' => "Le fichier est trop gros : {$maxMegabytes} Mo au maximum.",
            // PHP drops an upload above its own limit (2 MB on a default install) before this code sees it.
            'invoice_file.uploaded' => "L'envoi du fichier a échoué. Il est peut-être plus gros que la limite de {$maxMegabytes} Mo : choisissez un fichier plus léger, ou réessayez.",
        ];
    }

    /**
     * Megabytes in French, rounded down to one decimal: 5120 gives "5", 1536 gives "1,5".
     */
    private static function megabytes(int $kilobytes): string
    {
        $tenths = intdiv($kilobytes * 10, 1024);

        return $tenths % 10 === 0
            ? (string) intdiv($tenths, 10)
            : number_format($tenths / 10, 1, ',', '');
    }
}
