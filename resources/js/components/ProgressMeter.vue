<script setup lang="ts">
import { computed } from 'vue';

/**
 * 8px meter in the action colour, with an optional failed segment in the
 * danger colour. Both values are percentages, clamped to 0-100.
 */
const props = defineProps<{
    value: number;
    label?: string;
    failedValue?: number;
}>();

const clamp = (value: number) => Math.min(100, Math.max(0, value));

const percent = computed(() => clamp(props.value));
const failedPercent = computed(() => clamp(props.failedValue ?? 0));
</script>

<template>
    <div
        role="progressbar"
        :aria-valuenow="clamp(percent + failedPercent)"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label"
        class="flex h-2 overflow-hidden rounded-full border bg-secondary"
    >
        <div
            class="h-full bg-primary transition-[width]"
            :style="{ width: `${percent}%` }"
        />
        <div
            class="h-full bg-danger transition-[width]"
            :style="{ width: `${failedPercent}%` }"
        />
    </div>
</template>
