<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { bulkDestroy } from '@/routes/leads';

const open = defineModel<boolean>('open', { default: false });

const props = defineProps<{
    ids: number[];
}>();

const emit = defineEmits<{
    deleted: [];
}>();

const processing = ref(false);

function confirmDelete() {
    if (props.ids.length === 0) {
        return;
    }

    router.delete(bulkDestroy.url(), {
        data: { ids: props.ids },
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
        onSuccess: () => {
            open.value = false;
            emit('deleted');
        },
    });
}
</script>

<template>
    <ConfirmDialog
        v-model:open="open"
        title="Excluir leads selecionados?"
        :confirm-label="ids.length === 1 ? 'Excluir lead' : 'Excluir leads'"
        :processing="processing || ids.length === 0"
        @confirm="confirmDelete"
    >
        Tem certeza que deseja excluir
        <span class="font-medium text-foreground"
            >{{ ids.length }} lead{{ ids.length === 1 ? '' : 's' }}</span
        >? Esta ação não pode ser desfeita.
    </ConfirmDialog>
</template>
