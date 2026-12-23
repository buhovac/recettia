<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { analyze, edit, index } from '@/routes/recipes';

type DishRow = {
    id: number;
    name: string;
    status: 'draft' | 'validated';
    status_label: string;
    portions: number | null;
    lines_count: number;
    missing_prices_count: number;
    allergens_count: number;
    saved_on: string;
};

defineProps<{
    dishes: DishRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Mes recettes',
                href: index(),
            },
        ],
    },
});

const plural = (count: number, one: string, many: string): string =>
    `${count} ${count === 1 ? one : many}`;
</script>

<template>
    <Head title="Mes recettes" />

    <div class="flex flex-col gap-6 p-4 md:max-w-3xl">
        <Heading
            title="Mes recettes"
            description="Vos brouillons et vos recettes validées. Un brouillon n'est jamais visible par vos clients."
        />

        <p v-if="!dishes.length" class="text-sm text-muted-foreground">
            Aucune recette pour l'instant.
            <Link
                :href="analyze()"
                class="underline underline-offset-4 hover:no-underline"
                >Analysez une recette</Link
            >
            puis cliquez sur « Enregistrer comme brouillon ».
        </p>

        <ul v-else class="divide-y rounded-md border">
            <li
                v-for="dish in dishes"
                :key="dish.id"
                class="flex flex-col gap-1 px-3 py-3 text-sm"
            >
                <div class="flex flex-wrap items-center gap-2">
                    <Link
                        :href="edit(dish.id)"
                        class="font-medium underline underline-offset-4 hover:no-underline"
                        >{{ dish.name }}</Link
                    >
                    <Badge
                        :variant="
                            dish.status === 'draft' ? 'secondary' : 'default'
                        "
                        >{{ dish.status_label }}</Badge
                    >
                </div>
                <p class="text-muted-foreground">
                    {{ plural(dish.lines_count, 'ingrédient', 'ingrédients') }}
                    ·
                    {{
                        plural(dish.allergens_count, 'allergène', 'allergènes')
                    }}
                    <template v-if="dish.portions">
                        · {{ plural(dish.portions, 'portion', 'portions') }}
                    </template>
                    · enregistrée le {{ dish.saved_on }}
                </p>
                <p
                    v-if="dish.missing_prices_count"
                    class="text-amber-700 dark:text-amber-300"
                >
                    {{
                        plural(
                            dish.missing_prices_count,
                            'ingrédient sans prix',
                            'ingrédients sans prix',
                        )
                    }}
                    : le coût restera incomplet tant qu'il manque un prix.
                </p>
            </li>
        </ul>
    </div>
</template>
