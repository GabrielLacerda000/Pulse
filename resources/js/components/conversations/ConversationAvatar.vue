<script setup lang="ts">
import { User } from '@lucide/vue';

withDefaults(
    defineProps<{
        size?: 'md' | 'lg';
    }>(),
    { size: 'md' },
);
</script>

<template>
    <span
        class="flex shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground"
        :class="size === 'lg' ? 'size-12' : 'size-10'"
        aria-hidden="true"
    >
        <User :class="size === 'lg' ? 'size-6' : 'size-5'" />
    </span>
</template>
