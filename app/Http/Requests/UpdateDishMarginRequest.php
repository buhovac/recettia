<?php

namespace App\Http\Requests;

use App\Models\Dish;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The target margin of a dish, typed by the chef on the sheet. The limits match
 * the database column (decimal(5,2)) and the food cost calculator, which
 * refuses a margin of 100 % or more: such a value must never reach the database.
 */
class UpdateDishMarginRequest extends FormRequest
{
    /**
     * Only the owner may change a dish (BR01). False gives a 403.
     */
    public function authorize(): bool
    {
        return $this->dish()->user_id === $this->user()?->id;
    }

    /**
     * The chef types a comma ("72,5"), the rules expect a dot.
     */
    protected function prepareForValidation(): void
    {
        $margin = $this->input('target_margin');

        if (is_string($margin)) {
            $this->merge(['target_margin' => str_replace(',', '.', $margin)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The field must be sent: a request without it must not erase the
            // margin. An empty value means "remove the margin" and is stored as null.
            'target_margin' => ['bail', 'present', 'nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'target_margin.*' => 'La marge doit être un nombre de 0 à 99,99 %, avec 2 décimales au plus.',
        ];
    }

    /**
     * The dish of the URL, /recipes/{dish}/margin.
     */
    private function dish(): Dish
    {
        $dish = $this->route('dish');

        abort_unless($dish instanceof Dish, 404);

        return $dish;
    }
}
