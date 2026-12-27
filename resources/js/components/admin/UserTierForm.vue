<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    userId: number;
    userName: string;
    tier: string;
    tiers: { value: string; label: string; quota: number }[];
}>();

const form = useForm({ tier: props.tier });

const unchanged = computed(() => form.tier === props.tier);

const submit = () => {
    form.submit(UserController.updateTier(props.userId), {
        preserveScroll: true,
    });
};
</script>

<template>
    <form class="flex flex-col gap-1" @submit.prevent="submit">
        <div class="flex items-center gap-2">
            <label :for="`tier-${userId}`" class="sr-only"
                >Offre de {{ userName }}</label
            >
            <select
                :id="`tier-${userId}`"
                v-model="form.tier"
                name="tier"
                class="h-9 rounded-md border border-input bg-transparent px-3 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
            >
                <option
                    v-for="option in tiers"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }} ({{ option.quota }}/mois)
                </option>
            </select>
            <Button
                type="submit"
                size="sm"
                variant="outline"
                :disabled="unchanged || form.processing"
            >
                Enregistrer<span class="sr-only">
                    l'offre de {{ userName }}</span
                >
            </Button>
        </div>
        <InputError :message="form.errors.tier" />
    </form>
</template>
