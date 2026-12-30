<script setup lang="ts">
defineProps<{
    progress: {
        sent: number;
        failed: number;
        unconfirmed?: number;
        pending: number;
        total: number;
    };
}>();
</script>

<template>
    <span>
        {{ progress.total - progress.pending }} de
        {{ progress.total }} processados ({{ progress.sent }} enviados,
        {{ progress.failed }} com falha<template v-if="progress.unconfirmed"
            >, {{ progress.unconfirmed }} não confirmados</template
        >)
    </span>
</template>
