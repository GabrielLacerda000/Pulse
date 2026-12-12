<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import { destroy } from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyRegistrationController';
import PasskeyItem from '@/components/PasskeyItem.vue';
import PasskeyRegister from '@/components/PasskeyRegister.vue';
import SettingsCard from '@/components/SettingsCard.vue';
import type { Passkey } from '@/types/auth';

export type Props = {
    canManagePasskeys?: boolean;
    passkeys?: Passkey[];
};

withDefaults(defineProps<Props>(), {
    canManagePasskeys: false,
    passkeys: () => [],
});

const handleDelete = (id: number, onError: () => void) => {
    router.delete(destroy.url(id), {
        preserveScroll: true,
        onError,
    });
};

const handleRegisterSuccess = () => {
    router.reload();
};
</script>

<template>
    <SettingsCard
        v-if="canManagePasskeys"
        title="Passkeys"
        description="Gerencie suas passkeys para entrar sem senha"
    >
        <ul v-if="passkeys.length" class="divide-y rounded-md border">
            <PasskeyItem
                v-for="passkey in passkeys"
                :key="passkey.id"
                :passkey="passkey"
                @remove="handleDelete"
            />
        </ul>

        <div v-else class="rounded-md border px-4 py-6 text-center">
            <div
                class="mx-auto mb-3 flex size-11 items-center justify-center rounded-full bg-accent text-action-text"
            >
                <KeyRound
                    class="size-5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </div>
            <p class="font-semibold">Nenhuma passkey ainda</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Adicione uma passkey para entrar sem senha
            </p>
        </div>

        <PasskeyRegister @success="handleRegisterSuccess" />
    </SettingsCard>
</template>
