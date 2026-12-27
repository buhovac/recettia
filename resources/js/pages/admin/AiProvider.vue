<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AiProviderController from '@/actions/App/Http/Controllers/Admin/AiProviderController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { aiProvider, aiUsage } from '@/routes/admin';

type Mode = 'real' | 'fake';

type Option = { value: string; label: string };

type ScenarioOption = Option & { description: string };

const props = defineProps<{
    mode: Mode;
    scenario: string;
    /** False while the value still comes from AI_PROVIDER in the server config. */
    stored: boolean;
    modes: Option[];
    scenarios: ScenarioOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Fournisseur IA',
                href: aiProvider(),
            },
        ],
    },
});

const form = useForm({
    mode: props.mode,
    scenario: props.scenario,
});

const simulated = computed(() => form.mode === 'fake');

const currentScenario = computed(() =>
    props.scenarios.find((option) => option.value === props.scenario),
);

const selectedDescription = computed(
    () =>
        props.scenarios.find((option) => option.value === form.scenario)
            ?.description ?? '',
);

const submit = () => {
    form.submit(AiProviderController.update(), { preserveScroll: true });
};
</script>

<template>
    <Head title="Fournisseur IA" />

    <div class="flex max-w-3xl min-w-0 flex-col gap-6 p-4">
        <Heading
            title="Fournisseur IA"
            description="Choisissez si l'analyse de recette et l'analyse de facture appellent le vrai modèle ou un fournisseur simulé, pour montrer chaque erreur sans dépenser de crédit."
        />

        <Card>
            <CardHeader>
                <CardTitle>Réglage actuel</CardTitle>
                <CardDescription>
                    {{
                        stored
                            ? 'Enregistré par un administrateur.'
                            : 'Valeur par défaut du serveur (AI_PROVIDER), aucun choix enregistré.'
                    }}
                </CardDescription>
            </CardHeader>
            <CardContent class="flex flex-wrap items-center gap-2 text-sm">
                <span>Mode&nbsp;:</span>
                <Badge :variant="mode === 'fake' ? 'outline' : 'secondary'">
                    {{ mode === 'fake' ? 'Simulé' : 'Réel' }}
                </Badge>
                <template v-if="mode === 'fake'">
                    <span>Scénario&nbsp;:</span>
                    <Badge variant="outline">{{
                        currentScenario?.label
                    }}</Badge>
                </template>
            </CardContent>
        </Card>

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-medium">Mode</legend>
                <label
                    v-for="option in modes"
                    :key="option.value"
                    class="flex items-center gap-2 text-sm"
                >
                    <input
                        v-model="form.mode"
                        type="radio"
                        name="mode"
                        :value="option.value"
                        class="size-4 accent-primary"
                    />
                    {{ option.label }}
                    <span class="text-muted-foreground">
                        {{
                            option.value === 'fake'
                                ? '(aucun appel au modèle, aucun coût)'
                                : '(appel au modèle via OpenRouter)'
                        }}
                    </span>
                </label>
                <InputError :message="form.errors.mode" />
            </fieldset>

            <div class="flex flex-col gap-2">
                <Label for="scenario">Scénario simulé</Label>
                <select
                    id="scenario"
                    v-model="form.scenario"
                    name="scenario"
                    :disabled="!simulated"
                    aria-describedby="scenario-description"
                    class="h-9 w-full rounded-md border border-input bg-transparent px-3 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30"
                >
                    <option
                        v-for="option in scenarios"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
                <p
                    id="scenario-description"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        simulated
                            ? selectedDescription
                            : 'Disponible seulement en mode simulé.'
                    }}
                </p>
                <InputError :message="form.errors.scenario" />
            </div>

            <p
                class="rounded-md border p-3 text-sm text-muted-foreground"
                role="note"
            >
                En mode simulé, chaque analyse est enregistrée dans le journal
                comme appel simulé, avec un coût et des jetons à zéro. Elle ne
                consomme pas le quota de l'utilisateur et ne compte pas dans le
                budget. Les utilisateurs voient la mention «&nbsp;Mode
                démonstration&nbsp;» sur l'écran d'analyse.
            </p>

            <div class="flex flex-wrap items-center gap-4">
                <Button type="submit" :disabled="form.processing">
                    <Spinner v-if="form.processing" />
                    Enregistrer
                </Button>
                <Link
                    :href="aiUsage()"
                    class="text-sm underline underline-offset-4"
                >
                    Voir les coûts IA
                </Link>
            </div>
        </form>
    </div>
</template>
