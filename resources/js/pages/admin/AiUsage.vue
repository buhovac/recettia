<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import BudgetCard from '@/components/admin/BudgetCard.vue';
import DailyCostChart from '@/components/admin/DailyCostChart.vue';
import SimulatedCallsCard from '@/components/admin/SimulatedCallsCard.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    formatDateTime,
    formatInteger,
    formatPercent,
    formatSeconds,
    formatUnitUsd,
    formatUsd,
} from '@/lib/format';
import { aiUsage } from '@/routes/admin';
import type {
    AiUsageBudget,
    AiUsageCall,
    AiUsageDay,
    AiUsageFeature,
    AiUsageModel,
    AiUsageOutcome,
    AiUsagePeriod,
    AiUsageSimulated,
    AiUsageTotals,
    AiUsageUser,
} from '@/types/aiUsage';

const props = defineProps<{
    period: AiUsagePeriod;
    totals: AiUsageTotals;
    budget: AiUsageBudget;
    daily: AiUsageDay[];
    by_outcome: AiUsageOutcome[];
    by_model: AiUsageModel[];
    by_feature: AiUsageFeature[];
    top_users: AiUsageUser[];
    recent: AiUsageCall[];
    simulated: AiUsageSimulated;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Coûts IA',
                href: aiUsage(),
            },
        ],
    },
});

const periods: { value: AiUsagePeriod; label: string }[] = [
    { value: '7d', label: '7 jours' },
    { value: '30d', label: '30 jours' },
    { value: 'all', label: 'Tout' },
];

const formatQuota = (quota: AiUsageUser['quota']): string => {
    if (quota === null) {
        return '—';
    }

    return quota.limit === null
        ? `${formatInteger(quota.used)} / illimité`
        : `${formatInteger(quota.used)} / ${formatInteger(quota.limit)}`;
};

const kpis = computed(() => [
    { label: 'Coût total', value: formatUsd(props.totals.cost_usd) },
    { label: 'Appels', value: formatInteger(props.totals.calls) },
    {
        label: 'Taux de réussite',
        value: formatPercent(props.totals.success_rate),
    },
    {
        label: 'Coût moyen par appel réussi',
        value: formatUsd(props.totals.avg_cost_per_success_usd),
    },
    {
        label: 'Durée moyenne',
        value: formatSeconds(props.totals.avg_duration_ms),
    },
    {
        label: 'Jetons en entrée',
        value: formatInteger(props.totals.tokens_in),
    },
    {
        label: 'Jetons en sortie',
        value: formatInteger(props.totals.tokens_out),
    },
]);
</script>

<template>
    <Head title="Coûts IA" />

    <div class="flex min-w-0 flex-col gap-6 p-4">
        <Heading
            title="Coûts IA"
            description="Ce que coûtent les appels au modèle, d'après le journal des appels. Les jours sont comptés en UTC."
        />

        <nav aria-label="Période" class="flex flex-wrap gap-2">
            <Button
                v-for="option in periods"
                :key="option.value"
                as-child
                size="sm"
                :variant="option.value === period ? 'default' : 'outline'"
            >
                <Link
                    :href="aiUsage({ query: { period: option.value } })"
                    :aria-current="option.value === period ? 'true' : undefined"
                    preserve-scroll
                >
                    {{ option.label }}
                </Link>
            </Button>
        </nav>

        <Card v-if="totals.calls === 0">
            <CardHeader>
                <CardTitle>Aucun appel à afficher</CardTitle>
                <CardDescription>
                    Aucun appel au modèle n'a été enregistré sur cette période.
                    Les coûts apparaîtront ici après une analyse de recette.
                </CardDescription>
            </CardHeader>
        </Card>

        <dl
            v-else
            class="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 lg:grid-cols-4"
        >
            <div
                v-for="kpi in kpis"
                :key="kpi.label"
                class="flex flex-col gap-1 rounded-xl border bg-card p-4 text-card-foreground shadow-sm"
            >
                <dt class="text-sm text-muted-foreground">{{ kpi.label }}</dt>
                <dd class="text-2xl font-semibold">{{ kpi.value }}</dd>
            </div>
        </dl>

        <BudgetCard :budget="budget" />

        <SimulatedCallsCard :simulated="simulated" />

        <!-- Blocked attempts are listed even when no call was made. -->
        <template v-if="recent.length > 0">
            <Card v-if="totals.calls > 0">
                <CardHeader>
                    <CardTitle>Coût par jour</CardTitle>
                    <CardDescription v-if="period === 'all'">
                        Le graphique montre au maximum les 90 derniers jours.
                        Les autres chiffres couvrent tous les appels.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <DailyCostChart :days="daily" />
                </CardContent>
            </Card>

            <div class="grid min-w-0 gap-6 lg:grid-cols-2">
                <Card class="min-w-0">
                    <CardHeader>
                        <CardTitle>Résultats des appels</CardTitle>
                        <CardDescription>
                            Les tentatives bloquées (quota atteint ou budget
                            épuisé) n'apparaissent qu'ici et dans les derniers
                            appels. Elles ne comptent pas dans les totaux.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <ul class="divide-y text-sm">
                            <li
                                v-for="row in by_outcome"
                                :key="row.outcome"
                                class="flex flex-wrap justify-between gap-x-4 py-2"
                            >
                                <span>{{ row.label }}</span>
                                <span class="tabular-nums">
                                    {{ formatInteger(row.calls) }} appel(s) ·
                                    {{ formatUsd(row.cost_usd) }}
                                </span>
                            </li>
                        </ul>
                    </CardContent>
                </Card>

                <Card v-if="totals.calls > 0" class="min-w-0">
                    <CardHeader>
                        <CardTitle>Utilisateurs les plus coûteux</CardTitle>
                        <CardDescription>
                            Le quota est celui du mois en cours (UTC), quelle
                            que soit la période choisie.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div
                            class="overflow-x-auto"
                            role="region"
                            aria-label="Utilisateurs les plus coûteux"
                            tabindex="0"
                        >
                            <table class="w-full text-sm">
                                <thead class="text-left text-muted-foreground">
                                    <tr>
                                        <th scope="col" class="py-2 pr-4">
                                            Utilisateur
                                        </th>
                                        <th
                                            scope="col"
                                            class="py-2 pr-4 text-right"
                                        >
                                            Appels
                                        </th>
                                        <th
                                            scope="col"
                                            class="py-2 pr-4 text-right"
                                        >
                                            Quota
                                        </th>
                                        <th scope="col" class="py-2 text-right">
                                            Coût
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y border-t">
                                    <tr
                                        v-for="user in top_users"
                                        :key="user.email ?? user.name"
                                    >
                                        <td class="py-2 pr-4">
                                            <div>{{ user.name }}</div>
                                            <div
                                                v-if="user.email"
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{ user.email }}
                                            </div>
                                        </td>
                                        <td
                                            class="py-2 pr-4 text-right tabular-nums"
                                        >
                                            {{ formatInteger(user.calls) }}
                                        </td>
                                        <td
                                            class="py-2 pr-4 text-right whitespace-nowrap tabular-nums"
                                        >
                                            {{ formatQuota(user.quota) }}
                                        </td>
                                        <td
                                            class="py-2 text-right whitespace-nowrap tabular-nums"
                                        >
                                            {{ formatUsd(user.cost_usd) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Card v-if="totals.calls > 0" class="min-w-0">
                <CardHeader>
                    <CardTitle>Modèles</CardTitle>
                </CardHeader>
                <CardContent>
                    <div
                        class="overflow-x-auto"
                        role="region"
                        aria-label="Coût par modèle"
                        tabindex="0"
                    >
                        <table class="w-full text-sm whitespace-nowrap">
                            <thead class="text-left text-muted-foreground">
                                <tr>
                                    <th scope="col" class="py-2 pr-4">
                                        Modèle
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Appels
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Jetons en entrée
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Jetons en sortie
                                    </th>
                                    <th scope="col" class="py-2 text-right">
                                        Coût
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y border-t tabular-nums">
                                <tr v-for="row in by_model" :key="row.model">
                                    <td class="py-2 pr-4">{{ row.model }}</td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatInteger(row.calls) }}
                                    </td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatInteger(row.tokens_in) }}
                                    </td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatInteger(row.tokens_out) }}
                                    </td>
                                    <td class="py-2 text-right">
                                        {{ formatUsd(row.cost_usd) }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Card v-if="totals.calls > 0" class="min-w-0">
                <CardHeader>
                    <CardTitle>Par fonction</CardTitle>
                    <CardDescription>
                        Appels réels seulement, sans les appels simulés. Le coût
                        moyen, qui sert au calcul des offres, ignore les appels
                        dont le coût n'est pas communiqué.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div
                        class="overflow-x-auto"
                        role="region"
                        aria-label="Coût par fonction"
                        tabindex="0"
                    >
                        <table class="w-full text-sm whitespace-nowrap">
                            <thead class="text-left text-muted-foreground">
                                <tr>
                                    <th scope="col" class="py-2 pr-4">
                                        Fonction
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Appels
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Coût total
                                    </th>
                                    <th scope="col" class="py-2 text-right">
                                        Coût moyen par appel
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y border-t tabular-nums">
                                <tr
                                    v-for="row in by_feature"
                                    :key="row.feature"
                                >
                                    <td class="py-2 pr-4">{{ row.label }}</td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatInteger(row.calls) }}
                                    </td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatUsd(row.cost_usd) }}
                                    </td>
                                    <td class="py-2 text-right">
                                        {{
                                            row.avg_cost_usd === null
                                                ? 'Non communiqué'
                                                : formatUnitUsd(
                                                      row.avg_cost_usd,
                                                  )
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Card class="min-w-0">
                <CardHeader>
                    <CardTitle>Derniers appels</CardTitle>
                    <CardDescription>
                        Les 20 appels les plus récents de la période, à l'heure
                        de votre appareil.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <div
                        class="overflow-x-auto"
                        role="region"
                        aria-label="Derniers appels"
                        tabindex="0"
                    >
                        <table class="w-full text-sm whitespace-nowrap">
                            <thead class="text-left text-muted-foreground">
                                <tr>
                                    <th scope="col" class="py-2 pr-4">Date</th>
                                    <th scope="col" class="py-2 pr-4">
                                        Utilisateur
                                    </th>
                                    <th scope="col" class="py-2 pr-4">
                                        Modèle
                                    </th>
                                    <th scope="col" class="py-2 pr-4">
                                        Résultat
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Jetons (entrée / sortie)
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Coût
                                    </th>
                                    <th
                                        scope="col"
                                        class="py-2 pr-4 text-right"
                                    >
                                        Durée
                                    </th>
                                    <th scope="col" class="py-2">Erreur</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y border-t tabular-nums">
                                <tr v-for="call in recent" :key="call.id">
                                    <td class="py-2 pr-4">
                                        {{ formatDateTime(call.created_at) }}
                                    </td>
                                    <td class="py-2 pr-4">{{ call.user }}</td>
                                    <td class="py-2 pr-4">{{ call.model }}</td>
                                    <td class="py-2 pr-4">
                                        <Badge
                                            :variant="
                                                call.outcome === 'success'
                                                    ? 'secondary'
                                                    : 'outline'
                                            "
                                        >
                                            {{ call.outcome_label }}
                                        </Badge>
                                        <Badge
                                            v-if="call.is_fake"
                                            variant="outline"
                                            class="ml-1 border-dashed"
                                            >Simulé</Badge
                                        >
                                    </td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatInteger(call.tokens_in) }} /
                                        {{ formatInteger(call.tokens_out) }}
                                    </td>
                                    <td class="py-2 pr-4 text-right">
                                        {{
                                            call.cost_usd === null
                                                ? 'Non communiqué'
                                                : formatUsd(call.cost_usd)
                                        }}
                                    </td>
                                    <td class="py-2 pr-4 text-right">
                                        {{ formatSeconds(call.duration_ms) }}
                                    </td>
                                    <td
                                        class="min-w-64 py-2 whitespace-normal text-muted-foreground"
                                    >
                                        {{ call.error ?? '—' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </template>
    </div>
</template>
