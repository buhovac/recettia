<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ListPlus } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { analyze } from '@/routes/invoices';
import { index } from '@/routes/prices';

type PriceRow = {
    id: number;
    name: string;
    /** Decimal text with 2 decimals, for example "2.19". */
    price: string;
    /** Decimal text without useless zeros, for example "250" or "0.5". */
    purchase_quantity: string;
    unit: string;
    supplier: string | null;
    price_source: string;
    price_source_label: string;
    /** Already in French, or null when the price has no date. */
    price_observed_on: string | null;
};

/** A row as the page shows it: the texts are built once, not at each keystroke. */
type ShownRow = PriceRow & {
    priceText: string;
    packText: string;
    /** Source, then the date when there is one. */
    sourceText: string;
    /** Name and supplier without accents or capitals, what the search looks in. */
    haystack: string;
};

const props = defineProps<{
    ingredients: PriceRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Liste des prix',
                href: index(),
            },
        ],
    },
});

// The same unit labels as the invoice screen (invoices/Analyze.vue).
const unitLabels = new Map<string, string>([
    ['g', 'g'],
    ['kg', 'kg'],
    ['ml', 'ml'],
    ['cl', 'cl'],
    ['l', 'l'],
    ['piece', 'pièce(s)'],
]);

const NO_BREAK_SPACE = '\u00A0';

// The prices are shown with a comma, the way a French invoice writes them.
const toDisplay = (value: string): string => value.replace('.', ',');

// Same text without capitals and accents, so "creme" finds "Crème fraîche".
const normalize = (text: string): string =>
    text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

// Sorted and prepared once per list, then only filtered when the chef types:
// with several hundred rows, nothing heavy runs at each keystroke.
const rows = computed<ShownRow[]>(() =>
    [...props.ingredients]
        .sort((a, b) =>
            a.name.localeCompare(b.name, 'fr', { sensitivity: 'base' }),
        )
        .map((row) => ({
            ...row,
            priceText: `${toDisplay(row.price)}${NO_BREAK_SPACE}€`,
            packText: `${toDisplay(row.purchase_quantity)}${NO_BREAK_SPACE}${unitLabels.get(row.unit) ?? row.unit}`,
            sourceText: [row.price_source_label, row.price_observed_on]
                .filter((part) => part !== null)
                .join(' · '),
            // A line break between the two, so a search cannot match across them.
            haystack: normalize(`${row.name}\n${row.supplier ?? ''}`),
        })),
);

const query = ref('');

const needle = computed(() => normalize(query.value.trim()));

const shownRows = computed(() =>
    needle.value === ''
        ? rows.value
        : rows.value.filter((row) => row.haystack.includes(needle.value)),
);

// One sentence for the screen and for screen readers: the count, or why the list is empty.
const status = computed(() => {
    if (needle.value === '') {
        return `${rows.value.length} prix`;
    }

    const found = shownRows.value.length;

    if (found === 0) {
        return `Aucun résultat pour «${NO_BREAK_SPACE}${query.value.trim()}${NO_BREAK_SPACE}»`;
    }

    return `${found} ${found === 1 ? 'résultat' : 'résultats'} sur ${rows.value.length}`;
});
</script>

<template>
    <Head title="Liste des prix" />

    <div class="flex flex-col gap-6 p-4 md:max-w-5xl">
        <div
            class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between md:gap-8"
        >
            <Heading
                class="mb-0! md:min-w-0 md:flex-1"
                title="Liste des prix"
                description="Les prix d'achat enregistrés pour vos ingrédients. Ils servent à calculer le coût de vos recettes."
            />

            <div class="flex flex-col gap-3 md:w-64 md:shrink-0 lg:w-80">
                <Button as-child class="w-full">
                    <Link :href="analyze()">
                        <ListPlus aria-hidden="true" />
                        Ajouter des prix
                    </Link>
                </Button>

                <div v-if="rows.length" class="flex flex-col gap-1.5">
                    <Label for="price-search" class="sr-only"
                        >Rechercher un ingrédient</Label
                    >
                    <Input
                        id="price-search"
                        v-model="query"
                        type="search"
                        autocomplete="off"
                        placeholder="Nom ou fournisseur"
                    />
                </div>
            </div>
        </div>

        <div
            v-if="!rows.length"
            class="flex flex-col gap-2 rounded-md border border-dashed p-6 text-sm"
        >
            <p class="font-medium">Votre liste de prix est vide.</p>
            <p class="text-muted-foreground">
                Ajoutez des prix à partir d'une facture ou de la liste de prix
                de votre fournisseur : ils apparaîtront ici.
            </p>
            <Link
                :href="analyze()"
                class="self-start underline underline-offset-4 hover:no-underline"
                >Ajouter des prix</Link
            >
        </div>

        <div v-else class="flex flex-col gap-3">
            <p
                role="status"
                aria-live="polite"
                aria-atomic="true"
                class="text-sm break-words text-muted-foreground"
            >
                {{ status }}
            </p>

            <template v-if="shownRows.length">
                <!-- Phones: one card per ingredient. -->
                <ul class="divide-y rounded-md border md:hidden">
                    <li
                        v-for="row in shownRows"
                        :key="row.id"
                        class="flex flex-col gap-1 px-3 py-3 text-sm"
                    >
                        <p class="font-semibold break-words">{{ row.name }}</p>
                        <p>{{ row.priceText }} pour {{ row.packText }}</p>
                        <p class="text-xs break-words text-muted-foreground">
                            <template v-if="row.supplier">{{
                                row.supplier
                            }}</template>
                            <template v-else>
                                <span aria-hidden="true">—</span>
                                <span class="sr-only"
                                    >Fournisseur non renseigné</span
                                >
                            </template>
                            · {{ row.sourceText }}
                        </p>
                    </li>
                </ul>

                <!-- From md: a table with column headers. -->
                <div class="hidden rounded-md border md:block">
                    <table class="w-full table-fixed text-sm">
                        <caption class="sr-only">
                            Prix enregistrés
                        </caption>
                        <thead>
                            <tr
                                class="border-b text-left text-muted-foreground"
                            >
                                <th
                                    scope="col"
                                    class="w-[28%] px-3 py-2 font-medium"
                                >
                                    Nom
                                </th>
                                <th
                                    scope="col"
                                    class="w-[14%] px-3 py-2 text-right font-medium"
                                >
                                    Prix
                                </th>
                                <th
                                    scope="col"
                                    class="w-[16%] px-3 py-2 font-medium"
                                >
                                    Pour
                                </th>
                                <th
                                    scope="col"
                                    class="w-[20%] px-3 py-2 font-medium"
                                >
                                    Fournisseur
                                </th>
                                <th
                                    scope="col"
                                    class="w-[22%] px-3 py-2 font-medium"
                                >
                                    Source et date
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="row in shownRows" :key="row.id">
                                <th
                                    scope="row"
                                    class="px-3 py-2 text-left align-top font-semibold break-words"
                                >
                                    {{ row.name }}
                                </th>
                                <td
                                    class="px-3 py-2 text-right align-top tabular-nums"
                                >
                                    {{ row.priceText }}
                                </td>
                                <td class="px-3 py-2 align-top break-words">
                                    {{ row.packText }}
                                </td>
                                <td class="px-3 py-2 align-top break-words">
                                    <template v-if="row.supplier">{{
                                        row.supplier
                                    }}</template>
                                    <template v-else>
                                        <span aria-hidden="true">—</span>
                                        <span class="sr-only"
                                            >Fournisseur non renseigné</span
                                        >
                                    </template>
                                </td>
                                <td class="px-3 py-2 align-top break-words">
                                    {{ row.price_source_label }}
                                    <span
                                        v-if="row.price_observed_on"
                                        class="block text-xs text-muted-foreground"
                                        >{{ row.price_observed_on }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </div>
    </div>
</template>
