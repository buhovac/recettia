<?php

namespace Database\Seeders;

use App\Enums\Allergen;
use App\Enums\DishStatus;
use App\Enums\PriceSource;
use App\Models\Dish;
use App\Models\Ingredient;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A demo chef with a price list and four dishes in different states, to show
 * the dish sheet from an empty database. Never runs in production.
 *
 *     php artisan db:seed --class=DemoKitchenSeeder
 *
 * Login: demo-chef@example.test, password: see AiUsageDemoSeeder::PASSWORD.
 *
 * Running it again resets the demo: the dishes and the ingredients of the demo
 * chef are deleted and created again. Menus and the data of any other user are
 * not touched.
 */
class DemoKitchenSeeder extends Seeder
{
    public const CHEF_EMAIL = 'demo-chef@example.test';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoKitchenSeeder must never run in production.');
        }

        DB::transaction(function (): void {
            $chef = $this->freshChef();
            $prices = $this->createPriceList($chef);

            $this->createRiceMilk($chef, $prices);
            $this->createRisotto($chef, $prices);
            $this->createSalad($chef, $prices);
            $this->createCrepes($chef, $prices);
        });

        $this->command?->info('Demo kitchen ready: '.self::CHEF_EMAIL);
    }

    /**
     * The demo chef, without any dish or ingredient. The dishes go first: a
     * recipe line keeps its ingredient, and its lines and allergens follow
     * their dish.
     */
    private function freshChef(): User
    {
        $chef = User::query()->where('email', self::CHEF_EMAIL)->first();

        if ($chef === null) {
            return User::factory()->create([
                'name' => 'Chef Démo',
                'email' => self::CHEF_EMAIL,
                'password' => AiUsageDemoSeeder::PASSWORD,
            ]);
        }

        $chef->dishes()->delete();
        $chef->ingredients()->delete();

        return $chef;
    }

    /**
     * The chef's price list, keyed by the short names the dishes use.
     *
     * @return array<string, Ingredient>
     */
    private function createPriceList(User $chef): array
    {
        return [
            'rice' => $this->ingredient($chef, 'Riz rond', 'kg', '5', '11.50', PriceSource::Invoice, 'Grossiste Martin', 12),
            'milk' => $this->ingredient($chef, 'Lait entier', 'l', '1', '1.20'),
            'butter' => $this->ingredient($chef, 'Beurre doux', 'g', '250', '2.50', PriceSource::Invoice, 'Laiterie du Val', 12),
            'sugar' => $this->ingredient($chef, 'Sucre', 'kg', '1', '1.60'),
            'flour' => $this->ingredient($chef, 'Farine T55', 'kg', '10', '8.90', PriceSource::Invoice, 'Grossiste Martin', 12),
            'eggs' => $this->ingredient($chef, 'Oeufs', 'piece', '30', '7.50', PriceSource::Invoice, 'Ferme des Trois Chênes', 5),
            'cream' => $this->ingredient($chef, 'Crème fraîche', 'cl', '50', '2.00'),
            'parmesan' => $this->ingredient($chef, 'Parmesan', 'g', '200', '6.00', PriceSource::Invoice, 'Fromagerie du Marché', 5),
            'oil' => $this->ingredient($chef, 'Huile d\'olive vierge extra', 'l', '3', '27.00', PriceSource::Invoice, 'Grossiste Martin', 12),
            'salt' => $this->ingredient($chef, 'Sel fin', 'kg', '1', '2.50'),
            'lettuce' => $this->ingredient($chef, 'Salade romaine', 'piece', '1', '1.20'),
            'lemon' => $this->ingredient($chef, 'Jus de citron', 'ml', '1000', '4.50'),
        ];
    }

    /**
     * One pack: `$price` euros for `$packSize` of `$unit`. A price read on an
     * invoice has a supplier and the date of that invoice.
     */
    private function ingredient(
        User $chef,
        string $name,
        string $unit,
        string $packSize,
        string $price,
        PriceSource $source = PriceSource::Manual,
        ?string $supplier = null,
        ?int $invoiceDaysAgo = null,
    ): Ingredient {
        return $chef->ingredients()->create([
            'name' => $name,
            'unit' => $unit,
            'purchase_quantity' => $packSize,
            'price' => $price,
            'price_source' => $source,
            'supplier' => $supplier,
            'price_observed_at' => $invoiceDaysAgo === null ? null : now()->subDays($invoiceDaysAgo)->startOfDay(),
        ]);
    }

    /**
     * Validated, margin 65 %, every line priced: the complete case, with an
     * advised selling price.
     *
     * @param  array<string, Ingredient>  $prices
     */
    private function createRiceMilk(User $chef, array $prices): void
    {
        $this->dish(
            $chef,
            [
                'name' => 'Riz au lait',
                'recipe_text' => 'Riz au lait pour 4 personnes : 200 g de riz rond, 1 litre de lait entier, 80 g de sucre, 20 g de beurre. Cuire le riz doucement dans le lait, sucrer en fin de cuisson, ajouter le beurre.',
                'portions' => 4,
                'target_margin' => '65',
                'status' => DishStatus::Validated,
                'allergens_confirmed_at' => now(),
            ],
            [
                ['riz rond', '200', 'g', '0', $prices['rice']],
                ['lait entier', '1', 'l', '0', $prices['milk']],
                ['sucre', '80', 'g', '0', $prices['sugar']],
                ['beurre', '20', 'g', '0', $prices['butter']],
            ],
            [Allergen::Milk->value => ['lait entier', 'beurre']],
        );
    }

    /**
     * Draft, no margin, two lines to link by hand: the names of the recipe
     * ("crème", "grana padano") are not the names of the price list
     * ("Crème fraîche", "Parmesan").
     *
     * @param  array<string, Ingredient>  $prices
     */
    private function createRisotto(User $chef, array $prices): void
    {
        $this->dish(
            $chef,
            [
                'name' => 'Risotto crémeux',
                'recipe_text' => 'Risotto crémeux pour 4 : 320 g de riz rond, 40 g de beurre, 20 cl de crème, 60 g de grana padano, sel. Cuire le riz en ajoutant de l\'eau chaude salée louche par louche, finir avec le beurre, la crème et le grana.',
                'portions' => 4,
                'status' => DishStatus::Draft,
            ],
            [
                ['riz rond', '320', 'g', '0', $prices['rice']],
                ['beurre', '40', 'g', '0', $prices['butter']],
                ['crème', '20', 'cl', '0', null],
                ['grana padano', '60', 'g', '0', null],
                ['sel', '4', 'g', '0', $prices['salt']],
            ],
            [Allergen::Milk->value => ['beurre', 'crème', 'grana padano']],
        );
    }

    /**
     * Validated, margin 70 %, the oil is weighed in the recipe but sold by the
     * litre: the cost cannot be computed and is not guessed.
     *
     * @param  array<string, Ingredient>  $prices
     */
    private function createSalad(User $chef, array $prices): void
    {
        $this->dish(
            $chef,
            [
                'name' => 'Salade huilée',
                'recipe_text' => 'Salade huilée pour 2 : 1 salade romaine, 30 g d\'huile d\'olive vierge extra, 2 cl de jus de citron, 3 g de sel. Laver et essorer la salade, assaisonner au dernier moment.',
                'portions' => 2,
                'target_margin' => '70',
                'status' => DishStatus::Validated,
                'allergens_confirmed_at' => now(),
            ],
            [
                // A fifth of the lettuce is lost (outer leaves).
                ['salade romaine', '1', 'piece', '20', $prices['lettuce']],
                ['jus de citron', '2', 'cl', '0', $prices['lemon']],
                ['huile d\'olive vierge extra', '30', 'g', '0', $prices['oil']],
                ['sel', '3', 'g', '0', $prices['salt']],
            ],
            [],
        );
    }

    /**
     * Draft, margin 70 %, every line priced: complete, with an advised price,
     * and not validated yet.
     *
     * @param  array<string, Ingredient>  $prices
     */
    private function createCrepes(User $chef, array $prices): void
    {
        $this->dish(
            $chef,
            [
                'name' => 'Crêpes',
                'recipe_text' => 'Crêpes pour 6 personnes : 250 g de farine, 4 oeufs, 50 cl de lait, 50 g de beurre fondu, 30 g de sucre. Mélanger la farine, le sucre et les oeufs, délayer avec le lait, ajouter le beurre fondu et laisser reposer une heure.',
                'portions' => 6,
                'target_margin' => '70',
                'status' => DishStatus::Draft,
            ],
            [
                ['farine', '250', 'g', '0', $prices['flour']],
                ['oeufs', '4', 'piece', '0', $prices['eggs']],
                ['lait', '50', 'cl', '0', $prices['milk']],
                ['beurre', '50', 'g', '0', $prices['butter']],
                ['sucre', '30', 'g', '0', $prices['sugar']],
            ],
            [
                Allergen::Gluten->value => ['farine'],
                Allergen::Milk->value => ['lait', 'beurre'],
                Allergen::Eggs->value => ['oeufs'],
            ],
        );
    }

    /**
     * A dish as the analysis leaves it: written by the model, so `ai_generated`.
     * A line needs a price exactly when it is not linked to the price list.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{string, string, string, string, Ingredient|null}>  $lines  Name, quantity, unit, waste in %, ingredient.
     * @param  array<string, list<string>>  $allergens  Allergen code => names of the lines it comes from.
     */
    private function dish(User $chef, array $attributes, array $lines, array $allergens): Dish
    {
        $dish = $chef->dishes()->create([...$attributes, 'ai_generated' => true]);

        foreach ($lines as [$name, $quantity, $unit, $wastePct, $ingredient]) {
            $dish->recipeItems()->create([
                'raw_name' => $name,
                'quantity' => $quantity,
                'unit' => $unit,
                'waste_pct' => $wastePct,
                'ingredient_id' => $ingredient?->id,
                'needs_price' => $ingredient === null,
            ]);
        }

        foreach ($allergens as $code => $sources) {
            $dish->allergens()->create(['allergen_code' => $code, 'source_ingredients' => $sources]);
        }

        return $dish;
    }
}
