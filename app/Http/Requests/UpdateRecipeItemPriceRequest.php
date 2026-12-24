<?php

namespace App\Http\Requests;

use App\Models\Dish;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The price a chef links by hand to one line of a dish, or null to unlink it.
 * The line belongs to the dish (scoped binding of the route); here we check
 * that the dish and the price both belong to the chef (BR01).
 */
class UpdateRecipeItemPriceRequest extends FormRequest
{
    /**
     * Only the owner may change a dish (BR01). False gives a 403.
     */
    public function authorize(): bool
    {
        return $this->dish()->user_id === $this->user()?->id;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The field must be sent: a request without it must not erase the
            // link. Null means "unlink"; a number must be a price of this chef.
            'ingredient_id' => [
                'bail',
                'present',
                'nullable',
                'integer',
                Rule::exists('ingredients', 'id')->where('user_id', $this->user()?->id),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ingredient_id.present' => 'Choisissez un prix dans votre liste.',
            'ingredient_id.integer' => 'Cet ingrédient n\'est pas dans votre liste de prix.',
            'ingredient_id.exists' => 'Cet ingrédient n\'est pas dans votre liste de prix.',
        ];
    }

    /**
     * The dish of the URL, /recipes/{dish}/lines/{recipeItem}/price.
     */
    private function dish(): Dish
    {
        $dish = $this->route('dish');

        abort_unless($dish instanceof Dish, 404);

        return $dish;
    }
}
