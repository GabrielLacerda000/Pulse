<script setup lang="ts">
import { CircleCheck } from '@lucide/vue';
</script>

<template>
    <div
        role="status"
        class="flex items-center gap-2.5 rounded-md bg-success-soft px-3.5 py-3 text-sm font-semibold"
    >
        <CircleCheck
            class="size-5 shrink-0 text-success"
            :stroke-width="1.75"
            aria-hidden="true"
        />
        <span><slot /></span>
    </div>
</template>
