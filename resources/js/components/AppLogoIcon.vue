<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 48 48"
        fill="none"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <rect width="48" height="48" rx="12" class="fill-primary" />
        <path
            transform="translate(0 9)"
            d="M2 22 H9 C13 22 13 8 18 8 S23 22 27 22 C30 22 30 15 33.5 15 S37 22 40 22 H46"
            class="stroke-primary-foreground"
            stroke-width="3.2"
            stroke-linecap="round"
        />
    </svg>
</template>
