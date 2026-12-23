<?php

namespace App\Actions;

use App\Enums\PriceSource;
use App\Models\Ingredient;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the invoice lines the chef confirmed into the chef's own price list.
 *
 * A line is matched to an existing ingredient of THIS user by name, ignoring
 * case and extra spaces; no match creates one. Ingredients of other users are
 * never read or written. Everything is written in one transaction, and the
 * amounts go through decimal strings, never floats.
 */
class SaveInvoicePrices
{
    /**
     * @param  list<array{name: string, pack_quantity: string|int|float, unit: string, unit_price: string|int|float}>  $lines
     * @return array{created: int, updated: int}
     */
    public function handle(User $user, array $lines, ?string $supplier, ?string $invoiceDate): array
    {
        $observedAt = $invoiceDate === null ? Carbon::now() : Carbon::parse($invoiceDate)->startOfDay();

        return DB::transaction(function () use ($user, $lines, $supplier, $observedAt): array {
            $priceList = $this->priceListByName($user);
            $created = 0;
            $updated = 0;

            foreach ($lines as $line) {
                $attributes = [
                    'unit' => $line['unit'],
                    'purchase_quantity' => BigDecimal::of((string) $line['pack_quantity'])->toScale(3, RoundingMode::Unnecessary)->toString(),
                    'price' => BigDecimal::of((string) $line['unit_price'])->toScale(2, RoundingMode::Unnecessary)->toString(),
                    'price_source' => PriceSource::Invoice,
                    'price_observed_at' => $observedAt,
                ];

                // A line without supplier must not erase the one already known.
                if ($supplier !== null) {
                    $attributes['supplier'] = $supplier;
                }

                $key = self::key($line['name']);
                $ingredient = $priceList->get($key);

                if ($ingredient === null) {
                    $priceList->put($key, $user->ingredients()->create(['name' => self::clean($line['name']), ...$attributes]));
                    $created++;
                } else {
                    $ingredient->update($attributes);
                    $updated++;
                }
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }

    /**
     * The chef's whole price list in one query, keyed by normalised name. The
     * comparison is done in PHP so accented capitals match too ("Crème" and
     * "crème"), which SQLite's lower() does not do. If two ingredients share a
     * name, the latest one wins, as in SaveDraftDish.
     *
     * @return Collection<string, Ingredient>
     */
    private function priceListByName(User $user): Collection
    {
        return $user->ingredients()->orderBy('id')->get()->keyBy(fn (Ingredient $ingredient): string => self::key($ingredient->name));
    }

    private static function key(string $name): string
    {
        return mb_strtolower(self::clean($name));
    }

    /**
     * With each run of spaces (no-break spaces too) reduced to one, then trimmed.
     */
    private static function clean(string $name): string
    {
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }
}
