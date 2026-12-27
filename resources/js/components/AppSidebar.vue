<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    BookOpen,
    ChefHat,
    CircleDollarSign,
    FlaskConical,
    LayoutGrid,
    ListPlus,
    QrCode,
    Tags,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { aiProvider, aiUsage, users } from '@/routes/admin';
import { analyze as invoices } from '@/routes/invoices';
import { index as menus } from '@/routes/menus';
import { index as prices } from '@/routes/prices';
import { analyze, index as recipes } from '@/routes/recipes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Tableau de bord',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Analyser une recette',
        href: analyze(),
        icon: ChefHat,
    },
    {
        title: 'Liste des prix',
        href: prices(),
        icon: Tags,
    },
    {
        title: 'Ajouter des prix',
        href: invoices(),
        icon: ListPlus,
    },
    {
        title: 'Mes recettes',
        href: recipes(),
        icon: BookOpen,
    },
    {
        title: 'Menus',
        href: menus(),
        icon: QrCode,
    },
];

const page = usePage();

// Only hides the link: the server checks the admin gates.
const visibleNavItems = computed<NavItem[]>(() =>
    page.props.auth.user.is_admin
        ? [
              ...mainNavItems,
              { title: 'Coûts IA', href: aiUsage(), icon: CircleDollarSign },
              { title: 'Utilisateurs', href: users(), icon: Users },
              { title: 'Admin', href: aiProvider(), icon: FlaskConical },
          ]
        : mainNavItems,
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="visibleNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
