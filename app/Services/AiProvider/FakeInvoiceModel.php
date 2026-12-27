<?php

namespace App\Services\AiProvider;

use App\Enums\FakeAiScenario;

/**
 * FakeRecipeModel for supplier invoices: stands in for the model call only.
 * It never receives the text or the file, so it cannot send them anywhere.
 */
class FakeInvoiceModel
{
    private const LINES = [
        ['name' => 'Beurre doux (simulé)', 'pack_quantity' => 250, 'unit' => 'g', 'unit_price' => 2.19, 'raw_text' => 'Beurre doux (simulé) 250 g 2,19 €'],
        ['name' => 'Farine T55 (simulé)', 'pack_quantity' => 1, 'unit' => 'kg', 'unit_price' => 1.05, 'raw_text' => 'Farine T55 (simulé) sac 1 kg 1,05 €'],
        ['name' => 'Crème liquide 35 % (simulé)', 'pack_quantity' => 1, 'unit' => 'l', 'unit_price' => 4.6, 'raw_text' => 'Crème liquide 35 % (simulé) 1 l 4,60 €'],
        ['name' => 'Œufs plein air (simulé)', 'pack_quantity' => 30, 'unit' => 'piece', 'unit_price' => 6.9, 'raw_text' => 'Œufs plein air (simulé) plateau de 30 6,90 €'],
        ['name' => 'Vin blanc sec (simulé)', 'pack_quantity' => 75, 'unit' => 'cl', 'unit_price' => 3.75, 'raw_text' => 'Vin blanc sec (simulé) 75 cl 3,75 €'],
    ];

    /**
     * @return array<string, mixed> The raw structured output, before validation.
     */
    public function answer(FakeAiScenario $scenario): array
    {
        $failure = SimulatedFailure::for($scenario, FakeRecipeModel::PROVIDER);

        if ($failure !== null) {
            throw $failure;
        }

        return [
            'schema_version' => 1,
            'supplier' => 'Grossiste Exemple (simulé)',
            'invoice_date' => '2026-11-02',
            'lines' => match ($scenario) {
                // The validator rejects it, as it would a broken or truncated answer.
                FakeAiScenario::InvalidJson => 'not a list',
                FakeAiScenario::NoIngredients => [],
                default => self::LINES,
            },
        ];
    }

    /**
     * The text the canned lines come from. The check "is this line in the pasted
     * text?" runs against it: the chef's own text never holds the canned lines.
     */
    public function documentText(): string
    {
        return implode("\n", array_column(self::LINES, 'raw_text'));
    }

    /**
     * Model name written to ai_call_logs, so the dashboard shows the scenario.
     */
    public function modelName(FakeAiScenario $scenario): string
    {
        return 'fake/'.$scenario->value;
    }
}
