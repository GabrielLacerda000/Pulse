<script setup lang="ts">
import { computed } from 'vue';

/** 8px meter in the action colour; `value` is clamped to 0-100. */
const props = defineProps<{
    value: number;
    label?: string;
}>();

const percent = computed(() => Math.min(100, Math.max(0, props.value)));
</script>

<template>
    <div
        role="progressbar"
        :aria-valuenow="percent"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label"
        class="h-2 overflow-hidden rounded-full border bg-secondary"
    >
        <div
            class="h-full min-w-1 rounded-full bg-primary transition-[width]"
            :style="{ width: `${percent}%` }"
        />
    </div>
</template>
