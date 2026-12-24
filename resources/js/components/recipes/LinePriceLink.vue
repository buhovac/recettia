<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import RecipeItemPriceController from '@/actions/App/Http/Controllers/RecipeItemPriceController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { analyze } from '@/routes/invoices';

/**
 * Links a recipe line to a price of the chef's list by hand, or unlinks it.
 * The server saves the link and recomputes every amount (BR08): nothing is
 * calculated here. Nothing of this is printed.
 */
const props = defineProps<{
    dishId: number;
    /** The sheet draws each line twice (card and table): keeps the ids unique. */
    idPrefix: string;
    line: {
        id: number;
        name: string;
        ingredient_id: number | null;
        status: 'priced' | 'missing_price' | 'unit_mismatch';
    };
    /** Already in French, for example "2,19 € pour 250 g". */
    priceList: { id: number; name: string; price_text: string }[];
}>();

const form = useForm<{ ingredient_id: number | null }>({
    ingredient_id: props.line.ingredient_id,
});

// A priced line stays quiet until the chef asks to change its price; a line
// with a missing price or incompatible units shows the choice at once.
const asked = ref(false);

const isOpen = computed(() => props.line.status !== 'priced' || asked.value);

const isLinked = computed(() => props.line.ingredient_id !== null);

// Relier needs a price, and a different one from the current link.
const canLink = computed(
    () =>
        form.ingredient_id !== null &&
        form.ingredient_id !== props.line.ingredient_id,
);

const selectId = computed(() => `${props.idPrefix}-price-${props.line.id}`);

const errorId = computed(() => `${selectId.value}-error`);

// After the save the page sends the new link: the choice follows it.
watch(
    () => props.line.ingredient_id,
    (ingredientId) => {
        form.ingredient_id = ingredientId;
        form.clearErrors();
    },
);

const send = (ingredientId: number | null) => {
    form.transform(() => ({ ingredient_id: ingredientId })).submit(
        RecipeItemPriceController.update({
            dish: props.dishId,
            recipeItem: props.line.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                asked.value = false;
            },
        },
    );
};

const cancel = () => {
    asked.value = false;
    form.ingredient_id = props.line.ingredient_id;
    form.clearErrors();
};

const selectClass =
    'h-9 w-full min-w-0 rounded-md border border-input bg-transparent px-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 aria-invalid:border-destructive md:text-sm [&>option]:bg-background [&>option]:text-foreground';

const linkClass = 'underline underline-offset-4 hover:no-underline';
</script>

<template>
    <div class="flex flex-col gap-2 print:hidden">
        <div v-if="!isOpen" class="flex flex-wrap gap-2">
            <Button
                type="button"
                variant="outline"
                size="sm"
                @click="asked = true"
                >Changer le prix<span class="sr-only">
                    de la ligne {{ line.name }}</span
                ></Button
            >
            <Button
                type="button"
                variant="ghost"
                size="sm"
                :disabled="form.processing"
                @click="send(null)"
                >Délier<span class="sr-only">
                    le prix de la ligne {{ line.name }}</span
                ></Button
            >
        </div>

        <form
            v-else
            class="flex flex-col gap-2"
            @submit.prevent="send(form.ingredient_id)"
        >
            <template v-if="priceList.length">
                <Label :for="selectId" class="sr-only"
                    >Prix de ma liste à relier à la ligne {{ line.name }}</Label
                >
                <select
                    :id="selectId"
                    v-model="form.ingredient_id"
                    :class="selectClass"
                    :disabled="form.processing"
                    :aria-invalid="!!form.errors.ingredient_id"
                    :aria-describedby="errorId"
                >
                    <option :value="null">Choisir un prix dans ma liste</option>
                    <option
                        v-for="price in priceList"
                        :key="price.id"
                        :value="price.id"
                    >
                        {{ price.name }} · {{ price.price_text }}
                    </option>
                </select>

                <div class="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        size="sm"
                        :disabled="form.processing || !canLink"
                    >
                        <Spinner v-if="form.processing" />
                        Relier
                    </Button>
                    <Button
                        v-if="isLinked"
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="form.processing"
                        @click="send(null)"
                        >Délier<span class="sr-only">
                            le prix de la ligne {{ line.name }}</span
                        ></Button
                    >
                    <Button
                        v-if="line.status === 'priced'"
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="form.processing"
                        @click="cancel"
                        >Annuler</Button
                    >
                </div>
            </template>

            <template v-else>
                <p class="text-sm text-muted-foreground">
                    Votre liste de prix est vide.
                </p>
                <Link
                    :href="analyze()"
                    :class="[linkClass, 'self-start text-sm']"
                    >Ajouter des prix</Link
                >
            </template>

            <InputError :id="errorId" :message="form.errors.ingredient_id" />
        </form>
    </div>
</template>
