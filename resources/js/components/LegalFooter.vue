<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { legal, pricing } from '@/routes';
</script>

<template>
    <!-- Color is inherited, so the link keeps the contrast of each host page. -->
    <nav aria-label="Informations" class="flex flex-wrap gap-x-4 gap-y-1">
        <Link
            :href="pricing()"
            class="underline underline-offset-4 hover:no-underline"
        >
            Offres
        </Link>
        <Link
            :href="legal()"
            class="underline underline-offset-4 hover:no-underline"
        >
            Mentions légales, confidentialité et transparence IA
        </Link>
    </nav>
</template>
