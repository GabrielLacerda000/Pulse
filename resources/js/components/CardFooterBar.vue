<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/** Action bar closing a card; right-aligned unless a `justify-*` class says so. */
const props = defineProps<{
    class?: HTMLAttributes['class'];
}>();
</script>

<template>
    <div
        :class="
            cn(
                'flex flex-wrap justify-end gap-2.5 border-t px-6 py-4',
                props.class,
            )
        "
    >
        <slot />
    </div>
</template>
