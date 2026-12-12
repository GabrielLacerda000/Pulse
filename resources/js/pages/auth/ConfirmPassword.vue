<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import FormField from '@/components/FormField.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

defineOptions({
    layout: {
        title: 'Confirmar senha',
        description:
            'Esta área é protegida. Confirme sua senha para continuar.',
    },
});
</script>

<template>
    <div>
        <Head title="Confirmar senha" />

        <PasskeyVerify
            :routes="{
                options: confirmOptions(),
                submit: confirmStore(),
            }"
            label="Confirmar com chave de acesso"
            loading-label="Confirmando..."
            separator="Ou confirme com a senha"
        />

        <Form
            v-bind="store.form()"
            reset-on-success
            v-slot="{ errors, processing }"
            class="flex flex-col gap-4"
        >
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
                    autofocus
                    autocomplete="current-password"
                    placeholder="Sua senha"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <Button
                type="submit"
                class="w-full"
                :disabled="processing"
                data-test="confirm-password-button"
            >
                <Spinner v-if="processing" />
                Confirmar senha
            </Button>
        </Form>
    </div>
</template>
