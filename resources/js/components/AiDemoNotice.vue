<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { FlaskConical } from '@lucide/vue';
import { computed } from 'vue';

const page = usePage();

// Shared by HandleInertiaRequests: true while an admin has chosen the simulated provider.
const active = computed(() => page.props.aiDemoMode === true);
</script>

<template>
    <div
        v-if="active"
        role="note"
        aria-label="Mode démonstration"
        data-ai-demo-mode="true"
        class="flex items-start gap-2 rounded-md border-2 border-dashed border-amber-600 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-400 dark:bg-amber-950 dark:text-amber-50"
    >
        <FlaskConical class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <p>
            <strong>Mode démonstration&nbsp;:</strong> résultat simulé, ne pas
            utiliser pour de vrais allergènes.
        </p>
    </div>
</template>
