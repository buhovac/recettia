<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { legal } from '@/routes';
</script>

<template>
    <!-- Color is inherited, so the link keeps the contrast of each host page. -->
    <nav aria-label="Informations légales">
        <Link
            :href="legal()"
            class="underline underline-offset-4 hover:no-underline"
        >
            Mentions légales, confidentialité et transparence IA
        </Link>
    </nav>
</template>
