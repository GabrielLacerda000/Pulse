<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { usePasswordResetSuccess } from '@/composables/usePasswordResetSuccess';
import { update } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Redefinir senha',
        description: 'Escolha uma nova senha para a sua conta.',
    },
});

const props = defineProps<{
    token: string;
    email: string;
    passwordRules: string;
}>();

const inputEmail = ref(props.email);
const { wasPasswordReset } = usePasswordResetSuccess();
</script>

<template>
    <div>
        <Head title="Redefinir senha" />

        <Form
            v-bind="update.form()"
            :transform="(data) => ({ ...data, token, email })"
            :reset-on-success="['password', 'password_confirmation']"
            @success="wasPasswordReset = true"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
            <FormField
                for="email"
                label="E-mail"
                :error="errors.email"
                v-slot="{ id, invalid, describedBy }"
            >
                <Input
                    :id="id"
                    v-model="inputEmail"
                    type="email"
                    name="email"
                    autocomplete="email"
                    readonly
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                for="password"
                label="Nova senha"
                :error="errors.password"
                v-slot="{ id, invalid, describedBy }"
            >
                <PasswordInput
                    :id="id"
                    name="password"
                    autocomplete="new-password"
                    autofocus
                    placeholder="Nova senha"
                    :passwordrules="passwordRules"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                for="password_confirmation"
                label="Confirmar nova senha"
                :error="errors.password_confirmation"
                v-slot="{ id, invalid, describedBy }"
            >
                <PasswordInput
                    :id="id"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Repita a nova senha"
                    :passwordrules="passwordRules"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="reset-password-button"
            >
                <Spinner v-if="processing" />
                Alterar senha
            </Button>
        </Form>
    </div>
</template>
