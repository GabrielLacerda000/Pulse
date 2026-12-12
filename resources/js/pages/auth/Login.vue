<script setup lang="ts">
import { Form, Head, Link, setLayoutProps } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import { nextTick, onUnmounted, ref, watchEffect } from 'vue';
import FormField from '@/components/FormField.vue';
import LinkButton from '@/components/LinkButton.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import StatusBanner from '@/components/StatusBanner.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { usePasswordResetSuccess } from '@/composables/usePasswordResetSuccess';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();

const { wasPasswordReset } = usePasswordResetSuccess();
/** The success state already said what the status banner would. */
const isStatusDismissed = ref(false);

watchEffect(() => {
    setLayoutProps(
        wasPasswordReset.value
            ? {
                  title: 'Senha alterada',
                  description: 'Agora você já pode entrar com a nova senha.',
              }
            : { title: 'Entrar', description: 'Use o e-mail da sua conta' },
    );
});

async function showLoginForm(): Promise<void> {
    wasPasswordReset.value = false;
    isStatusDismissed.value = true;
    await nextTick();
    document.getElementById('email')?.focus();
}

onUnmounted(() => (wasPasswordReset.value = false));
</script>

<template>
    <div class="flex flex-col gap-4">
        <Head title="Entrar" />

        <template v-if="wasPasswordReset">
            <p role="status" class="flex items-center gap-2.5 font-semibold">
                <CircleCheck
                    class="size-5 shrink-0"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
                Tudo certo
            </p>
            <Button class="w-full" @click="showLoginForm">Entrar</Button>
        </template>

        <template v-else>
            <StatusBanner v-if="status && !isStatusDismissed">{{
                status
            }}</StatusBanner>

            <!-- No gap here: the passkey separator carries its own margin. -->
            <div>
                <PasskeyVerify
                    label="Entrar com chave de acesso"
                    loading-label="Autenticando..."
                    separator="Ou entre com e-mail"
                />
                <Form
                    v-bind="store.form()"
                    :reset-on-success="['password']"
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
                            type="email"
                            name="email"
                            required
                            autofocus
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
                            autocomplete="current-password"
                            placeholder="Sua senha"
                            :aria-invalid="invalid"
                            :aria-describedby="describedBy"
                        />
                    </FormField>

                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <Label for="remember">
                            <Checkbox id="remember" name="remember" />
                            Manter conectado
                        </Label>
                        <LinkButton v-if="canResetPassword" as-child>
                            <Link :href="request()">Esqueci minha senha</Link>
                        </LinkButton>
                    </div>

                    <Button
                        type="submit"
                        class="w-full"
                        :disabled="processing"
                        data-test="login-button"
                    >
                        <Spinner v-if="processing" />
                        Entrar
                    </Button>

                    <p class="text-center text-sm text-muted-foreground">
                        Ainda não tem conta?
                        <LinkButton as-child>
                            <Link :href="register()">Criar conta</Link>
                        </LinkButton>
                    </p>
                </Form>
            </div>
        </template>
    </div>
</template>
