<?php

namespace App\Http\Requests;

use App\Enums\Allergen;
use App\Models\Dish;
use App\Services\RecipeAnalysis\RecipeAnalysisValidator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The dish as the chef corrected it. Everything comes from the browser, so
 * everything is checked again. The limits match the database columns:
 * quantity decimal(10,3), waste_pct decimal(5,2).
 */

/*
 * Ce fichier contrôle tout ce que le navigateur envoie : le plat appartient bien au chef,
 * les quantités sont au-dessus de 0, l'unité et les allergènes sont dans la liste.
 */
class UpdateDishRequest extends FormRequest
{
    public const MAX_LINES = 200;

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
            'name' => ['bail', 'required', 'string', 'max:255', 'regex:/\S/u'],
            // Null is allowed: the AI may not have found the number of portions.
            'portions' => ['bail', 'nullable', 'integer', 'min:1', 'max:9999'],

            'lines' => ['bail', 'required', 'array', 'list', 'max:'.self::MAX_LINES],
            // Null for a line the chef has just added. Otherwise the line must belong
            // to THIS dish: nobody can change a line of another recipe.
            'lines.*.id' => [
                'bail', 'nullable', 'integer', 'distinct',
                Rule::exists('recipe_items', 'id')->where('dish_id', $this->dish()->id),
            ],
            'lines.*.name' => ['bail', 'required', 'string', 'max:255', 'regex:/\S/u'],
            // Quantity > 0 (BR05).
            'lines.*.quantity' => ['bail', 'required', 'numeric', 'gt:0', 'max:9999999.999', 'decimal:0,3'],
            'lines.*.unit' => ['bail', 'required', 'string', Rule::in(RecipeAnalysisValidator::ALLOWED_UNITS)],
            // Waste from 0 to below 100 % (BR06).
            'lines.*.waste_pct' => ['bail', 'required', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],

            // An empty list is allowed: some dishes have no allergen.
            'allergens' => ['present', 'array', 'list'],
            // Only the 14 EU allergens (BR02).
            'allergens.*' => ['bail', 'string', 'distinct', Rule::in(Allergen::codes())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.*' => 'Indiquez le nom de la recette (255 caractères au plus).',
            'portions.*' => 'Le nombre de portions doit être un nombre entier entre 1 et 9999.',
            'lines.max' => 'Une recette ne peut pas dépasser '.self::MAX_LINES.' ingrédients.',
            'lines.*' => 'Gardez au moins un ingrédient.',
            'lines.*.id.*' => 'Cette ligne n\'existe plus : rechargez la page.',
            'lines.*.name.*' => 'Indiquez le nom de l\'ingrédient (255 caractères au plus).',
            'lines.*.quantity.*' => 'La quantité doit être un nombre supérieur à 0, avec 3 décimales au plus.',
            'lines.*.unit.*' => 'Choisissez une unité dans la liste.',
            'lines.*.waste_pct.*' => 'La perte doit être entre 0 et 99,99 %, avec 2 décimales au plus.',
            'allergens.*' => 'La liste des allergènes est invalide : rechargez la page.',
        ];
    }

    /**
     * The dish of the URL, /recipes/{dish}.
     */
    private function dish(): Dish
    {
        $dish = $this->route('dish');

        abort_unless($dish instanceof Dish, 404);

        return $dish;
    }
}
