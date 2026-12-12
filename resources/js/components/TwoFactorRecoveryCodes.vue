<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Eye, EyeOff, LockKeyhole, RefreshCw } from '@lucide/vue';
import { nextTick, onMounted, ref, useTemplateRef } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

const { recoveryCodesList, fetchRecoveryCodes, errors } = useTwoFactorAuth();
const isRecoveryCodesVisible = ref<boolean>(false);
const recoveryCodeSectionRef = useTemplateRef('recoveryCodeSectionRef');

const toggleRecoveryCodesVisibility = async () => {
    if (!isRecoveryCodesVisible.value && !recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }

    isRecoveryCodesVisible.value = !isRecoveryCodesVisible.value;

    if (isRecoveryCodesVisible.value) {
        await nextTick();
        recoveryCodeSectionRef.value?.scrollIntoView({ behavior: 'smooth' });
    }
};

onMounted(async () => {
    if (!recoveryCodesList.value.length) {
        await fetchRecoveryCodes();
    }
});
</script>

<template>
    <div class="rounded-md border p-4">
        <h4 class="flex items-center gap-2 font-[650]">
            <LockKeyhole
                class="size-[18px] shrink-0"
                :stroke-width="1.75"
                aria-hidden="true"
            />
            Códigos de recuperação do 2FA
        </h4>
        <p class="mt-1 text-sm text-muted-foreground">
            Os códigos de recuperação devolvem o acesso se você perder o
            dispositivo do 2FA. Guarde-os em um gerenciador de senhas seguro.
        </p>
        <div class="mt-4">
            <div
                class="flex flex-col gap-3 select-none sm:flex-row sm:items-center sm:justify-between"
            >
                <Button
                    variant="outline"
                    class="h-auto min-h-10 w-fit max-w-full whitespace-normal"
                    :aria-expanded="isRecoveryCodesVisible"
                    @click="toggleRecoveryCodesVisibility"
                >
                    <component
                        :is="isRecoveryCodesVisible ? EyeOff : Eye"
                        class="size-[18px]"
                        :stroke-width="1.75"
                    />
                    {{ isRecoveryCodesVisible ? 'Ocultar' : 'Ver' }} códigos de
                    recuperação
                </Button>

                <Form
                    v-if="isRecoveryCodesVisible && recoveryCodesList.length"
                    v-bind="regenerateRecoveryCodes.form()"
                    method="post"
                    :options="{ preserveScroll: true }"
                    @success="fetchRecoveryCodes"
                    #default="{ processing }"
                >
                    <Button
                        variant="secondary"
                        type="submit"
                        :disabled="processing"
                    >
                        <RefreshCw class="size-[18px]" :stroke-width="1.75" />
                        Gerar novos códigos
                    </Button>
                </Form>
            </div>
            <div
                :class="[
                    'relative overflow-hidden transition-all duration-300',
                    isRecoveryCodesVisible
                        ? 'h-auto opacity-100'
                        : 'h-0 opacity-0',
                ]"
            >
                <div v-if="errors?.length" class="mt-6">
                    <AlertError title="Algo deu errado." :errors="errors" />
                </div>
                <div v-else class="mt-3 space-y-3">
                    <div
                        ref="recoveryCodeSectionRef"
                        class="grid gap-1 rounded-md bg-muted p-4 font-mono text-sm break-all"
                    >
                        <div v-if="!recoveryCodesList.length" class="space-y-2">
                            <div
                                v-for="n in 8"
                                :key="n"
                                class="h-4 animate-pulse rounded bg-muted-foreground/20"
                            ></div>
                        </div>
                        <div
                            v-else
                            v-for="(code, index) in recoveryCodesList"
                            :key="index"
                        >
                            {{ code }}
                        </div>
                    </div>
                    <p class="text-[13px] text-muted-foreground select-none">
                        Cada código de recuperação vale uma única vez e some
                        depois de usado. Se precisar de mais, clique em
                        <span class="font-bold">Gerar novos códigos</span>
                        acima.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
