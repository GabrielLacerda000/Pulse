<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ShieldCheck } from '@lucide/vue';
import { onUnmounted, ref } from 'vue';
import SettingsCard from '@/components/SettingsCard.vue';
import StatusPill from '@/components/StatusPill.vue';
import TwoFactorRecoveryCodes from '@/components/TwoFactorRecoveryCodes.vue';
import TwoFactorSetupModal from '@/components/TwoFactorSetupModal.vue';
import { Button } from '@/components/ui/button';
import { useTwoFactorAuth } from '@/composables/useTwoFactorAuth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
};

withDefaults(defineProps<Props>(), {
    canManageTwoFactor: false,
    requiresConfirmation: false,
    twoFactorEnabled: false,
});

const { hasSetupData, clearTwoFactorAuthData } = useTwoFactorAuth();
const showSetupModal = ref<boolean>(false);

onUnmounted(() => clearTwoFactorAuthData());
</script>

<template>
    <div v-if="canManageTwoFactor">
        <SettingsCard
            title="Autenticação em dois fatores"
            description="Gerencie a autenticação em dois fatores da sua conta"
        >
            <StatusPill :tone="twoFactorEnabled ? 'success' : 'neutral'">
                {{ twoFactorEnabled ? 'Ativada' : 'Desativada' }}
            </StatusPill>

            <p v-if="!twoFactorEnabled" class="text-sm text-muted-foreground">
                Ao ativar a autenticação em dois fatores, será pedido um código
                seguro no login. Você o obtém em um aplicativo autenticador
                (TOTP) no celular.
            </p>

            <template v-else>
                <p class="text-sm text-muted-foreground">
                    Será pedido um código seguro e aleatório no login, que você
                    obtém no aplicativo autenticador (TOTP) do seu celular.
                </p>

                <TwoFactorRecoveryCodes />
            </template>

            <template #footer>
                <Form
                    v-if="twoFactorEnabled"
                    v-bind="disable.form()"
                    #default="{ processing }"
                >
                    <Button
                        variant="destructive"
                        type="submit"
                        :disabled="processing"
                    >
                        Desativar 2FA
                    </Button>
                </Form>
                <Button v-else-if="hasSetupData" @click="showSetupModal = true">
                    <ShieldCheck
                        class="size-[18px]"
                        :stroke-width="1.75"
                    />Continuar configuração
                </Button>
                <Form
                    v-else
                    v-bind="enable.form()"
                    @success="showSetupModal = true"
                    #default="{ processing }"
                >
                    <Button type="submit" :disabled="processing">
                        Ativar 2FA
                    </Button>
                </Form>
            </template>
        </SettingsCard>

        <TwoFactorSetupModal
            v-model:isOpen="showSetupModal"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />
    </div>
</template>
