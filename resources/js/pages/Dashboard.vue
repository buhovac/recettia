<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AnalysesCard from '@/components/dashboard/AnalysesCard.vue';
import Heading from '@/components/Heading.vue';
import { dashboard } from '@/routes';
import type { AiQuotaSummary } from '@/types/aiQuota';

defineProps<{
    quota: AiQuotaSummary;
    budgetExhausted: boolean;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Tableau de bord',
                href: dashboard(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Tableau de bord" />

    <div class="flex flex-col gap-6 p-4 md:max-w-3xl">
        <Heading title="Tableau de bord" />
        <AnalysesCard :quota="quota" :budget-exhausted="budgetExhausted" />
    </div>
</template>
