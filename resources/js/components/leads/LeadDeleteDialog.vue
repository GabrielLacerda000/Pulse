<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import IconButton from '@/components/IconButton.vue';
import { destroy } from '@/routes/leads';
import type { Lead } from '@/types';

const props = defineProps<{
    lead: Lead;
}>();

const open = ref(false);
const processing = ref(false);

function confirmDelete() {
    router.delete(destroy.url(props.lead.id), {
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
        title="Excluir lead?"
        confirm-label="Excluir lead"
        :processing="processing"
        @confirm="confirmDelete"
    >
        Tem certeza que deseja excluir
        <span class="font-medium text-foreground">{{ lead.company_name }}</span
        >? Esta ação não pode ser desfeita.
        <template #trigger>
            <IconButton label="Excluir" class="hover:text-danger">
                <Trash2 class="size-5" />
            </IconButton>
        </template>
    </ConfirmDialog>
</template>
