<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/two-factor/login';
import type { TwoFactorConfigContent } from '@/types';

const showRecoveryInput = ref<boolean>(false);
const code = ref<string>('');

const authConfigContent = computed<TwoFactorConfigContent>(() => {
    if (showRecoveryInput.value) {
        return {
            title: 'Código de recuperação',
            description:
                'Digite um dos códigos de recuperação de emergência da sua conta.',
            buttonText: 'Usar o código do autenticador',
        };
    }

    return {
        title: 'Código de autenticação',
        description: 'Digite o código do seu aplicativo autenticador.',
        buttonText: 'Usar um código de recuperação',
    };
});

watchEffect(() => {
    setLayoutProps({
        title: authConfigContent.value.title,
        description: authConfigContent.value.description,
    });
});

const toggleRecoveryMode = (clearErrors: () => void): void => {
    showRecoveryInput.value = !showRecoveryInput.value;
    clearErrors();
    code.value = '';
};
</script>

<template>
    <div>
        <Head title="Verificação em duas etapas" />

        <template v-if="!showRecoveryInput">
            <Form
                v-bind="store.form()"
                class="flex flex-col gap-4"
                reset-on-error
                @error="code = ''"
                #default="{ errors, processing, clearErrors }"
            >
                <input type="hidden" name="code" :value="code" />
                <div class="flex flex-col items-center gap-1.5 text-center">
                    <InputOTP
                        id="otp"
                        v-model="code"
                        :maxlength="6"
                        :disabled="processing"
                        aria-label="Código de autenticação"
                        autofocus
                    >
                        <InputOTPGroup>
                            <InputOTPSlot
                                v-for="index in 6"
                                :key="index"
                                :index="index - 1"
                                :aria-invalid="Boolean(errors.code)"
                                class="size-11 text-base"
                            />
                        </InputOTPGroup>
                    </InputOTP>
                    <InputError :message="errors.code" />
                </div>
                <Button type="submit" class="w-full" :disabled="processing">
                    <Spinner v-if="processing" />
                    Continuar
                </Button>
                <Button
                    type="button"
                    variant="link"
                    class="h-auto self-center p-0"
                    @click="toggleRecoveryMode(clearErrors)"
                >
                    {{ authConfigContent.buttonText }}
                </Button>
            </Form>
        </template>

        <template v-else>
            <Form
                v-bind="store.form()"
                class="flex flex-col gap-4"
                reset-on-error
                #default="{ errors, processing, clearErrors }"
            >
                <FormField
                    for="recovery_code"
                    label="Código de recuperação"
                    :error="errors.recovery_code"
                    v-slot="{ id, invalid, describedBy }"
                >
                    <Input
                        :id="id"
                        name="recovery_code"
                        type="text"
                        autocomplete="off"
                        :autofocus="showRecoveryInput"
                        required
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
                <Button type="submit" class="w-full" :disabled="processing">
                    <Spinner v-if="processing" />
                    Continuar
                </Button>
                <Button
                    type="button"
                    variant="link"
                    class="h-auto self-center p-0"
                    @click="toggleRecoveryMode(clearErrors)"
                >
                    {{ authConfigContent.buttonText }}
                </Button>
            </Form>
        </template>
    </div>
</template>
