<script setup lang="ts">
import { shallowRef, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import type { StatusMove } from '@/composables/useCadenceClosingConfirmation';
import { LEAD_STATUS_LABELS } from '@/constants/leadStatus';

const props = defineProps<{
    move: StatusMove | null;
}>();

const emit = defineEmits<{ confirm: []; cancel: [] }>();

// Keeps the text on screen while the dialog fades out.
const shownMove = shallowRef(props.move);

watch(
    () => props.move,
    (move) => {
        shownMove.value = move ?? shownMove.value;
    },
);
</script>

<template>
    <ConfirmDialog
        :open="move !== null"
        title="Encerrar a Cadência?"
        confirm-label="Mover e encerrar"
        confirm-test-id="confirm-close-cadence"
        @update:open="(open) => open || emit('cancel')"
        @confirm="emit('confirm')"
    >
        <template v-if="shownMove">
            {{ shownMove.companyName }} está em uma Cadência ativa. Mover para
            "{{ LEAD_STATUS_LABELS[shownMove.status] }}" encerra os Follow-ups,
            e mover o lead de volta não retoma a Cadência.
        </template>
    </ConfirmDialog>
</template>
