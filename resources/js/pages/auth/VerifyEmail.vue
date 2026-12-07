<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';

defineOptions({
    layout: {
        title: "Vérification de l'adresse e-mail",
        description:
            'Vérifiez votre adresse e-mail en cliquant sur le lien que nous venons de vous envoyer.',
    },
});

defineProps<{
    status?: string;
}>();

// Email verification is disabled until SMTP is configured, so Fortify does not
// register the verification routes and Wayfinder generates no '@/routes/verification'.
// Fortify's fixed endpoint is used instead. Once re-enabled, this can go back to
// `import { send } from '@/routes/verification'`.
const sendVerificationUrl = '/email/verification-notification';
</script>

<template>
    <Head title="Vérification de l'adresse e-mail" />

    <div
        v-if="status === 'verification-link-sent'"
        class="mb-4 text-center text-sm font-medium text-green-600"
    >
        Un nouveau lien de vérification a été envoyé à l'adresse e-mail indiquée
        lors de votre inscription.
    </div>

    <Form
        :action="sendVerificationUrl"
        method="post"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button :disabled="processing" variant="secondary">
            <Spinner v-if="processing" />
            Renvoyer l'e-mail de vérification
        </Button>

        <TextLink :href="logout()" as="button" class="mx-auto block text-sm">
            Se déconnecter
        </TextLink>
    </Form>
</template>
