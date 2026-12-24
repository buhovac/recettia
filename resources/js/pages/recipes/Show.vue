<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Printer, Save } from '@lucide/vue';
import { computed } from 'vue';
import DishMarginController from '@/actions/App/Http/Controllers/DishMarginController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import LinePriceLink from '@/components/recipes/LinePriceLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { edit, index } from '@/routes/recipes';

type LineStatus = 'priced' | 'missing_price' | 'unit_mismatch';

type Line = {
    id: number;
    /** The price of the list this line is linked to, or null. */
    ingredient_id: number | null;
    name: string;
    /** Net quantity, decimal text without useless zeros, for example "320". */
    quantity: string;
    unit: string;
    waste_pct: string;
    gross_quantity: string;
    status: LineStatus;
    status_label: string;
    /** Decimal text with 2 decimals, or null when the line cannot be priced. */
    cost: string | null;
    /** Already in French, for example "2,19 € pour 250 g", or null. */
    price_text: string | null;
};

/** A line as the page shows it: the texts are built once. */
type ShownLine = Line & {
    quantityText: string;
    wasteText: string;
    grossText: string;
    costText: string | null;
};

const props = defineProps<{
    dish: {
        id: number;
        name: string;
        portions: number | null;
        status: 'draft' | 'validated';
        status_label: string;
        /** A percentage as decimal text, for example "70", or null. */
        target_margin: string | null;
        allergens_confirmed: boolean;
        allergens: { code: string; label: string }[];
    };
    lines: Line[];
    /** Every amount is decimal text computed by the server (BR08): no sum here. */
    cost: {
        known_total: string;
        complete: boolean;
        cost_per_portion: string | null;
        selling_price: string | null;
        /** A fraction, for example "0.3000" for 30 %. */
        food_cost_ratio: string | null;
    };
    /** The chef's price list, by name, to link a line by hand. */
    price_list: { id: number; name: string; price_text: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Mes recettes', href: index() },
            { title: 'Fiche du plat', href: '#' },
        ],
    },
});

const NO_BREAK_SPACE = '\u00A0';

// The same unit labels as the other screens.
const unitLabels = new Map<string, string>([
    ['g', 'g'],
    ['kg', 'kg'],
    ['ml', 'ml'],
    ['cl', 'cl'],
    ['l', 'l'],
    ['piece', 'pièce(s)'],
]);

// Amounts are decimal texts with a dot, shown with a comma like a French invoice.
const toDisplay = (value: string): string => value.replace('.', ',');

const money = (value: string): string =>
    `${toDisplay(value)}${NO_BREAK_SPACE}€`;

const withUnit = (quantity: string, unit: string): string =>
    `${toDisplay(quantity)}${NO_BREAK_SPACE}${unitLabels.get(unit) ?? unit}`;

/**
 * "0.3000" (a fraction) becomes "30": the decimal point moves two places in
 * the text, so no floating-point number is involved.
 */
const fractionToPercent = (fraction: string): string => {
    const [whole, decimals = ''] = fraction.split('.');
    const padded = decimals.padEnd(2, '0');
    const percent = `${whole}${padded.slice(0, 2)}`.replace(/^0+(?=\d)/, '');
    const rest = padded.slice(2).replace(/0+$/, '');

    return toDisplay(rest === '' ? percent : `${percent}.${rest}`);
};

const plural = (count: number, one: string, many: string): string =>
    `${count} ${count === 1 ? one : many}`;

const rows = computed<ShownLine[]>(() =>
    props.lines.map((line) => ({
        ...line,
        quantityText: withUnit(line.quantity, line.unit),
        wasteText: `${toDisplay(line.waste_pct)}${NO_BREAK_SPACE}%`,
        grossText: withUnit(line.gross_quantity, line.unit),
        costText: line.cost === null ? null : money(line.cost),
    })),
);

const unpricedCount = computed(
    () => props.lines.filter((line) => line.status !== 'priced').length,
);

const pricedCount = computed(() => props.lines.length - unpricedCount.value);

const printSheet = () => window.print();

// The chef types a comma ("72,5"); the server accepts it and stores a dot.
// An empty field removes the margin.
const marginText = (margin: string | null): string =>
    margin === null ? '' : toDisplay(margin);

const marginForm = useForm({
    target_margin: marginText(props.dish.target_margin),
});

const submitMargin = () => {
    // Refused by the server: the chef stays here and keeps what was typed.
    marginForm.submit(DishMarginController.update(props.dish.id), {
        preserveScroll: true,
        // Saved: show the value as the server stored it, for example "72,5".
        onSuccess: () => {
            marginForm.target_margin = marginText(props.dish.target_margin);
        },
    });
};

// Same amber as the notes of the other screens; the print classes keep it
// readable on paper, whatever the theme of the screen.
const amberClass =
    'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100 print:border-amber-300! print:bg-amber-50! print:text-amber-900!';

const linkClass = 'underline underline-offset-4 hover:no-underline';
</script>

<template>
    <Head :title="`Fiche de ${dish.name}`" />

    <div class="dish-sheet flex flex-col gap-6 p-4 md:max-w-4xl">
        <div class="flex flex-col gap-3">
            <div
                class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between md:gap-8"
            >
                <div class="flex min-w-0 flex-col gap-2">
                    <Heading
                        class="mb-0! break-words"
                        :title="dish.name"
                        :description="
                            dish.portions
                                ? `Fiche de coût · ${plural(dish.portions, 'portion', 'portions')}`
                                : 'Fiche de coût'
                        "
                    />
                    <Badge
                        class="self-start print:border-current! print:bg-transparent! print:text-foreground!"
                        :variant="
                            dish.status === 'draft' ? 'secondary' : 'default'
                        "
                        >{{ dish.status_label }}</Badge
                    >
                </div>

                <div class="flex flex-wrap gap-2 print:hidden">
                    <Button as-child variant="outline">
                        <Link :href="edit(dish.id)">Modifier la recette</Link>
                    </Button>
                    <Button type="button" @click="printSheet">
                        <Printer aria-hidden="true" />
                        Imprimer la fiche
                    </Button>
                </div>
            </div>

            <Link
                :href="index()"
                :class="[linkClass, 'self-start text-sm print:hidden']"
                >Retour aux recettes</Link
            >
        </div>

        <div
            v-if="
                dish.status === 'draft' ||
                !cost.complete ||
                dish.portions === null
            "
            class="flex flex-col gap-3"
        >
            <p
                v-if="dish.status === 'draft'"
                role="note"
                :class="[amberClass, 'rounded-md border p-3 text-sm']"
            >
                Allergènes non confirmés : vérifiez-les avant de servir ou
                d'imprimer cette fiche.
            </p>

            <p
                v-if="!cost.complete"
                role="note"
                :class="[amberClass, 'rounded-md border p-3 text-sm']"
            >
                <template v-if="lines.length === 0">
                    Aucun ingrédient : le coût ne peut pas être calculé.
                </template>
                <template v-else>
                    Coût incomplet : il manque un prix ou une unité compatible
                    sur {{ plural(unpricedCount, 'ligne', 'lignes') }}. Le total
                    ne couvre que les lignes connues.
                </template>
            </p>

            <p
                v-if="dish.portions === null"
                role="note"
                :class="[amberClass, 'rounded-md border p-3 text-sm']"
            >
                Nombre de portions inconnu : le coût par portion n'est pas
                calculé.
                <Link :href="edit(dish.id)" :class="[linkClass, 'print:hidden']"
                    >Indiquer le nombre de portions</Link
                >
            </p>
        </div>

        <section class="flex flex-col gap-3">
            <h3 class="text-lg font-semibold">Ingrédients</h3>

            <p v-if="!rows.length" class="text-sm text-muted-foreground">
                Cette recette n'a aucun ingrédient.
            </p>

            <template v-else>
                <!-- Phones: one card per line. Paper: the table below. -->
                <ul class="divide-y rounded-md border md:hidden print:hidden">
                    <li
                        v-for="row in rows"
                        :key="row.id"
                        class="flex flex-col gap-1 px-3 py-3 text-sm"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <p class="min-w-0 font-semibold break-words">
                                {{ row.name }}
                            </p>
                            <p class="shrink-0 tabular-nums">
                                <template v-if="row.costText">{{
                                    row.costText
                                }}</template>
                                <template v-else>
                                    <span aria-hidden="true">—</span>
                                    <span class="sr-only"
                                        >Coût non calculé</span
                                    >
                                </template>
                            </p>
                        </div>
                        <p class="text-muted-foreground">
                            {{ row.quantityText }} net · perte
                            {{ row.wasteText }} · {{ row.grossText }} brut
                        </p>
                        <p class="break-words text-muted-foreground">
                            {{ row.price_text ?? 'Aucun prix lié' }}
                        </p>
                        <div v-if="row.status !== 'priced'">
                            <Badge variant="outline" :class="amberClass">{{
                                row.status_label
                            }}</Badge>
                        </div>
                        <LinePriceLink
                            id-prefix="card"
                            :dish-id="dish.id"
                            :line="row"
                            :price-list="price_list"
                        />
                    </li>
                </ul>

                <!-- From md, and on paper: a table with column headers. -->
                <div class="hidden rounded-md border md:block print:block">
                    <table class="w-full table-fixed text-sm">
                        <caption class="sr-only">
                            Lignes de la recette et leur coût
                        </caption>
                        <thead>
                            <tr
                                class="border-b text-left text-muted-foreground"
                            >
                                <th
                                    scope="col"
                                    class="w-[28%] px-3 py-2 font-medium"
                                >
                                    Ingrédient
                                </th>
                                <th
                                    scope="col"
                                    class="w-[13%] px-3 py-2 text-right font-medium"
                                >
                                    Quantité nette
                                </th>
                                <th
                                    scope="col"
                                    class="w-[9%] px-3 py-2 text-right font-medium"
                                >
                                    Perte
                                </th>
                                <th
                                    scope="col"
                                    class="w-[13%] px-3 py-2 text-right font-medium"
                                >
                                    Quantité brute
                                </th>
                                <th
                                    scope="col"
                                    class="w-[24%] px-3 py-2 font-medium"
                                >
                                    Prix
                                </th>
                                <th
                                    scope="col"
                                    class="w-[13%] px-3 py-2 text-right font-medium"
                                >
                                    Coût
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr
                                v-for="row in rows"
                                :key="row.id"
                                class="print:break-inside-avoid"
                            >
                                <th
                                    scope="row"
                                    class="px-3 py-2 text-left align-top font-semibold break-words"
                                >
                                    {{ row.name }}
                                    <Badge
                                        v-if="row.status !== 'priced'"
                                        variant="outline"
                                        :class="[amberClass, 'mt-1 block']"
                                        >{{ row.status_label }}</Badge
                                    >
                                </th>
                                <td
                                    class="px-3 py-2 text-right align-top tabular-nums"
                                >
                                    {{ row.quantityText }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right align-top tabular-nums"
                                >
                                    {{ row.wasteText }}
                                </td>
                                <td
                                    class="px-3 py-2 text-right align-top tabular-nums"
                                >
                                    {{ row.grossText }}
                                </td>
                                <td class="px-3 py-2 align-top break-words">
                                    <template v-if="row.price_text">{{
                                        row.price_text
                                    }}</template>
                                    <template v-else>
                                        <span aria-hidden="true">—</span>
                                        <span class="sr-only"
                                            >Aucun prix lié</span
                                        >
                                    </template>
                                    <LinePriceLink
                                        class="mt-2"
                                        id-prefix="row"
                                        :dish-id="dish.id"
                                        :line="row"
                                        :price-list="price_list"
                                    />
                                </td>
                                <td
                                    class="px-3 py-2 text-right align-top tabular-nums"
                                >
                                    <template v-if="row.costText">{{
                                        row.costText
                                    }}</template>
                                    <template v-else>
                                        <span aria-hidden="true">—</span>
                                        <span class="sr-only"
                                            >Coût non calculé</span
                                        >
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </section>

        <section class="flex flex-col gap-3 print:break-inside-avoid">
            <h3 class="text-lg font-semibold">Coût</h3>

            <dl class="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                    <dt class="text-sm text-muted-foreground">
                        Coût total connu
                    </dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        <!-- No priced line: "0,00 €" would read as "free". -->
                        <template v-if="pricedCount > 0">{{
                            money(cost.known_total)
                        }}</template>
                        <template v-else>
                            <span aria-hidden="true">—</span>
                            <span class="sr-only">Aucune ligne chiffrée</span>
                        </template>
                    </dd>
                </div>
                <div class="flex flex-col gap-1">
                    <dt class="text-sm text-muted-foreground">
                        {{
                            cost.complete
                                ? 'Coût par portion'
                                : 'Coût par portion (partiel)'
                        }}
                    </dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        <template
                            v-if="
                                cost.cost_per_portion !== null &&
                                pricedCount > 0
                            "
                            >{{ money(cost.cost_per_portion) }}</template
                        >
                        <template v-else>
                            <span aria-hidden="true">—</span>
                            <span class="sr-only">Non calculé</span>
                        </template>
                    </dd>
                </div>

                <!-- BR13: no selling price from an incomplete cost. -->
                <template v-if="cost.complete && cost.selling_price !== null">
                    <div class="flex flex-col gap-1">
                        <dt class="text-sm text-muted-foreground">
                            Prix conseillé
                        </dt>
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ money(cost.selling_price) }}
                        </dd>
                    </div>
                    <div
                        v-if="cost.food_cost_ratio !== null"
                        class="flex flex-col gap-1"
                    >
                        <dt class="text-sm text-muted-foreground">
                            Ratio coût matière
                        </dt>
                        <dd class="text-lg font-semibold tabular-nums">
                            {{ fractionToPercent(cost.food_cost_ratio)
                            }}{{ NO_BREAK_SPACE }}%
                        </dd>
                    </div>
                </template>
            </dl>

            <p
                v-if="
                    cost.complete &&
                    cost.selling_price !== null &&
                    dish.target_margin !== null
                "
                class="text-sm text-muted-foreground"
            >
                Prix conseillé calculé pour une marge cible de
                {{ toDisplay(dish.target_margin) }}{{ NO_BREAK_SPACE }}%.
            </p>
            <p
                v-else-if="
                    cost.complete &&
                    dish.portions !== null &&
                    dish.target_margin === null
                "
                class="text-sm text-muted-foreground"
            >
                Aucune marge cible n'est définie : le prix conseillé n'est pas
                calculé.
            </p>

            <!-- Not printed: the sheet on paper only shows the result. -->
            <form
                class="flex flex-col gap-2 rounded-md border p-4 print:hidden"
                @submit.prevent="submitMargin"
            >
                <Label for="target-margin">Marge cible (en %)</Label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <Input
                        id="target-margin"
                        v-model="marginForm.target_margin"
                        class="sm:w-40"
                        inputmode="decimal"
                        autocomplete="off"
                        aria-describedby="target-margin-hint target-margin-error"
                        :aria-invalid="!!marginForm.errors.target_margin"
                    />
                    <Button
                        type="submit"
                        class="w-full sm:w-auto"
                        :disabled="marginForm.processing"
                    >
                        <Spinner v-if="marginForm.processing" />
                        <Save v-else aria-hidden="true" />
                        Enregistrer la marge
                    </Button>
                </div>
                <InputError
                    id="target-margin-error"
                    :message="marginForm.errors.target_margin"
                />
                <p
                    id="target-margin-hint"
                    class="text-sm text-muted-foreground"
                >
                    Part du prix de vente qui reste après le coût matière.
                    Exemple : 70 veut dire que le coût matière représente 30 %
                    du prix de vente. Laissez vide pour retirer la marge.
                </p>
                <p v-if="!cost.complete" class="text-sm text-muted-foreground">
                    Le prix conseillé apparaîtra quand tous les prix seront
                    connus.
                </p>
            </form>
        </section>

        <section class="flex flex-col gap-3 print:break-inside-avoid">
            <h3 class="text-lg font-semibold">Allergènes</h3>

            <ul v-if="dish.allergens.length" class="flex flex-wrap gap-2">
                <li v-for="allergen in dish.allergens" :key="allergen.code">
                    <Badge variant="outline">{{ allergen.label }}</Badge>
                </li>
            </ul>
            <p v-else class="text-sm text-muted-foreground">
                Aucun des 14 allergènes réglementaires.
            </p>
        </section>
    </div>
</template>

<style scoped>
/*
  On paper the sheet is always dark text on white, even when the screen is in
  dark mode: browsers do not print backgrounds by default, so light text would
  vanish. The values are those of the light theme of app.css, except a darker
  border so the lines show on paper.
*/
@media print {
    .dish-sheet {
        --background: hsl(0 0% 100%);
        --foreground: hsl(0 0% 3.9%);
        --muted-foreground: hsl(0 0% 45.1%);
        --border: hsl(0 0% 80%);
        background: var(--background);
        color: var(--foreground);
    }
}
</style>
