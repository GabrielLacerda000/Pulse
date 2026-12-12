<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { MailCheck } from '@lucide/vue';
import LinkButton from '@/components/LinkButton.vue';
import StatusBanner from '@/components/StatusBanner.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verifique seu e-mail',
        description:
            'Enviamos um link para o seu e-mail. Clique nele para confirmar o endereço.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <div class="flex flex-col gap-4">
        <Head title="Verifique seu e-mail" />

        <StatusBanner v-if="status === 'verification-link-sent'">
            Enviamos um novo link de verificação.
        </StatusBanner>

        <MailCheck
            class="size-5 self-center text-primary"
            :stroke-width="1.75"
            aria-hidden="true"
        />

        <Form
            v-bind="send.form()"
            v-slot="{ processing }"
            class="flex flex-col"
        >
            <Button
                type="submit"
                variant="outline"
                class="w-full"
                :disabled="processing"
            >
                <Spinner v-if="processing" />
                Reenviar e-mail de verificação
            </Button>
        </Form>

        <LinkButton as-child class="self-center">
            <Link :href="logout()" as="button">Sair</Link>
        </LinkButton>
    </div>
</template>
