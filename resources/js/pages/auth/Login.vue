<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { CircleCheck } from '@lucide/vue';
import FormField from '@/components/FormField.vue';
import PasskeyVerify from '@/components/PasskeyVerify.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Entrar',
        description: 'Use o e-mail da sua conta',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
}>();
</script>

<template>
    <div class="flex flex-col gap-4">
        <Head title="Entrar" />

        <div
            v-if="status"
            role="status"
            class="flex items-center gap-2.5 rounded-md bg-success-soft px-3.5 py-3 text-sm font-semibold"
        >
            <CircleCheck class="size-4 shrink-0 text-success" />
            {{ status }}
        </div>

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

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <Label for="remember">
                        <Checkbox id="remember" name="remember" />
                        Manter conectado
                    </Label>
                    <Button
                        v-if="canResetPassword"
                        as-child
                        variant="link"
                        class="h-auto p-0"
                    >
                        <Link :href="request()">Esqueci minha senha</Link>
                    </Button>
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
                    <Button as-child variant="link" class="h-auto p-0">
                        <Link :href="register()">Criar conta</Link>
                    </Button>
                </p>
            </Form>
        </div>
    </div>
</template>
