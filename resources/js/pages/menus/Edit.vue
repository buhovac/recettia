<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Download, Trash2 } from '@lucide/vue';
import { reactive } from 'vue';
import MenuSectionController from '@/actions/App/Http/Controllers/MenuSectionController';
import MenuSectionDishController from '@/actions/App/Http/Controllers/MenuSectionDishController';
import WeeklyMenuController from '@/actions/App/Http/Controllers/WeeklyMenuController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, qrCode } from '@/routes/menus';

type DishOption = { id: number; name: string };

type Section = {
    id: number;
    name: string;
    dishes: DishOption[];
};

const props = defineProps<{
    menu: {
        id: number;
        name: string;
        week_start: string | null;
        is_public: boolean;
        sections: Section[];
    };
    validatedDishes: DishOption[];
    publicUrl: string;
    /** Drawn by the server from our own URL only (MenuQrCode). */
    qrSvg: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Menus', href: index() }],
    },
});

const settings = useForm({
    name: props.menu.name,
    week_start: props.menu.week_start ?? '',
    is_public: props.menu.is_public,
});

const saveSettings = () => {
    settings
        .transform((data) => ({
            ...data,
            week_start: data.week_start || null,
        }))
        .submit(WeeklyMenuController.update(props.menu.id), {
            preserveScroll: true,
        });
};

const sectionForm = useForm({ section_name: '' });

const addSection = () => {
    sectionForm.submit(MenuSectionController.store(props.menu.id), {
        preserveScroll: true,
        onSuccess: () => sectionForm.reset(),
    });
};

// One chosen dish per section, sent with the section's "Ajouter" button.
const chosenDish = reactive<Record<number, number | ''>>({});

const addDish = (section: Section) => {
    router.visit(
        MenuSectionDishController.store({
            menu: props.menu.id,
            section: section.id,
        }),
        {
            data: { dish_id: chosenDish[section.id] },
            preserveScroll: true,
            onSuccess: () => (chosenDish[section.id] = ''),
        },
    );
};

const removeDish = (section: Section, dish: DishOption) => {
    router.visit(
        MenuSectionDishController.destroy({
            menu: props.menu.id,
            section: section.id,
            dish: dish.id,
        }),
        { preserveScroll: true },
    );
};

const removeSection = (section: Section) => {
    if (confirm(`Supprimer la section « ${section.name} » ?`)) {
        router.visit(
            MenuSectionController.destroy({
                menu: props.menu.id,
                section: section.id,
            }),
            { preserveScroll: true },
        );
    }
};

const deleteMenu = () => {
    if (
        confirm(
            `Supprimer le menu « ${props.menu.name} » ? Ses recettes restent dans Mes recettes, mais le QR code ne fonctionnera plus.`,
        )
    ) {
        router.visit(WeeklyMenuController.destroy(props.menu.id));
    }
};

const dishesNotIn = (section: Section): DishOption[] =>
    props.validatedDishes.filter(
        (dish) => !section.dishes.some((inSection) => inSection.id === dish.id),
    );
</script>

<template>
    <Head :title="menu.name" />

    <div class="flex flex-col gap-8 p-4 md:max-w-3xl">
        <Heading
            :title="menu.name"
            description="Ajoutez des sections, puis vos recettes validées. Rendez le menu public pour que le QR code fonctionne."
        />

        <form
            class="flex flex-col gap-3 rounded-md border p-4"
            @submit.prevent="saveSettings"
        >
            <div class="flex flex-col gap-2">
                <Label for="name">Nom du menu</Label>
                <Input
                    id="name"
                    v-model="settings.name"
                    required
                    maxlength="120"
                />
                <InputError :message="settings.errors.name" />
            </div>
            <div class="flex flex-col gap-2">
                <Label for="week_start">Semaine du (facultatif)</Label>
                <Input
                    id="week_start"
                    v-model="settings.week_start"
                    type="date"
                    class="sm:w-56"
                />
                <InputError :message="settings.errors.week_start" />
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input
                    v-model="settings.is_public"
                    type="checkbox"
                    class="size-4"
                />
                Menu public : toute personne qui scanne le QR code le voit
            </label>
            <Button
                type="submit"
                class="sm:self-start"
                :disabled="settings.processing"
                >Enregistrer</Button
            >
        </form>

        <section class="flex flex-col gap-3" aria-labelledby="qr-title">
            <div class="flex items-center gap-2">
                <h2 id="qr-title" class="text-lg font-semibold">QR code</h2>
                <Badge :variant="menu.is_public ? 'default' : 'secondary'">{{
                    menu.is_public ? 'Public' : 'Privé'
                }}</Badge>
            </div>
            <p v-if="!menu.is_public" class="text-sm text-muted-foreground">
                Le menu est privé : le QR code mène à une page introuvable tant
                que vous ne le rendez pas public.
            </p>
            <div class="flex flex-wrap items-start gap-4">
                <!-- eslint-disable-next-line vue/no-v-html -->
                <div
                    class="w-48 rounded-md border bg-white p-2 [&_svg]:h-auto [&_svg]:w-full"
                    role="img"
                    :aria-label="`QR code du menu ${menu.name}`"
                    v-html="qrSvg"
                />
                <div class="flex flex-col gap-2 text-sm">
                    <a
                        :href="publicUrl"
                        target="_blank"
                        rel="noopener"
                        class="break-all underline underline-offset-4"
                        >{{ publicUrl }}</a
                    >
                    <Button variant="outline" size="sm" as-child>
                        <a :href="qrCode(menu.id).url">
                            <Download aria-hidden="true" />
                            Télécharger le QR code (SVG)
                        </a>
                    </Button>
                </div>
            </div>
        </section>

        <section class="flex flex-col gap-4" aria-labelledby="sections-title">
            <h2 id="sections-title" class="text-lg font-semibold">Sections</h2>

            <p
                v-if="!validatedDishes.length"
                class="text-sm text-muted-foreground"
            >
                Aucune recette validée : confirmez d'abord les allergènes d'un
                brouillon dans Mes recettes.
            </p>

            <article
                v-for="section in menu.sections"
                :key="section.id"
                class="flex flex-col gap-3 rounded-md border p-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <h3 class="font-medium">{{ section.name }}</h3>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="removeSection(section)"
                    >
                        <Trash2 aria-hidden="true" />
                        <span class="sr-only"
                            >Supprimer la section {{ section.name }}</span
                        >
                    </Button>
                </div>

                <ul v-if="section.dishes.length" class="divide-y text-sm">
                    <li
                        v-for="dish in section.dishes"
                        :key="dish.id"
                        class="flex items-center justify-between py-2"
                    >
                        {{ dish.name }}
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            @click="removeDish(section, dish)"
                            >Retirer</Button
                        >
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    Aucun plat dans cette section.
                </p>

                <form
                    v-if="dishesNotIn(section).length"
                    class="flex flex-wrap items-center gap-2"
                    @submit.prevent="addDish(section)"
                >
                    <Label :for="`dish-${section.id}`" class="sr-only"
                        >Recette à ajouter à {{ section.name }}</Label
                    >
                    <select
                        :id="`dish-${section.id}`"
                        v-model="chosenDish[section.id]"
                        required
                        class="h-9 rounded-md border border-input bg-transparent px-3 text-sm"
                    >
                        <option value="">Choisir une recette validée…</option>
                        <option
                            v-for="dish in dishesNotIn(section)"
                            :key="dish.id"
                            :value="dish.id"
                        >
                            {{ dish.name }}
                        </option>
                    </select>
                    <Button type="submit" size="sm" variant="outline"
                        >Ajouter</Button
                    >
                </form>
            </article>

            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="addSection"
            >
                <div class="flex flex-col gap-2">
                    <Label for="section_name">Nouvelle section</Label>
                    <Input
                        id="section_name"
                        v-model="sectionForm.section_name"
                        required
                        maxlength="80"
                        placeholder="Entrées, Plats, Desserts…"
                    />
                </div>
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="sectionForm.processing"
                    >Ajouter la section</Button
                >
                <InputError
                    class="basis-full"
                    :message="sectionForm.errors.section_name"
                />
            </form>
        </section>

        <div class="border-t pt-4">
            <Button type="button" variant="destructive" @click="deleteMenu"
                >Supprimer le menu</Button
            >
        </div>
    </div>
</template>
