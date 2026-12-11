<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import { formatDay } from '@/composables/useCadenceSummary';
import type { DueFollowUp } from '@/types';

defineProps<{
    followUp: DueFollowUp;
}>();
</script>

<template>
    <StatusPill :tone="followUp.is_overdue ? 'danger' : 'neutral'">
        {{
            followUp.is_overdue
                ? `Atrasado desde ${formatDay(followUp.due_on)}`
                : 'Para hoje'
        }}
    </StatusPill>
</template>
