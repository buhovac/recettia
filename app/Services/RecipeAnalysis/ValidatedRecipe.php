<?php

namespace App\Services\RecipeAnalysis;

/**
 * A model response that passed validation, with units normalised to g, ml or piece.
 */
final readonly class ValidatedRecipe
{
    /**
     * @param  list<array{name: string, quantity: float, unit: string, note: ?string}>  $ingredients
     * @param  list<array{code: string, label: string, source_ingredients: list<string>}>  $allergens
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $dishName,
        public ?int $portions,
        public array $ingredients,
        public array $allergens,
        public array $warnings,
    ) {}

    /**
     * Rebuilds a recipe from toArray(), for example after a trip through the
     * session. Only arrays this application wrote are read back here.
     *
     * @param  array{dish_name: string, portions: ?int, ingredients: list<array{name: string, quantity: float, unit: string, note: ?string}>, allergens: list<array{code: string, label: string, source_ingredients: list<string>}>, warnings: list<string>}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            dishName: $data['dish_name'],
            portions: $data['portions'],
            ingredients: $data['ingredients'],
            allergens: $data['allergens'],
            warnings: $data['warnings'],
        );
    }

    /**
     * @return array{dish_name: string, portions: ?int, ingredients: list<array{name: string, quantity: float, unit: string, note: ?string}>, allergens: list<array{code: string, label: string, source_ingredients: list<string>}>, warnings: list<string>}
     */
    public function toArray(): array
    {
        return [
            'dish_name' => $this->dishName,
            'portions' => $this->portions,
            'ingredients' => $this->ingredients,
            'allergens' => $this->allergens,
            'warnings' => $this->warnings,
        ];
    }
}
