<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import WeeklyMenuController from '@/actions/App/Http/Controllers/WeeklyMenuController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, index } from '@/routes/menus';

type MenuRow = {
    id: number;
    name: string;
    week_start: string | null;
    is_public: boolean;
    sections_count: number;
};

defineProps<{
    menus: MenuRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Menus', href: index() }],
    },
});

const form = useForm({
    name: '',
    week_start: '',
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        week_start: data.week_start || null,
    })).submit(WeeklyMenuController.store());
};
</script>

<template>
    <Head title="Menus" />

    <div class="flex flex-col gap-6 p-4 md:max-w-3xl">
        <Heading
            title="Menus"
            description="Regroupez vos recettes validées en sections. Un menu public a un QR code que vos clients scannent pour voir les plats et leurs allergènes."
        />

        <form
            class="flex flex-col gap-3 rounded-md border p-4 sm:flex-row sm:items-end"
            @submit.prevent="submit"
        >
            <div class="flex flex-1 flex-col gap-2">
                <Label for="name">Nom du menu</Label>
                <Input
                    id="name"
                    v-model="form.name"
                    required
                    maxlength="120"
                    placeholder="Menu de la semaine"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="flex flex-col gap-2">
                <Label for="week_start">Semaine du (facultatif)</Label>
                <Input id="week_start" v-model="form.week_start" type="date" />
                <InputError :message="form.errors.week_start" />
            </div>
            <Button type="submit" :disabled="form.processing"
                >Créer le menu</Button
            >
        </form>

        <p v-if="!menus.length" class="text-sm text-muted-foreground">
            Aucun menu pour l'instant.
        </p>
        <ul v-else class="divide-y rounded-md border">
            <li
                v-for="menu in menus"
                :key="menu.id"
                class="flex flex-wrap items-center justify-between gap-2 px-3 py-3 text-sm"
            >
                <div class="flex flex-col">
                    <Link
                        :href="edit(menu.id)"
                        class="font-medium underline-offset-4 hover:underline"
                        >{{ menu.name }}</Link
                    >
                    <span class="text-muted-foreground">
                        <template v-if="menu.week_start"
                            >Semaine du {{ menu.week_start }} ·
                        </template>
                        {{ menu.sections_count }} section(s)
                    </span>
                </div>
                <Badge :variant="menu.is_public ? 'default' : 'secondary'">{{
                    menu.is_public ? 'Public' : 'Privé'
                }}</Badge>
            </li>
        </ul>
    </div>
</template>
