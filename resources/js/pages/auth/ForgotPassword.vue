<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { MailCheck } from '@lucide/vue';
import { ref, watchEffect } from 'vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import LinkButton from '@/components/LinkButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email as sendResetLink } from '@/routes/password';

const props = defineProps<{
    status?: string;
}>();

/** Survives the redirect back, so the sent state can name and resend to it. */
const email = ref('');

watchEffect(() => {
    if (!props.status) {
        setLayoutProps({
            title: 'Esqueci minha senha',
            description: 'Vamos enviar um link para o seu e-mail.',
        });

        return;
    }

    setLayoutProps({
        title: 'Verifique seu e-mail',
        description: email.value
            ? `Enviamos o link para ${email.value}.`
            : 'Enviamos o link para o seu e-mail.',
    });
});
</script>

<template>
    <div class="flex flex-col gap-4">
        <Head title="Esqueci minha senha" />

        <!-- One form for both states, so resend errors survive the switch. -->
        <Form
            v-bind="sendResetLink.form()"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <template v-if="status">
                <MailCheck
                    class="size-5 self-center text-primary"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                <p role="status" class="sr-only">{{ status }}</p>
                <input type="hidden" name="email" :value="email" />
                <InputError :message="errors.email" />
            </template>

            <FormField
                v-else
                for="email"
                label="E-mail"
                :error="errors.email"
                v-slot="{ id, invalid, describedBy }"
            >
                <Input
                    :id="id"
                    v-model="email"
                    type="email"
                    name="email"
                    autocomplete="off"
                    autofocus
                    placeholder="voce@empresa.com.br"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <Button
                type="submit"
                class="w-full"
                :variant="status ? 'outline' : 'default'"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                {{ status ? 'Enviar de novo' : 'Enviar link' }}
            </Button>
        </Form>

        <LinkButton as-child class="self-center">
            <Link :href="login()">Voltar para Entrar</Link>
        </LinkButton>
    </div>
</template>
