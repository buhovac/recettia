<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatInteger } from '@/lib/format';
import { aiProvider } from '@/routes/admin';
import type { AiUsageSimulated } from '@/types/aiUsage';

defineProps<{
    simulated: AiUsageSimulated;
}>();
</script>

<template>
    <Card class="min-w-0">
        <CardHeader>
            <CardTitle>Appels simulés</CardTitle>
            <CardDescription>
                Faits avec le fournisseur simulé&nbsp;: gratuits, hors quota et
                hors budget. Ils n'entrent dans aucun total ni aucune moyenne de
                cette page.
            </CardDescription>
        </CardHeader>
        <CardContent class="flex flex-col gap-3 text-sm">
            <p>
                <span class="text-2xl font-semibold tabular-nums">{{
                    formatInteger(simulated.calls)
                }}</span>
                appel(s) simulé(s) sur la période
            </p>
            <ul v-if="simulated.by_outcome.length" class="divide-y">
                <li
                    v-for="row in simulated.by_outcome"
                    :key="row.outcome"
                    class="flex flex-wrap justify-between gap-x-4 py-2"
                >
                    <span>{{ row.label }}</span>
                    <span class="tabular-nums"
                        >{{ formatInteger(row.calls) }} appel(s)</span
                    >
                </li>
            </ul>
            <Link :href="aiProvider()" class="underline underline-offset-4">
                Changer de fournisseur IA (réel ou simulé)
            </Link>
        </CardContent>
    </Card>
</template>
