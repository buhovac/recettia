<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import DishValidationController from '@/actions/App/Http/Controllers/DishValidationController';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { analyze, edit, index, show } from '@/routes/recipes';

type DishRow = {
    id: number;
    name: string;
    status: 'draft' | 'validated';
    status_label: string;
    portions: number | null;
    lines_count: number;
    missing_prices_count: number;
    allergens_count: number;
    allergens: string[];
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

// BR03: the chef confirms the allergens shown just above the button.
const validate = (dish: DishRow) => {
    router.visit(DishValidationController.store(dish.id), {
        preserveScroll: true,
    });
};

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
                <p class="text-muted-foreground">
                    Allergènes :
                    {{
                        dish.allergens.length
                            ? dish.allergens.join(', ')
                            : 'aucun des 14 allergènes réglementaires'
                    }}
                </p>
                <div class="flex flex-wrap items-center gap-3">
                    <Button
                        v-if="dish.status === 'draft'"
                        type="button"
                        size="sm"
                        variant="outline"
                        @click="validate(dish)"
                    >
                        J'ai vérifié : confirmer les allergènes
                    </Button>
                    <Link
                        :href="show(dish.id)"
                        class="font-medium underline underline-offset-4 hover:no-underline"
                        >Fiche et coût</Link
                    >
                </div>
            </li>
        </ul>
    </div>
</template>
