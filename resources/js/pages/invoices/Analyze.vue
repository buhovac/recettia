<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Save, TriangleAlert } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InvoiceAnalysisController from '@/actions/App/Http/Controllers/InvoiceAnalysisController';
import AlertError from '@/components/AlertError.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { analyze } from '@/routes/invoices';

type Unit = 'g' | 'kg' | 'ml' | 'cl' | 'l' | 'piece';

type InvoiceLine = {
    name: string;
    pack_quantity: string;
    unit: Unit;
    unit_price: string;
    raw_text: string;
};

type Analysis = {
    outcome: string;
    error: string | null;
    invoice: {
        supplier: string | null;
        invoice_date: string | null;
        lines: InvoiceLine[];
        warnings: string[];
    } | null;
};

type Quota = {
    unlimited: boolean;
    limit: number | null;
    used: number;
    remaining: number | null;
    /** ISO date, first day of next month at 00:00 UTC. */
    resets_at: string;
    /** Same date in French, formatted in UTC by the server. */
    resets_on: string;
};

/** A line as the chef sees it: editable, and ticked by default. */
type EditableLine = InvoiceLine & { selected: boolean };

const LOW_QUOTA = 2;

const units: { value: Unit; label: string }[] = [
    { value: 'g', label: 'g' },
    { value: 'kg', label: 'kg' },
    { value: 'ml', label: 'ml' },
    { value: 'cl', label: 'cl' },
    { value: 'l', label: 'l' },
    { value: 'piece', label: 'pièce(s)' },
];

const props = defineProps<{
    analysis: Analysis | null;
    maxLength: number;
    quota: Quota;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Lire une facture',
                href: analyze(),
            },
        ],
    },
});

const form = useForm({
    invoice_text: '',
});

const submit = () => {
    form.submit(InvoiceAnalysisController.store(), {
        preserveScroll: true,
        preserveState: true,
    });
};

// The prices are shown with a comma, the way a French invoice writes them.
const toDisplay = (value: string): string => value.replace('.', ',');

// What the chef typed goes back to the server as a plain decimal text.
const toDecimal = (value: string): string =>
    value.replace(/\s/g, '').replace(',', '.');

// The server's "today" is UTC: the date picker must agree with it.
const today = new Date().toISOString().slice(0, 10);

const saveForm = useForm({
    supplier: '',
    invoice_date: '',
    lines: [] as EditableLine[],
});

// Only the ticked lines are sent, and not the exact line text: the server
// needs the corrected values, nothing else.
saveForm.transform((data) => ({
    supplier: data.supplier.trim() || null,
    invoice_date: data.invoice_date || null,
    lines: data.lines
        .filter((line) => line.selected)
        .map((line) => ({
            name: line.name,
            pack_quantity: toDecimal(line.pack_quantity),
            unit: line.unit,
            unit_price: toDecimal(line.unit_price),
        })),
}));

const warnings = ref<string[]>([]);

// Each new analysis replaces the table. After saving, the server redirects
// with no analysis: the table stays as the chef left it.
watch(
    () => props.analysis,
    (analysis) => {
        if (analysis === null) {
            return;
        }

        const invoice = analysis.invoice;

        saveForm.clearErrors();
        saveForm.supplier = invoice?.supplier ?? '';
        saveForm.invoice_date = invoice?.invoice_date ?? '';
        saveForm.lines = (invoice?.lines ?? []).map((line) => ({
            ...line,
            pack_quantity: toDisplay(line.pack_quantity),
            unit_price: toDisplay(line.unit_price),
            selected: true,
        }));
        warnings.value = invoice?.warnings ?? [];
    },
    { immediate: true },
);

const selectedCount = computed(
    () => saveForm.lines.filter((line) => line.selected).length,
);

const savePrices = () => {
    saveForm.submit(InvoiceAnalysisController.storePrices(), {
        preserveScroll: true,
        preserveState: true,
        // The text is no longer needed once the prices are in the list.
        onSuccess: () => {
            // reset() would go back to the text sent last: clear it by hand.
            form.invoice_text = '';
        },
    });
};

const toggleLine = (
    line: EditableLine,
    selected: boolean | 'indeterminate',
) => {
    line.selected = selected === true;
    // Error keys count the ticked lines only: they are stale once that changes.
    saveForm.clearErrors();
};

// The server numbers errors among the lines it received, i.e. the ticked ones.
const lineError = (index: number, field: string): string | undefined => {
    if (!saveForm.lines[index]?.selected) {
        return undefined;
    }

    const position = saveForm.lines
        .slice(0, index)
        .filter((line) => line.selected).length;
    const errors = saveForm.errors as Record<string, string | undefined>;

    return errors[`lines.${position}.${field}`];
};

const rowErrors = (index: number): string[] =>
    ['pack_quantity', 'unit', 'unit_price']
        .map((field) => lineError(index, field))
        .filter((message): message is string => !!message);

const quotaExhausted = computed(() => props.quota.remaining === 0);

const quotaLow = computed(
    () => props.quota.remaining !== null && props.quota.remaining <= LOW_QUOTA,
);

const remainingText = computed(() => {
    const remaining = props.quota.remaining ?? 0;

    return remaining === 1
        ? '1 analyse restante ce mois-ci'
        : `${remaining} analyses restantes ce mois-ci`;
});

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm [&>option]:bg-background [&>option]:text-foreground';
</script>

<template>
    <Head title="Lire une facture" />

    <div class="flex flex-col gap-6 p-4 md:max-w-3xl">
        <Heading
            title="Lire une facture"
            description="Collez le texte d'une facture ou d'une mercuriale de votre fournisseur. L'IA en extrait les lignes d'achat ; vous relisez, corrigez, puis enregistrez les prix dans votre liste."
        />

        <form class="flex flex-col gap-3" @submit.prevent="submit">
            <div
                id="privacy-notice"
                role="note"
                class="flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
            >
                <TriangleAlert
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <p>
                    Collez seulement les lignes de produits. Retirez votre nom,
                    votre adresse et vos numéros (client, TVA, compte bancaire)
                    avant d'envoyer : le texte est envoyé à un service d'IA
                    (OpenRouter, États-Unis).
                </p>
            </div>
            <Label for="invoice_text">Texte de la facture</Label>
            <textarea
                id="invoice_text"
                v-model="form.invoice_text"
                name="invoice_text"
                rows="8"
                :maxlength="maxLength"
                aria-describedby="privacy-notice how-it-works"
                required
                placeholder="Beurre doux 250 g   2,19 €&#10;Farine T55 sac 1 kg   1,05 €…"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm"
            />
            <p id="how-it-works" class="text-sm text-muted-foreground">
                L'IA lit la facture, le code vérifie que chaque prix figure dans
                le texte collé, vous relisez avant d'enregistrer.
            </p>
            <div
                class="flex items-center justify-between text-xs text-muted-foreground"
            >
                <InputError :message="form.errors.invoice_text" />
                <span class="ml-auto"
                    >{{ form.invoice_text.length }} / {{ maxLength }}</span
                >
            </div>
            <p
                id="quota-status"
                role="status"
                class="flex items-start gap-2 text-sm"
                :class="
                    quotaLow
                        ? 'font-medium text-foreground'
                        : 'text-muted-foreground'
                "
            >
                <TriangleAlert
                    v-if="quotaLow"
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span v-if="quota.unlimited"
                    >Quota illimité (administrateur)</span
                >
                <span v-else-if="quotaExhausted">
                    Vous avez atteint votre quota mensuel d'analyses : le bouton
                    « Lire la facture » est désactivé. Votre quota se renouvelle
                    le
                    <time :datetime="quota.resets_at">{{
                        quota.resets_on
                    }}</time
                    >.
                </span>
                <span v-else>
                    <template v-if="quotaLow">Attention : </template
                    >{{ remainingText
                    }}<span class="sr-only"> sur {{ quota.limit }}</span
                    >. Votre quota se renouvelle le
                    <time :datetime="quota.resets_at">{{
                        quota.resets_on
                    }}</time
                    >.
                </span>
            </p>
            <Button
                type="submit"
                class="w-full sm:w-auto sm:self-start"
                :disabled="form.processing || quotaExhausted"
                aria-describedby="quota-status"
            >
                <Spinner v-if="form.processing" />
                {{ form.processing ? 'Lecture en cours…' : 'Lire la facture' }}
            </Button>
        </form>

        <p
            v-if="form.processing"
            role="status"
            class="text-sm text-muted-foreground"
        >
            L'IA lit la facture, cela peut prendre quelques secondes.
        </p>

        <AlertError
            v-if="analysis?.error"
            :errors="[analysis.error]"
            title="La lecture n'a pas abouti."
        />

        <p
            v-if="
                !form.processing && !analysis?.error && !saveForm.lines.length
            "
            class="text-sm text-muted-foreground"
        >
            Aucune facture lue pour l'instant. Collez le texte ci-dessus, puis
            cliquez sur « Lire la facture ».
        </p>

        <!-- Minimal machine-readable marker: this block is model output. -->
        <form
            v-if="saveForm.lines.length"
            class="flex flex-col gap-4"
            data-ai-generated="true"
            @submit.prevent="savePrices"
        >
            <h3 class="text-lg font-semibold">Lignes lues</h3>
            <p class="text-sm text-muted-foreground">
                Le prix est celui d'un paquet entier. Corrigez ce qui est faux,
                décochez les lignes à ignorer. Rien n'est enregistré tant que
                vous ne cliquez pas : le texte de la facture n'est pas conservé,
                seuls les prix cochés entrent dans votre liste.
            </p>

            <ul
                v-if="warnings.length"
                class="list-inside list-disc rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
            >
                <li v-for="(warning, index) in warnings" :key="index">
                    {{ warning }}
                </li>
            </ul>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="flex flex-col gap-1.5">
                    <Label for="supplier">Fournisseur</Label>
                    <Input
                        id="supplier"
                        v-model="saveForm.supplier"
                        maxlength="255"
                        autocomplete="off"
                    />
                    <InputError :message="saveForm.errors.supplier" />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="invoice_date">Date de la facture</Label>
                    <Input
                        id="invoice_date"
                        v-model="saveForm.invoice_date"
                        type="date"
                        :max="today"
                    />
                    <InputError :message="saveForm.errors.invoice_date" />
                </div>
            </div>

            <ul class="flex flex-col gap-3">
                <li
                    v-for="(line, index) in saveForm.lines"
                    :key="index"
                    class="flex flex-col gap-3 rounded-md border p-3"
                    :class="{ 'opacity-60': !line.selected }"
                >
                    <div class="flex items-center gap-2">
                        <Checkbox
                            :id="`line-${index}-selected`"
                            :model-value="line.selected"
                            @update:model-value="
                                (value) => toggleLine(line, value)
                            "
                        />
                        <Label
                            :for="`line-${index}-selected`"
                            class="font-medium"
                            >Enregistrer ce prix</Label
                        >
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <Label :for="`line-${index}-name`">Produit</Label>
                        <Input
                            :id="`line-${index}-name`"
                            v-model="line.name"
                            maxlength="255"
                            autocomplete="off"
                            :aria-invalid="!!lineError(index, 'name')"
                        />
                        <InputError :message="lineError(index, 'name')" />
                    </div>

                    <div class="grid grid-cols-3 items-end gap-2 sm:gap-3">
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`line-${index}-pack`"
                                >Taille du paquet</Label
                            >
                            <Input
                                :id="`line-${index}-pack`"
                                v-model="line.pack_quantity"
                                inputmode="decimal"
                                autocomplete="off"
                                :aria-invalid="
                                    !!lineError(index, 'pack_quantity')
                                "
                            />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label :for="`line-${index}-unit`">Unité</Label>
                            <select
                                :id="`line-${index}-unit`"
                                v-model="line.unit"
                                :class="selectClass"
                                :aria-invalid="!!lineError(index, 'unit')"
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
                            <Label :for="`line-${index}-price`"
                                >Prix du paquet (€)</Label
                            >
                            <Input
                                :id="`line-${index}-price`"
                                v-model="line.unit_price"
                                inputmode="decimal"
                                autocomplete="off"
                                :aria-invalid="!!lineError(index, 'unit_price')"
                            />
                        </div>
                    </div>

                    <!-- Errors sit under the row, so they never push a field out of line. -->
                    <div
                        v-if="rowErrors(index).length"
                        class="flex flex-col gap-1"
                    >
                        <InputError
                            v-for="message in rowErrors(index)"
                            :key="message"
                            :message="message"
                        />
                    </div>

                    <p class="text-xs break-words text-muted-foreground">
                        <span class="sr-only">Ligne de la facture : </span>
                        <code class="font-mono whitespace-pre-wrap">{{
                            line.raw_text
                        }}</code>
                    </p>
                </li>
            </ul>

            <InputError :message="saveForm.errors.lines" />

            <div class="flex flex-col gap-2 border-t pt-4">
                <p class="text-sm text-muted-foreground" role="status">
                    {{ selectedCount }} ligne{{
                        selectedCount > 1 ? 's' : ''
                    }}
                    cochée{{ selectedCount > 1 ? 's' : '' }} sur
                    {{ saveForm.lines.length }}.
                </p>
                <Button
                    type="submit"
                    class="w-full sm:w-auto sm:self-start"
                    :disabled="saveForm.processing || selectedCount === 0"
                >
                    <Spinner v-if="saveForm.processing" />
                    <Save v-else aria-hidden="true" />
                    Enregistrer les prix cochés
                </Button>
            </div>
        </form>
    </div>
</template>
