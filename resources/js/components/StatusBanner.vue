<script setup lang="ts">
import { CircleCheck } from '@lucide/vue';
</script>

<template>
    <div
        role="status"
        class="flex items-center gap-2.5 rounded-md bg-success-soft px-3.5 py-3 text-sm font-semibold"
    >
        <CircleCheck class="size-4 shrink-0 text-success" />
        <span><slot /></span>
    </div>
</template>
