<?php

namespace App\Http\Controllers;

use App\Actions\SaveInvoicePrices;
use App\Http\Requests\AnalyzeInvoiceRequest;
use App\Http\Requests\SaveInvoicePricesRequest;
use App\Models\Ingredient;
use App\Models\User;
use App\Services\AiUsage\AiQuota;
use App\Services\InvoiceAnalysis\InvoiceAnalyzer;
use Brick\Math\BigDecimal;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceAnalysisController extends Controller
{
    /**
     * Show the invoice page, with the result of the last analysis if any.
     */
    public function create(Request $request, #[CurrentUser] User $user, AiQuota $quota): Response
    {
        return Inertia::render('invoices/Analyze', [
            'analysis' => $request->session()->get('invoice_analysis'),
            'maxLength' => InvoiceAnalyzer::MAX_LENGTH,
            'maxFileKb' => InvoiceAnalyzer::maxFileKb(),
            'quota' => $quota->summaryFor($user),
            'priceList' => self::priceList($user),
        ]);
    }

    /**
     * The chef's own price list, so that each line can say "update, old price ..."
     * while the chef edits its name. Names, prices and pack sizes only (no supplier,
     * no id), and only this user's rows (BR01). Oldest first: for two ingredients
     * with one name the last one wins, as in SaveInvoicePrices.
     *
     * @return list<array{name: string, price: string, purchase_quantity: string, unit: string}>
     */
    private static function priceList(User $user): array
    {
        return array_values($user->ingredients()
            ->orderBy('id')
            ->get()
            ->map(fn (Ingredient $ingredient): array => [
                'name' => $ingredient->name,
                'price' => $ingredient->price,
                // "250.000" becomes "250": decimal text all the way, never a float.
                'purchase_quantity' => BigDecimal::of($ingredient->purchase_quantity)->strippedOfTrailingZeros()->toString(),
                'unit' => $ingredient->unit,
            ])
            ->all());
    }

    /**
     * Send the pasted invoice, or the file, to the model and come back to the page
     * with the result. Neither is kept: the file is never stored (no store(), no
     * disk, no session: it stays in PHP's temporary upload until the request ends),
     * and only the extracted lines go to the session, for the next request only.
     */
    public function store(AnalyzeInvoiceRequest $request, InvoiceAnalyzer $analyzer): RedirectResponse
    {
        $file = $request->file('invoice_file');

        $result = $file instanceof UploadedFile
            ? $analyzer->analyzeFile($file, $request->user())
            : $analyzer->analyze($request->string('invoice_text')->toString(), $request->user());

        return to_route('invoices.analyze')->with('invoice_analysis', $result->toArray());
    }

    /**
     * Save the lines the chef ticked, as corrected on screen, into the price list,
     * then show that list with the confirmation message.
     */
    public function storePrices(SaveInvoicePricesRequest $request, #[CurrentUser] User $user, SaveInvoicePrices $savePrices): RedirectResponse
    {
        /** @var list<array{name: string, pack_quantity: string|int|float, unit: string, unit_price: string|int|float}> $lines */
        $lines = $request->validated('lines');

        $count = $savePrices->handle(
            $user,
            $lines,
            $request->validated('supplier'),
            $request->validated('invoice_date'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => self::savedMessage($count['created'], $count['updated'])]);

        return to_route('prices.index');
    }

    private static function savedMessage(int $created, int $updated): string
    {
        $total = $created + $updated;
        $details = [];

        if ($updated > 0) {
            $details[] = "{$updated} mis à jour";
        }

        if ($created > 0) {
            $details[] = $created.($created > 1 ? ' créés' : ' créé');
        }

        return $total.($total > 1 ? ' prix enregistrés' : ' prix enregistré').' dans votre liste ('.implode(', ', $details).').';
    }
}
