<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import FormField from '@/components/FormField.vue';
import SettingsCard from '@/components/SettingsCard.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { dashboard } from '@/routes';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        panels: true,
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Perfil', href: edit() },
        ],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Perfil" />

    <Form
        v-bind="ProfileController.update.form()"
        v-slot="{ errors, processing }"
    >
        <SettingsCard
            title="Perfil"
            description="Atualize seu nome e seu e-mail"
        >
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Nome"
                for="name"
                :error="errors.name"
            >
                <Input
                    :id="id"
                    name="name"
                    :default-value="user.name"
                    required
                    autocomplete="name"
                    placeholder="Nome completo"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="E-mail"
                for="email"
                :error="errors.email"
            >
                <Input
                    :id="id"
                    type="email"
                    name="email"
                    :default-value="user.email"
                    required
                    autocomplete="username"
                    placeholder="E-mail"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <div
                v-if="page.props.mustVerifyEmail && !user.email_verified_at"
                class="flex flex-col gap-2 text-sm"
            >
                <p class="text-muted-foreground">
                    Seu e-mail ainda não foi verificado.
                    <Link
                        :href="send()"
                        as="button"
                        class="rounded-sm text-left text-action-text underline underline-offset-4 outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        Clique aqui para reenviar o e-mail de verificação.
                    </Link>
                </p>

                <p
                    v-if="page.props.status === 'verification-link-sent'"
                    class="font-semibold text-success"
                    role="status"
                >
                    Enviamos um novo link de verificação para o seu e-mail.
                </p>
            </div>

            <template #footer>
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="update-profile-button"
                >
                    Salvar
                </Button>
            </template>
        </SettingsCard>
    </Form>

    <DeleteUser />
</template>
