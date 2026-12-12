<script setup lang="ts">
import { KeyRound, Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import IconButton from '@/components/IconButton.vue';
import type { Passkey } from '@/types/auth';

const props = defineProps<{
    passkey: Passkey;
}>();

const emit = defineEmits<{
    remove: [id: number, onError: () => void];
}>();

const isConfirming = ref(false);
const isDeleting = ref(false);

const handleDelete = () => {
    isDeleting.value = true;
    emit('remove', props.passkey.id, () => {
        isDeleting.value = false;
    });
};
</script>

<template>
    <li class="flex items-center justify-between gap-3 p-3 sm:p-4">
        <div class="flex min-w-0 items-center gap-3">
            <div
                class="flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground"
            >
                <KeyRound
                    class="size-5"
                    :stroke-width="1.75"
                    aria-hidden="true"
                />
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <p class="font-semibold break-words">{{ passkey.name }}</p>
                    <span
                        v-if="passkey.authenticator"
                        class="rounded-full border bg-secondary px-2 py-0.5 text-[13px] font-semibold"
                    >
                        {{ passkey.authenticator }}
                    </span>
                </div>
                <p class="text-[13px] text-muted-foreground">
                    Adicionada {{ passkey.created_at_diff }}
                    <template v-if="passkey.last_used_at_diff">
                        <span class="mx-1" aria-hidden="true">/</span>
                        Último uso {{ passkey.last_used_at_diff }}
                    </template>
                </p>
            </div>
        </div>

        <IconButton label="Remover passkey" @click="isConfirming = true">
            <Trash2 class="size-5" :stroke-width="1.75" />
        </IconButton>

        <ConfirmDialog
            v-model:open="isConfirming"
            title="Remover passkey"
            :description="`Tem certeza de que quer remover a passkey &quot;${passkey.name}&quot;? Você não poderá mais usá-la para entrar.`"
            :confirm-label="isDeleting ? 'Removendo...' : 'Remover passkey'"
            :processing="isDeleting"
            @confirm="handleDelete"
        />
    </li>
</template>
