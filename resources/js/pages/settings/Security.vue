<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import FormField from '@/components/FormField.vue';
import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import SettingsCard from '@/components/SettingsCard.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit } from '@/routes/security';

type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

const props = defineProps<Props>();

defineOptions({
    layout: {
        panels: true,
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Segurança', href: edit() },
        ],
    },
});
</script>

<template>
    <Head title="Segurança" />

    <Form
        v-bind="SecurityController.update.form()"
        :options="{
            preserveScroll: true,
        }"
        reset-on-success
        :reset-on-error="[
            'password',
            'password_confirmation',
            'current_password',
        ]"
        v-slot="{ errors, processing }"
    >
        <SettingsCard
            title="Alterar senha"
            description="Use uma senha longa e aleatória para manter sua conta segura"
        >
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Senha atual"
                for="current_password"
                :error="errors.current_password"
            >
                <PasswordInput
                    :id="id"
                    name="current_password"
                    autocomplete="current-password"
                    placeholder="Senha atual"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Nova senha"
                for="password"
                :error="errors.password"
            >
                <PasswordInput
                    :id="id"
                    name="password"
                    autocomplete="new-password"
                    placeholder="Nova senha"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Confirmar senha"
                for="password_confirmation"
                :error="errors.password_confirmation"
            >
                <PasswordInput
                    :id="id"
                    name="password_confirmation"
                    autocomplete="new-password"
                    placeholder="Confirmar senha"
                    :passwordrules="props.passwordRules"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <template #footer>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="update-password-button"
                >
                    Salvar
                </Button>
            </template>
        </SettingsCard>
    </Form>

    <ManageTwoFactor
        :canManageTwoFactor="canManageTwoFactor"
        :requiresConfirmation="requiresConfirmation"
        :twoFactorEnabled="twoFactorEnabled"
    />

    <ManagePasskeys
        :canManagePasskeys="canManagePasskeys"
        :passkeys="passkeys"
    />
</template>
