<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import UserTierForm from '@/components/admin/UserTierForm.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatInteger } from '@/lib/format';
import { users as usersPage } from '@/routes/admin';

type AdminUser = {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    tier: string;
    /** Calls of the current UTC month that count toward the quota. */
    used: number;
    /** Null when unlimited (admins). */
    limit: number | null;
    /** The limit comes from user:set-quota, not from the tier. */
    has_custom_limit: boolean;
};

defineProps<{
    users: AdminUser[];
    pagination: { total: number; current_page: number; last_page: number };
    tiers: { value: string; label: string; quota: number }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Utilisateurs',
                href: usersPage(),
            },
        ],
    },
});
</script>

<template>
    <Head title="Utilisateurs" />

    <div class="flex min-w-0 flex-col gap-6 p-4">
        <Heading
            title="Utilisateurs"
            description="Changez l'offre d'un compte à la main : aucun paiement n'existe. Une limite personnelle (user:set-quota) passe avant l'offre ; un administrateur n'a pas de quota."
        />

        <p class="text-sm text-muted-foreground">
            {{ formatInteger(pagination.total) }} compte(s). Les appels sont
            ceux du mois en cours (UTC).
        </p>

        <div
            class="overflow-x-auto rounded-xl border"
            role="region"
            aria-label="Utilisateurs"
            tabindex="0"
        >
            <table class="w-full text-sm">
                <thead class="text-left text-muted-foreground">
                    <tr>
                        <th scope="col" class="px-4 py-3">Utilisateur</th>
                        <th scope="col" class="px-4 py-3">Rôle</th>
                        <th scope="col" class="px-4 py-3 text-right">
                            Appels / limite
                        </th>
                        <th scope="col" class="px-4 py-3">Offre</th>
                    </tr>
                </thead>
                <tbody class="divide-y border-t">
                    <tr v-for="user in users" :key="user.id">
                        <th scope="row" class="px-4 py-3 text-left font-normal">
                            <div class="font-medium">{{ user.name }}</div>
                            <div class="text-xs text-muted-foreground">
                                {{ user.email }}
                            </div>
                        </th>
                        <td class="px-4 py-3">
                            <Badge
                                :variant="
                                    user.is_admin ? 'secondary' : 'outline'
                                "
                            >
                                {{
                                    user.is_admin
                                        ? 'Administrateur'
                                        : 'Restaurateur'
                                }}
                            </Badge>
                        </td>
                        <td
                            class="px-4 py-3 text-right whitespace-nowrap tabular-nums"
                        >
                            {{ formatInteger(user.used) }} /
                            {{
                                user.limit === null
                                    ? 'illimité'
                                    : formatInteger(user.limit)
                            }}
                            <div
                                v-if="user.has_custom_limit"
                                class="text-xs text-muted-foreground"
                            >
                                limite personnelle
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <UserTierForm
                                :user-id="user.id"
                                :user-name="user.name"
                                :tier="user.tier"
                                :tiers="tiers"
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav
            v-if="pagination.last_page > 1"
            aria-label="Pages"
            class="flex flex-wrap items-center gap-3 text-sm"
        >
            <Button
                v-if="pagination.current_page > 1"
                as-child
                size="sm"
                variant="outline"
            >
                <Link
                    :href="
                        usersPage({
                            query: { page: pagination.current_page - 1 },
                        })
                    "
                    >Page précédente</Link
                >
            </Button>
            <span
                >Page {{ pagination.current_page }} sur
                {{ pagination.last_page }}</span
            >
            <Button
                v-if="pagination.current_page < pagination.last_page"
                as-child
                size="sm"
                variant="outline"
            >
                <Link
                    :href="
                        usersPage({
                            query: { page: pagination.current_page + 1 },
                        })
                    "
                    >Page suivante</Link
                >
            </Button>
        </nav>
    </div>
</template>
