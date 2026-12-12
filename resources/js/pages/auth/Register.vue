<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import FormField from '@/components/FormField.vue';
import LinkButton from '@/components/LinkButton.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{
    passwordRules: string;
}>();

defineOptions({
    layout: {
        title: 'Criar conta',
        description: 'Preencha os seus dados para começar.',
    },
});
</script>

<template>
    <div>
        <Head title="Criar conta" />

        <Form
            v-bind="store.form()"
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <FormField
                for="name"
                label="Nome"
                :error="errors.name"
                v-slot="{ id, invalid, describedBy }"
            >
                <Input
                    :id="id"
                    type="text"
                    name="name"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Seu nome completo"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                for="email"
                label="E-mail"
                :error="errors.email"
                v-slot="{ id, invalid, describedBy }"
            >
                <Input
                    :id="id"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    placeholder="voce@empresa.com.br"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                for="password"
                label="Senha"
                :error="errors.password"
                v-slot="{ id, invalid, describedBy }"
            >
                <PasswordInput
                    :id="id"
                    name="password"
                    required
                    autocomplete="new-password"
                    placeholder="Sua senha"
                    :passwordrules="passwordRules"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                for="password_confirmation"
                label="Confirmar senha"
                :error="errors.password_confirmation"
                v-slot="{ id, invalid, describedBy }"
            >
                <PasswordInput
                    :id="id"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    placeholder="Repita a senha"
                    :passwordrules="passwordRules"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                Criar conta
            </Button>

            <p class="text-center text-sm text-muted-foreground">
                Já tem conta?
                <LinkButton as-child>
                    <Link :href="login()">Entrar</Link>
                </LinkButton>
            </p>
        </Form>
    </div>
</template>
