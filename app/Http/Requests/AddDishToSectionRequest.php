<?php

namespace App\Http\Requests;

use App\Enums\DishStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddDishToSectionRequest extends FormRequest
{
    /**
     * Only one of the chef's own validated dishes can enter a menu (BR01, BR03).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'dish_id' => [
                'required',
                'integer',
                Rule::exists('dishes', 'id')
                    ->where('user_id', $this->user()?->id)
                    ->where('status', DishStatus::Validated->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dish_id.exists' => 'Choisissez une de vos recettes validées.',
        ];
    }
}
