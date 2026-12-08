<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { formatDay } from '@/composables/useCadenceSummary';
import type { DueFollowUp } from '@/types';

defineProps<{
    followUp: DueFollowUp;
}>();
</script>

<template>
    <Badge :variant="followUp.is_overdue ? 'destructive' : 'secondary'">
        {{
            followUp.is_overdue
                ? `Atrasado desde ${formatDay(followUp.due_on)}`
                : 'Para hoje'
        }}
    </Badge>
</template>
