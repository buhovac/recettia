<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import LegalFooter from '@/components/LegalFooter.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell variant="sidebar" class="print:[&>[data-slot=sidebar]]:hidden">
        <!-- On paper only the page remains: no sidebar, header or legal link. -->
        <AppSidebar />
        <AppContent
            variant="sidebar"
            class="min-w-0 overflow-x-clip print:shadow-none!"
        >
            <AppSidebarHeader :breadcrumbs="breadcrumbs" class="print:hidden" />
            <slot />
            <LegalFooter
                class="mt-auto px-4 pt-8 pb-4 text-sm text-muted-foreground print:hidden"
            />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
