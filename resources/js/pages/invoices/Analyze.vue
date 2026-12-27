<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ExternalLink, FileText, Save, TriangleAlert, X } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InvoiceAnalysisController from '@/actions/App/Http/Controllers/InvoiceAnalysisController';
import AiDemoNotice from '@/components/AiDemoNotice.vue';
import AlertError from '@/components/AlertError.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { analyze } from '@/routes/invoices';
import { index as prices } from '@/routes/prices';

type Unit = 'g' | 'kg' | 'ml' | 'cl' | 'l' | 'piece';

/** How the invoice reached the server: the text the chef pasted, or a file. */
type Source = 'text' | 'file';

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
        source: Source;
    } | null;
    /** Produced by the simulated provider, without any model call. */
    simulated: boolean;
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

/**
 * A line as the chef sees it: editable, and ticked by default. The code cannot
 * check a price read on a file, so the notice above the table asks the chef to.
 */
type EditableLine = InvoiceLine & { selected: boolean };

/** One entry of the chef's price list: the price is for one pack. */
type PriceListItem = {
    name: string;
    price: string;
    purchase_quantity: string;
    unit: Unit;
};

/** The document the lines were read from, shown beside them. */
type ReadDocument = {
    url: string;
    name: string;
    kind: 'image' | 'pdf';
};

const LOW_QUOTA = 2;

// What the server accepts too: it reads the content of the file, not its name.
const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'application/pdf'];
const ACCEPTED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'pdf'];
const FILE_ACCEPT = '.jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf';

// The same wording as the server, so the chef reads one message whoever finds the problem.
const UNSUPPORTED_MESSAGE =
    'Format non pris en charge : envoyez un fichier JPG, PNG ou PDF.';
const NO_FILE_MESSAGE = 'Choisissez un fichier à envoyer.';

const units: { value: Unit; label: string }[] = [
    { value: 'g', label: 'g' },
    { value: 'kg', label: 'kg' },
    { value: 'ml', label: 'ml' },
    { value: 'cl', label: 'cl' },
    { value: 'l', label: 'l' },
    { value: 'piece', label: 'pièce(s)' },
];

const modes: { value: Source; label: string }[] = [
    { value: 'text', label: 'Coller le texte' },
    { value: 'file', label: 'Envoyer un fichier' },
];

const props = defineProps<{
    analysis: Analysis | null;
    maxLength: number;
    /** Biggest file in kilobytes: 5 MB, or less when PHP accepts less. */
    maxFileKb: number;
    quota: Quota;
    /** The chef's own prices, oldest first: for a name used twice, the last wins. */
    priceList: PriceListItem[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Liste des prix',
                href: prices(),
            },
            {
                title: 'Ajouter des prix',
                href: analyze(),
            },
        ],
    },
});

const mode = ref<Source>('text');

const form = useForm({
    invoice_text: '',
    invoice_file: null as File | null,
});

// Only the field of the chosen mode goes to the server: it refuses both at once.
form.transform((data) =>
    mode.value === 'file'
        ? { invoice_file: data.invoice_file }
        : { invoice_text: data.invoice_text },
);

watch(mode, () => form.clearErrors());

const fileInput = ref<HTMLInputElement | null>(null);

// The file sent with the last request: the document the lines come from, even
// if the chef picks another file before the answer arrives.
let submittedFile: File | null = null;

const isPdf = (file: File): boolean =>
    file.type === 'application/pdf' ||
    (file.type === '' && file.name.toLowerCase().endsWith('.pdf'));

const maxFileLabel = computed(() => {
    // Rounded down to one decimal, like the server.
    const tenths = Math.floor((props.maxFileKb * 10) / 1024);

    return (tenths / 10).toLocaleString('fr-FR', { maximumFractionDigits: 1 });
});

const formatSize = (bytes: number): string =>
    bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} Ko`
        : `${(bytes / (1024 * 1024)).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} Mo`;

/** Same checks as the server, before the file leaves the browser. Null when fine. */
const fileProblem = (file: File): string | null => {
    const extension = file.name.split('.').pop()?.toLowerCase() ?? '';
    const typeIsKnown =
        ACCEPTED_TYPES.includes(file.type) ||
        (file.type === '' && ACCEPTED_EXTENSIONS.includes(extension));

    if (!typeIsKnown) {
        return UNSUPPORTED_MESSAGE;
    }

    if (file.size > props.maxFileKb * 1024) {
        return `Le fichier est trop gros : ${maxFileLabel.value} Mo au maximum.`;
    }

    return null;
};

const clearFileInput = () => {
    if (fileInput.value) {
        fileInput.value.value = '';
    }
};

const onFileChange = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;

    form.clearErrors('invoice_file');
    form.invoice_file = null;

    if (file === null) {
        return;
    }

    const problem = fileProblem(file);

    if (problem !== null) {
        form.setError('invoice_file', problem);
        clearFileInput();

        return;
    }

    form.invoice_file = file;
};

const removeFile = () => {
    form.invoice_file = null;
    form.clearErrors('invoice_file');
    clearFileInput();
    fileInput.value?.focus();
};

// The document beside the lines is shown from the browser's own copy of the
// file: nothing more is sent. The address is freed as soon as it is replaced
// and when the page is left, so the file does not stay in memory.
const readDocument = ref<ReadDocument | null>(null);

const showReadDocument = (file: File | null) => {
    if (readDocument.value) {
        URL.revokeObjectURL(readDocument.value.url);
    }

    readDocument.value =
        file === null
            ? null
            : {
                  url: URL.createObjectURL(file),
                  name: file.name,
                  kind: isPdf(file) ? 'pdf' : 'image',
              };
};

onBeforeUnmount(() => showReadDocument(null));

// The prices are shown with a comma, the way a French invoice writes them.
const toDisplay = (value: string): string => value.replace('.', ',');

// The same rule as the server (SaveInvoicePrices): lower case, runs of spaces
// reduced to one, trimmed. Accents count. The hint below is only a hint: the
// server decides which ingredient a line updates.
const nameKey = (name: string): string =>
    name.replace(/\s+/g, ' ').trim().toLowerCase();

const priceByName = computed(
    () => new Map(props.priceList.map((item) => [nameKey(item.name), item])),
);

const unitLabel = (unit: Unit): string =>
    units.find((candidate) => candidate.value === unit)?.label ?? unit;

// Looked up with the name as it stands now, so it follows what the chef types:
// a name changed to one of the list gains the hint, and loses it when changed
// to a name the list does not know.
const updateHint = (line: EditableLine): string | null => {
    const known = priceByName.value.get(nameKey(line.name));

    if (known === undefined) {
        return null;
    }

    return `mise à jour, ancien prix ${toDisplay(known.price)} € pour ${toDisplay(known.purchase_quantity)} ${unitLabel(known.unit)}`;
};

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

// Where the lines on screen come from, which may differ from the chosen mode.
const resultSource = ref<Source>('text');

// Stays with the lines on screen, even once an admin is back to the real mode.
const resultSimulated = ref(false);

// Each new analysis replaces the table, even one identical to the last: it
// is applied when the request succeeds, not when the props change (Inertia
// keeps the props it already has when the answer is the same, and the chef
// would keep the old document beside the new lines). A save that works leaves
// this page for the price list; a refused one comes back here with no
// analysis, and the table stays as the chef left it.
const applyAnalysis = (analysis: Analysis | null) => {
    if (analysis === null) {
        return;
    }

    const invoice = analysis.invoice;
    const source = invoice?.source ?? 'text';

    saveForm.clearErrors();
    saveForm.supplier = invoice?.supplier ?? '';
    saveForm.invoice_date = invoice?.invoice_date ?? '';
    saveForm.lines = (invoice?.lines ?? []).map((line) => ({
        ...line,
        pack_quantity: toDisplay(line.pack_quantity),
        unit_price: toDisplay(line.unit_price),
        // Every line starts ticked, the chef unticks what to skip. The code
        // cannot confirm a price read on a file, so the notice above the table
        // asks to compare each line with the document (Anyssa's choice).
        selected: true,
    }));
    warnings.value = invoice?.warnings ?? [];
    resultSource.value = source;
    resultSimulated.value = analysis.simulated;
    showReadDocument(
        invoice !== null && source === 'file' ? submittedFile : null,
    );
};

// A page shown with an analysis already in it (the redirect of a request made
// before this page was mounted).
applyAnalysis(props.analysis);

const submit = () => {
    if (mode.value === 'file') {
        if (form.invoice_file === null) {
            form.setError('invoice_file', NO_FILE_MESSAGE);
            fileInput.value?.focus();

            return;
        }

        submittedFile = form.invoice_file;
    }

    form.submit(InvoiceAnalysisController.store(), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: (page) =>
            applyAnalysis(
                (page.props as { analysis?: Analysis | null }).analysis ?? null,
            ),
    });
};

const selectedCount = computed(
    () => saveForm.lines.filter((line) => line.selected).length,
);

const resultIsFile = computed(
    () => resultSource.value === 'file' && saveForm.lines.length > 0,
);

// Below lg the document sits in a block the chef can fold; from lg it is a
// column of its own, always open.
const isLarge = useMediaQuery('(min-width: 1024px)');
const documentOpen = ref(true);

const onDocumentToggle = (event: Event) => {
    if (!isLarge.value) {
        documentOpen.value = (event.target as HTMLDetailsElement).open;
    }
};

const savePrices = () => {
    // Saved: the server sends the chef to the price list, so this page and the
    // text or file in it are dropped with it. Refused (validation errors): the
    // chef stays here, with the lines and the scroll position as they were.
    saveForm.submit(InvoiceAnalysisController.storePrices(), {
        preserveScroll: 'errors',
        preserveState: 'errors',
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

const noticeClass =
    'flex items-start gap-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100';

const fileInputClass =
    'block w-full cursor-pointer rounded-md border border-input bg-transparent text-base shadow-xs outline-none file:mr-3 file:h-9 file:cursor-pointer file:border-0 file:border-r file:border-input file:bg-secondary file:px-3 file:text-sm file:font-medium file:text-secondary-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 md:text-sm';
</script>

<template>
    <Head title="Ajouter des prix" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-col gap-6 md:max-w-3xl">
            <Heading
                title="Ajouter des prix"
                description="Collez le texte d'une facture ou la liste de prix de votre fournisseur, ou envoyez-en la photo ou le PDF. L'IA en extrait les lignes d'achat ; vous relisez, corrigez, puis enregistrez les prix dans votre liste."
            />

            <form class="flex flex-col gap-3" @submit.prevent="submit">
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-2 text-sm leading-none font-medium">
                        Source de la facture
                    </legend>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label
                            v-for="option in modes"
                            :key="option.value"
                            :for="`source-${option.value}`"
                            class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border border-input px-3 py-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-accent has-[:focus-visible]:ring-[3px] has-[:focus-visible]:ring-ring/50"
                        >
                            <input
                                :id="`source-${option.value}`"
                                v-model="mode"
                                type="radio"
                                name="invoice_source"
                                :value="option.value"
                                class="size-4 accent-primary"
                            />
                            {{ option.label }}
                        </label>
                    </div>
                </fieldset>

                <div
                    v-if="mode === 'text'"
                    id="privacy-notice"
                    role="note"
                    :class="noticeClass"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <p>
                        Collez seulement les lignes de produits. Retirez votre
                        nom, votre adresse et vos numéros (client, TVA, compte
                        bancaire) avant d'envoyer : le texte est envoyé à un
                        service d'IA (OpenRouter, États-Unis).
                    </p>
                </div>
                <div
                    v-else
                    id="privacy-notice"
                    role="note"
                    :class="noticeClass"
                >
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <p>
                        Le document entier est envoyé à un service d'IA
                        (OpenRouter, États-Unis), pas seulement les lignes de
                        produits. Retirez votre nom, votre adresse et vos
                        numéros (client, TVA, compte bancaire) avant de le
                        photographier ou de l'exporter. Le fichier n'est pas
                        conservé par recettIA.
                    </p>
                </div>

                <template v-if="mode === 'text'">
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
                        L'IA lit la facture, le code vérifie que chaque prix
                        figure dans le texte collé, vous relisez avant
                        d'enregistrer.
                    </p>
                    <div
                        class="flex items-center justify-between text-xs text-muted-foreground"
                    >
                        <InputError :message="form.errors.invoice_text" />
                        <span class="ml-auto"
                            >{{ form.invoice_text.length }} /
                            {{ maxLength }}</span
                        >
                    </div>
                </template>

                <template v-else>
                    <Label for="invoice_file">Photo ou PDF de la facture</Label>
                    <input
                        id="invoice_file"
                        ref="fileInput"
                        type="file"
                        name="invoice_file"
                        :accept="FILE_ACCEPT"
                        :aria-invalid="!!form.errors.invoice_file"
                        aria-describedby="privacy-notice how-it-works invoice-file-help"
                        :class="fileInputClass"
                        @change="onFileChange"
                    />
                    <p
                        id="invoice-file-help"
                        class="text-sm text-muted-foreground"
                    >
                        JPG, PNG ou PDF, {{ maxFileLabel }} Mo au maximum. Un
                        seul fichier à la fois.
                    </p>
                    <div
                        v-if="form.invoice_file"
                        role="status"
                        class="flex items-center justify-between gap-2 rounded-md border p-2 text-sm"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <FileText
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{
                                form.invoice_file.name
                            }}</span>
                            <span class="shrink-0 text-muted-foreground">{{
                                formatSize(form.invoice_file.size)
                            }}</span>
                        </span>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removeFile"
                        >
                            <X aria-hidden="true" />
                            Retirer le fichier
                        </Button>
                    </div>
                    <InputError :message="form.errors.invoice_file" />
                    <p id="how-it-works" class="text-sm text-muted-foreground">
                        L'IA lit le document. Le code ne peut pas vérifier un
                        prix dans une image ou un PDF : vous comparez chaque
                        ligne avec le document avant d'enregistrer.
                    </p>
                </template>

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
                        Vous avez atteint votre quota mensuel d'analyses : le
                        bouton « Lire la facture » est désactivé. Votre quota se
                        renouvelle le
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
                    {{
                        form.processing
                            ? 'Lecture en cours…'
                            : 'Lire la facture'
                    }}
                </Button>
            </form>

            <p
                v-if="form.processing"
                role="status"
                class="text-sm text-muted-foreground"
            >
                L'IA lit la facture, cela peut prendre quelques secondes.
            </p>

            <AiDemoNotice subject="prix" :simulated="resultSimulated" />

            <AlertError
                v-if="analysis?.error"
                :errors="[analysis.error]"
                title="La lecture n'a pas abouti."
            />

            <p
                v-if="
                    !form.processing &&
                    !analysis?.error &&
                    !saveForm.lines.length
                "
                class="text-sm text-muted-foreground"
            >
                Aucune facture lue pour l'instant.
                {{
                    mode === 'file'
                        ? 'Choisissez un fichier ci-dessus, puis cliquez sur « Lire la facture ».'
                        : 'Collez le texte ci-dessus, puis cliquez sur « Lire la facture ».'
                }}
            </p>
        </div>

        <!-- Lines read from a file get a second column: the document, to compare with. -->
        <div
            v-if="saveForm.lines.length"
            class="flex flex-col gap-4"
            :class="
                resultIsFile
                    ? 'lg:grid lg:max-w-6xl lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:items-start lg:gap-8'
                    : 'md:max-w-3xl'
            "
        >
            <aside
                v-if="resultIsFile"
                aria-label="Document lu"
                class="lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:overflow-auto"
            >
                <details
                    class="rounded-md border"
                    :open="isLarge || documentOpen"
                    @toggle="onDocumentToggle"
                >
                    <summary
                        class="cursor-pointer p-3 text-sm font-medium lg:hidden"
                    >
                        Document envoyé : à comparer avec les lignes
                    </summary>
                    <div class="flex flex-col gap-3 p-3">
                        <template v-if="readDocument">
                            <p
                                class="text-sm break-words text-muted-foreground"
                            >
                                {{ readDocument.name }}
                            </p>
                            <img
                                v-if="readDocument.kind === 'image'"
                                :src="readDocument.url"
                                alt="Photo de la facture envoyée, à comparer avec les lignes lues"
                                class="max-h-[70vh] w-full rounded-md border object-contain"
                            />
                            <object
                                v-else
                                :data="readDocument.url"
                                type="application/pdf"
                                aria-label="PDF de la facture envoyée, à comparer avec les lignes lues"
                                class="hidden h-[75vh] w-full rounded-md border lg:block"
                            >
                                Ce navigateur n'affiche pas le PDF ici :
                                ouvrez-le avec le lien ci-dessous.
                            </object>
                            <a
                                :href="readDocument.url"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1.5 self-start text-sm font-medium underline underline-offset-4"
                            >
                                {{
                                    readDocument.kind === 'pdf'
                                        ? 'Ouvrir le PDF dans un nouvel onglet'
                                        : "Ouvrir l'image en grand dans un nouvel onglet"
                                }}
                                <ExternalLink
                                    class="size-4"
                                    aria-hidden="true"
                                />
                            </a>
                        </template>
                        <p v-else class="text-sm text-muted-foreground">
                            Le document n'est plus affiché. Envoyez-le de
                            nouveau pour le comparer avec les lignes.
                        </p>
                    </div>
                </details>
            </aside>

            <!-- Minimal machine-readable marker: this block is model output. -->
            <form
                class="flex flex-col gap-4"
                data-ai-generated="true"
                @submit.prevent="savePrices"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-lg font-semibold">Lignes lues</h3>
                    <Badge variant="secondary">Généré par IA</Badge>
                </div>

                <div v-if="resultIsFile" role="note" :class="noticeClass">
                    <TriangleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <p>
                        Ces lignes viennent d'un fichier : le code ne peut pas
                        vérifier les prix dans une image ou un PDF. Comparez
                        chaque ligne avec le document et corrigez ce qui est
                        faux : toutes les lignes sont cochées, décochez celles à
                        ignorer.
                    </p>
                </div>

                <p class="text-sm text-muted-foreground">
                    <template v-if="resultIsFile">
                        Le prix est celui d'un paquet entier. Corrigez ce qui
                        est faux, décochez les lignes à ignorer. Rien n'est
                        enregistré tant que vous ne cliquez pas : le fichier
                        n'est pas conservé, seuls les prix cochés entrent dans
                        votre liste.
                    </template>
                    <template v-else>
                        Le prix est celui d'un paquet entier. Corrigez ce qui
                        est faux, décochez les lignes à ignorer. Rien n'est
                        enregistré tant que vous ne cliquez pas : le texte de la
                        facture n'est pas conservé, seuls les prix cochés
                        entrent dans votre liste.
                    </template>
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
                                ><span
                                    >Enregistrer ce prix<span
                                        v-if="updateHint(line)"
                                        class="font-normal text-muted-foreground"
                                    >
                                        ({{ updateHint(line) }})</span
                                    ></span
                                ></Label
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
                                    :aria-invalid="
                                        !!lineError(index, 'unit_price')
                                    "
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
                            <span class="sr-only">{{
                                resultIsFile
                                    ? "Ligne lue par l'IA : "
                                    : 'Ligne de la facture : '
                            }}</span>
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
    </div>
</template>
