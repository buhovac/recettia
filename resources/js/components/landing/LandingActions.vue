<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { login, register } from '@/routes';
import { analyze } from '@/routes/recipes';

const props = defineProps<{
    isAuthenticated: boolean;
    canRegister: boolean;
}>();

const primaryHref = computed(() => {
    if (props.isAuthenticated) {
        return analyze();
    }

    return props.canRegister ? register() : login();
});
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
        <Button
            as-child
            class="h-auto bg-(--green) px-6 py-4 text-base font-bold whitespace-normal text-white hover:bg-[#28654d]"
        >
            <Link :href="primaryHref">Essayer l’analyse de recette</Link>
        </Button>
        <Link
            v-if="!isAuthenticated"
            :href="login()"
            class="py-2 font-bold text-(--ink) underline underline-offset-4"
        >
            Se connecter
        </Link>
    </div>
</template>
