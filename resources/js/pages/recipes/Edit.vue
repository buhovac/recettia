<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Plus, Save, Trash2 } from '@lucide/vue';
import DishController from '@/actions/App/Http/Controllers/DishController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/recipes';

type Unit = 'g' | 'kg' | 'ml' | 'cl' | 'l' | 'piece';

type Line = {
    /** Null for a line added on this page: it is not in the database yet. */
    id: number | null;
    name: string;
    quantity: string;
    unit: Unit;
    waste_pct: string;
    needs_price: boolean;
};

const props = defineProps<{
    dish: {
        id: number;
        name: string;
        portions: number | null;
        status: 'draft' | 'validated';
        status_label: string;
        recipe_text: string | null;
        lines: Line[];
        allergens: { code: string; source_ingredients: string[] }[];
    };
    /** The 14 EU allergens. */
    allergenOptions: { code: string; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Mes recettes', href: index() },
            { title: 'Modifier la recette', href: '#' },
        ],
    },
});

const units: { value: Unit; label: string }[] = [
    { value: 'g', label: 'g' },
    { value: 'kg', label: 'kg' },
    { value: 'ml', label: 'ml' },
    { value: 'cl', label: 'cl' },
    { value: 'l', label: 'l' },
    { value: 'piece', label: 'pièce(s)' },
];

// The chef reads and types a comma, the server expects a dot.
const toDisplay = (value: string): string => value.replace('.', ',');
const toDecimal = (value: string): string =>
    value.replace(/\s/g, '').replace(',', '.');

// Vue needs a stable key for each row. A new line has no id yet, so each row
// gets its own number, used on this page only.
let nextKey = 0;

const form = useForm({
    name: props.dish.name,
    portions: props.dish.portions?.toString() ?? '',
    lines: props.dish.lines.map((line) => ({
        ...line,
        key: nextKey++,
        quantity: toDisplay(line.quantity),
        waste_pct: toDisplay(line.waste_pct),
    })),
    allergens: props.dish.allergens.map((allergen) => allergen.code),
});

// What really leaves for the server: numbers with a dot, no display field.
form.transform((data) => ({
    name: data.name,
    portions: String(data.portions).trim() || null,
    lines: data.lines.map((line) => ({
        id: line.id,
        name: line.name,
        quantity: toDecimal(line.quantity),
        unit: line.unit,
        // An empty waste means no waste.
        waste_pct: toDecimal(line.waste_pct) || '0',
    })),
    allergens: data.allergens,
}));

const addLine = () => {
    form.lines.push({
        id: null,
        key: nextKey++,
        name: '',
        quantity: '',
        unit: 'g',
        waste_pct: '0',
        needs_price: false,
    });
};

const removeLine = (position: number) => {
    form.lines.splice(position, 1);
    // The errors are numbered by position: they are wrong once a line is gone.
    form.clearErrors();
};

const toggleAllergen = (code: string, checked: boolean | 'indeterminate') => {
    form.allergens = form.allergens.filter((item) => item !== code);

    if (checked === true) {
        form.allergens.push(code);
    }
};

/** The ingredients in which the AI found this allergen, for the chef to check. */
const sourcesOf = (code: string): string =>
    props.dish.allergens
        .find((allergen) => allergen.code === code)
        ?.source_ingredients.join(', ') ?? '';

// Laravel names an error "lines.2.quantity": third line, quantity field.
const lineError = (position: number, field: string): string | undefined =>
    (form.errors as Record<string, string | undefined>)[
        `lines.${position}.${field}`
    ];

const lineErrors = (position: number): string[] =>
    ['id', 'name', 'quantity', 'unit', 'waste_pct']
        .map((field) => lineError(position, field))
        .filter((message): message is string => !!message);

const submit = () => {
    // Refused by the server: the chef stays here and keeps what was typed.
    form.submit(DishController.update(props.dish.id), {
        preserveScroll: 'errors',
        preserveState: 'errors',
    });
};

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm [&>option]:bg-background [&>option]:text-foreground';
</script>

<template>
    <Head :title="`Modifier ${dish.name}`" />

    <form class="flex flex-col gap-8 p-4 md:max-w-3xl" @submit.prevent="submit">
        <div class="flex flex-col gap-3">
            <Heading
                title="Modifier la recette"
                description="Corrigez ce que l'IA a lu : nom, portions, ingrédients et allergènes. Rien n'est enregistré avant votre clic."
            />
            <Badge
                class="self-start"
                :variant="dish.status === 'draft' ? 'secondary' : 'default'"
                >{{ dish.status_label }}</Badge
            >
            <p
                v-if="dish.status === 'validated'"
                role="note"
                class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
            >
                Si vous ajoutez, retirez ou renommez un ingrédient, ou si vous
                changez un allergène, la recette redevient un brouillon : vous
                devrez confirmer ses allergènes à nouveau.
            </p>
        </div>

        <details v-if="dish.recipe_text" class="rounded-md border p-3 text-sm">
            <summary class="cursor-pointer font-medium">
                Texte de départ, pour comparer
            </summary>
            <p class="mt-3 break-words whitespace-pre-wrap">
                {{ dish.recipe_text }}
            </p>
        </details>

        <div class="grid items-start gap-3 sm:grid-cols-[1fr_10rem]">
            <div class="flex flex-col gap-1.5">
                <Label for="name">Nom de la recette</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    maxlength="255"
                    autocomplete="off"
                    :aria-invalid="!!form.errors.name"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="flex flex-col gap-1.5">
                <Label for="portions">Portions</Label>
                <Input
                    id="portions"
                    v-model="form.portions"
                    inputmode="numeric"
                    autocomplete="off"
                    :aria-invalid="!!form.errors.portions"
                />
                <InputError :message="form.errors.portions" />
            </div>
        </div>

        <section class="flex flex-col gap-3">
            <h3 class="text-lg font-semibold">Ingrédients</h3>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="(line, position) in form.lines"
                    :key="line.key"
                    class="flex flex-col gap-3 rounded-md border p-3"
                >
                    <div class="flex items-end gap-2">
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <Label :for="`line-${line.key}-name`"
                                >Ingrédient</Label
                            >
                            <Input
                                :id="`line-${line.key}-name`"
                                v-model="line.name"
                                maxlength="255"
                                autocomplete="off"
                                :aria-invalid="!!lineError(position, 'name')"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            :aria-label="`Retirer ${line.name || 'cet ingrédient'}`"
                            @click="removeLine(position)"
                        >
                            <Trash2 aria-hidden="true" />
                        </Button>
                    </div>

                    <div class="grid grid-cols-3 items-end gap-2 sm:gap-3">
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`line-${line.key}-quantity`"
                                >Quantité</Label
                            >
                            <Input
                                :id="`line-${line.key}-quantity`"
                                v-model="line.quantity"
                                inputmode="decimal"
                                autocomplete="off"
                                :aria-invalid="
                                    !!lineError(position, 'quantity')
                                "
                            />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`line-${line.key}-unit`">Unité</Label>
                            <select
                                :id="`line-${line.key}-unit`"
                                v-model="line.unit"
                                :class="selectClass"
                                :aria-invalid="!!lineError(position, 'unit')"
                            >
                                <option
                                    v-for="unit in units"
                                    :key="unit.value"
                                    :value="unit.value"
                                >
                                    {{ unit.label }}
                                </option>
                            </select>
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`line-${line.key}-waste`"
                                >Perte (%)</Label
                            >
                            <Input
                                :id="`line-${line.key}-waste`"
                                v-model="line.waste_pct"
                                inputmode="decimal"
                                autocomplete="off"
                                :aria-invalid="
                                    !!lineError(position, 'waste_pct')
                                "
                            />
                        </div>
                    </div>

                    <InputError
                        v-for="message in lineErrors(position)"
                        :key="message"
                        :message="message"
                    />

                    <p
                        v-if="line.needs_price"
                        class="text-sm text-amber-700 dark:text-amber-300"
                    >
                        Sans prix : cet ingrédient n'était pas dans votre liste
                        des prix au dernier enregistrement.
                    </p>
                </li>
            </ul>

            <InputError :message="form.errors.lines" />

            <Button
                type="button"
                variant="outline"
                class="w-full sm:w-auto sm:self-start"
                @click="addLine"
            >
                <Plus aria-hidden="true" />
                Ajouter un ingrédient
            </Button>
        </section>

        <fieldset class="flex flex-col gap-3">
            <legend class="mb-3 text-lg font-semibold">Allergènes</legend>
            <p class="text-sm text-muted-foreground">
                Vérifiez la liste : l'IA peut se tromper ou en oublier.
            </p>
            <ul class="grid gap-2 sm:grid-cols-2">
                <li
                    v-for="option in allergenOptions"
                    :key="option.code"
                    class="flex items-start gap-2 rounded-md border p-3"
                >
                    <Checkbox
                        :id="`allergen-${option.code}`"
                        :model-value="form.allergens.includes(option.code)"
                        @update:model-value="
                            (value) => toggleAllergen(option.code, value)
                        "
                    />
                    <div class="flex min-w-0 flex-col gap-1">
                        <Label :for="`allergen-${option.code}`">{{
                            option.label
                        }}</Label>
                        <p
                            v-if="sourcesOf(option.code)"
                            class="text-xs break-words text-muted-foreground"
                        >
                            Détecté par l'IA dans : {{ sourcesOf(option.code) }}
                        </p>
                    </div>
                </li>
            </ul>
            <InputError :message="form.errors.allergens" />
        </fieldset>

        <div class="flex flex-col gap-2 border-t pt-4 sm:flex-row">
            <Button type="submit" :disabled="form.processing">
                <Spinner v-if="form.processing" />
                <Save v-else aria-hidden="true" />
                Enregistrer les corrections
            </Button>
            <Button as-child variant="outline">
                <Link :href="index()">Annuler</Link>
            </Button>
        </div>
    </form>
</template>
