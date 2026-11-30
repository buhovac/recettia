<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { formatDay, formatInteger, formatUsd } from '@/lib/format';
import type { AiUsageDay } from '@/types/aiUsage';

const props = defineProps<{
    days: AiUsageDay[];
}>();

const activeIndex = ref<number | null>(null);

watch(
    () => props.days,
    () => {
        activeIndex.value = null;
    },
);

// Axis maximum rounded up to 1, 2 or 5 times a power of ten.
const axisMax = computed(() => {
    const max = Math.max(0, ...props.days.map((day) => Number(day.cost_usd)));

    if (max === 0) {
        return 0.01;
    }

    const power = 10 ** Math.floor(Math.log10(max));
    const step = [1, 2, 5, 10].find((factor) => factor * power >= max) ?? 10;

    return step * power;
});

const describe = (day: AiUsageDay): string =>
    `${formatDay(day.date)} : ${formatUsd(day.cost_usd)}, ${formatInteger(day.calls)} appel(s)`;

const readout = computed(() => {
    const day =
        activeIndex.value === null ? undefined : props.days[activeIndex.value];

    return day
        ? describe(day)
        : 'Survolez une barre, ou utilisez les flèches du clavier, pour voir le détail d’un jour.';
});

const move = (step: number) => {
    const last = props.days.length - 1;
    const current = activeIndex.value ?? (step > 0 ? -1 : last + 1);

    activeIndex.value = Math.min(last, Math.max(0, current + step));
};

const height = (day: AiUsageDay): string =>
    `${(Number(day.cost_usd) / axisMax.value) * 100}%`;
</script>

<template>
    <div class="flex flex-col gap-3">
        <p class="min-h-10 text-sm sm:min-h-5" aria-live="polite">
            {{ readout }}
        </p>

        <div class="flex gap-2 text-xs text-muted-foreground tabular-nums">
            <div
                class="flex h-48 flex-col justify-between text-right"
                aria-hidden="true"
            >
                <span>{{ formatUsd(axisMax) }}</span>
                <span>{{ formatUsd(0) }}</span>
            </div>
            <div class="min-w-0 flex-1">
                <div
                    role="group"
                    tabindex="0"
                    aria-label="Graphique du coût par jour. Flèches gauche et droite pour parcourir les jours."
                    class="flex h-48 items-stretch border-t border-b outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    @keydown.right.prevent="move(1)"
                    @keydown.left.prevent="move(-1)"
                    @mouseleave="activeIndex = null"
                    @blur="activeIndex = null"
                >
                    <div
                        v-for="(day, index) in days"
                        :key="day.date"
                        class="flex min-w-0 flex-1 items-end justify-center px-px"
                        :class="{ 'bg-muted': index === activeIndex }"
                        aria-hidden="true"
                        @mouseenter="activeIndex = index"
                        @click="activeIndex = index"
                    >
                        <div
                            class="w-full max-w-6 rounded-t-sm bg-chart-2"
                            :class="{ 'min-h-px': Number(day.cost_usd) > 0 }"
                            :style="{ height: height(day) }"
                        />
                    </div>
                </div>
                <div
                    v-if="days.length"
                    class="mt-1 flex justify-between"
                    aria-hidden="true"
                >
                    <span>{{ formatDay(days[0].date) }}</span>
                    <span v-if="days.length > 1">{{
                        formatDay(days[days.length - 1].date)
                    }}</span>
                </div>
            </div>
        </div>

        <details class="text-sm">
            <summary class="cursor-pointer font-medium">
                Voir les données jour par jour
            </summary>
            <div class="mt-2 max-h-72 overflow-auto rounded-md border">
                <table class="w-full">
                    <caption class="sr-only">
                        Coût et nombre d’appels par jour
                    </caption>
                    <thead class="text-left text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-3 py-2 font-medium">
                                Jour
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-medium"
                            >
                                Appels
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-medium"
                            >
                                Coût
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y border-t tabular-nums">
                        <tr v-for="day in days" :key="day.date">
                            <td class="px-3 py-1.5">
                                {{ formatDay(day.date) }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{ formatInteger(day.calls) }}
                            </td>
                            <td class="px-3 py-1.5 text-right">
                                {{ formatUsd(day.cost_usd) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</template>
