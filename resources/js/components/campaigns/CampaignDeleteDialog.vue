<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import IconButton from '@/components/IconButton.vue';
import { destroy } from '@/routes/campaigns';
import type { Campaign } from '@/types';

const props = defineProps<{
    campaign: Campaign;
}>();

const open = ref(false);
const processing = ref(false);

function remove() {
    router.delete(destroy.url(props.campaign.id), {
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <ConfirmDialog
        v-model:open="open"
        title="Excluir campanha?"
        confirm-label="Excluir campanha"
        :processing="processing"
        @confirm="remove"
    >
        <template #trigger>
            <IconButton label="Excluir">
                <Trash2 class="size-5 text-destructive" />
            </IconButton>
        </template>
        Tem certeza que deseja excluir
        <span class="font-medium text-foreground">{{ campaign.name }}</span
        >? Esta ação não pode ser desfeita.
    </ConfirmDialog>
</template>
