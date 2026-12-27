<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ChefHat,
    CircleAlert,
    CircleDollarSign,
    TriangleAlert,
} from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { pricing } from '@/routes';
import { aiUsage } from '@/routes/admin';
import { analyze } from '@/routes/recipes';
import type { AiQuotaSummary } from '@/types/aiQuota';

const LOW_QUOTA = 2;

const props = defineProps<{
    quota: AiQuotaSummary;
    budgetExhausted: boolean;
}>();

const page = usePage();

// Only hides the link: the server checks the viewAiUsage gate.
const isAdmin = computed(() => page.props.auth.user.is_admin);

const quotaExhausted = computed(() => props.quota.remaining === 0);

const quotaLow = computed(
    () => props.quota.remaining !== null && props.quota.remaining <= LOW_QUOTA,
);

// Same order as the server: the budget first, then the quota.
const canAnalyze = computed(
    () => !props.budgetExhausted && !quotaExhausted.value,
);

const remainingText = computed(() => {
    const remaining = props.quota.remaining ?? 0;
    const label = remaining > 1 ? 'analyses restantes' : 'analyse restante';

    return `${remaining} ${label} sur ${props.quota.limit} ce mois-ci`;
});
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>Vos analyses</CardTitle>
            <CardDescription>
                Collez une recette : l'IA en extrait les ingrédients, les
                quantités et les allergènes, à vérifier ensuite.
            </CardDescription>
        </CardHeader>

        <CardContent class="flex flex-col gap-3 text-sm">
            <p>
                <span class="font-medium"
                    >Offre {{ quota.tier.label
                    }}<template v-if="quota.limit !== null">
                        · {{ quota.used }}/{{ quota.limit }}</template
                    ></span
                >
                <Link
                    :href="pricing()"
                    class="ml-2 underline underline-offset-4"
                    >Voir les offres</Link
                >
            </p>
            <p v-if="budgetExhausted" class="flex items-start gap-2">
                <CircleAlert
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>
                    <strong class="font-medium">Analyses indisponibles.</strong>
                    Le budget IA du projet est épuisé : réessayez plus tard.
                </span>
            </p>
            <p v-else-if="quota.unlimited">Quota illimité (administrateur)</p>
            <p v-else-if="quotaExhausted" class="flex items-start gap-2">
                <CircleAlert
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>
                    Vous avez atteint votre quota mensuel d'analyses. Il se
                    renouvelle le
                    <time :datetime="quota.resets_at">{{
                        quota.resets_on
                    }}</time
                    >.
                </span>
            </p>
            <p v-else class="flex items-start gap-2">
                <TriangleAlert
                    v-if="quotaLow"
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <span>
                    <span class="font-medium"
                        ><template v-if="quotaLow">Attention : </template
                        >{{ remainingText }}.</span
                    >
                    Votre quota se renouvelle le
                    <time :datetime="quota.resets_at">{{
                        quota.resets_on
                    }}</time
                    >.
                </span>
            </p>
        </CardContent>

        <CardFooter v-if="canAnalyze || isAdmin" class="flex-wrap gap-2">
            <Button v-if="canAnalyze" as-child class="w-full sm:w-auto">
                <Link :href="analyze()">
                    <ChefHat aria-hidden="true" />
                    Analyser une recette
                </Link>
            </Button>
            <Button
                v-if="isAdmin"
                as-child
                variant="outline"
                class="w-full sm:w-auto"
            >
                <Link :href="aiUsage()">
                    <CircleDollarSign aria-hidden="true" />
                    Voir les coûts IA
                </Link>
            </Button>
        </CardFooter>
    </Card>
</template>
