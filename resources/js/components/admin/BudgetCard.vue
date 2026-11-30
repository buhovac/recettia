<script setup lang="ts">
import { CircleAlert, CircleCheck, TriangleAlert } from '@lucide/vue';
import { computed } from 'vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatPercent, formatUsd } from '@/lib/format';
import type { AiUsageBudget } from '@/types/aiUsage';

const props = defineProps<{
    budget: AiUsageBudget;
}>();

const hasCap = computed(() => Number(props.budget.cap_usd) > 0);

const ratio = computed(() => {
    const cap = Number(props.budget.cap_usd);

    return cap > 0 ? Number(props.budget.spent_usd) / cap : 0;
});

const status = computed(() => {
    if (!hasCap.value) {
        return {
            text: 'Aucun plafond configuré : le budget ne bloque aucun appel',
            icon: TriangleAlert,
            bar: 'bg-amber-500',
        };
    }

    if (ratio.value >= 1) {
        return {
            text: 'Budget atteint ou dépassé : les appels au modèle sont bloqués',
            icon: CircleAlert,
            bar: 'bg-destructive',
        };
    }

    if (ratio.value > 0.8) {
        return {
            text: 'Attention : plus de 80 % du budget est dépensé',
            icon: TriangleAlert,
            bar: 'bg-amber-500',
        };
    }

    return {
        text: 'Budget respecté',
        icon: CircleCheck,
        bar: 'bg-emerald-600',
    };
});

const summary = computed(() =>
    hasCap.value
        ? `${formatUsd(props.budget.spent_usd)} dépensés sur ${formatUsd(props.budget.cap_usd)} (${formatPercent(ratio.value)})`
        : `${formatUsd(props.budget.spent_usd)} dépensés`,
);
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>Budget</CardTitle>
            <CardDescription>
                Depuis le premier appel, quelle que soit la période choisie.
            </CardDescription>
        </CardHeader>
        <CardContent class="flex flex-col gap-3 text-sm">
            <div class="flex flex-wrap justify-between gap-x-4 gap-y-1">
                <span>{{ summary }}</span>
                <span v-if="hasCap" class="font-medium"
                    >Reste au maximum
                    {{ formatUsd(budget.remaining_usd) }}</span
                >
            </div>
            <div
                v-if="hasCap"
                role="progressbar"
                aria-label="Budget dépensé"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuenow="Math.min(100, Math.round(ratio * 100))"
                :aria-valuetext="`${summary}. ${status.text}.`"
                class="h-2.5 overflow-hidden rounded-full bg-muted"
            >
                <div
                    class="h-full rounded-full"
                    :class="status.bar"
                    :style="{ width: `${Math.min(100, ratio * 100)}%` }"
                />
            </div>
            <p class="flex items-center gap-2 font-medium">
                <component
                    :is="status.icon"
                    class="size-4 shrink-0"
                    aria-hidden="true"
                />
                {{ status.text }}
            </p>
            <p class="text-xs text-muted-foreground">
                La clé est partagée entre les postes et la production, mais
                cette page ne compte que les appels de cette base de données. Le
                solde réel peut donc être plus bas.
                <template v-if="hasCap">
                    Dès que le budget est atteint, tout nouvel appel est bloqué,
                    même pour les administrateurs.
                </template>
            </p>
        </CardContent>
    </Card>
</template>
