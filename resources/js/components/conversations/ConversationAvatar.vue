<script setup lang="ts">
import { User } from '@lucide/vue';
import { computed } from 'vue';
import { useInitials } from '@/composables/useInitials';

const props = withDefaults(
    defineProps<{
        /** The contact's name; without one, a generic person is shown. */
        name?: string | null;
        size?: 'sm' | 'md' | 'lg';
    }>(),
    { name: null, size: 'md' },
);

const { getInitials } = useInitials();

const initials = computed(() => (props.name ? getInitials(props.name) : ''));
</script>

<template>
    <span
        class="flex shrink-0 items-center justify-center rounded-full border border-border bg-muted font-bold text-foreground"
        :class="{
            'size-8 text-xs': size === 'sm',
            'size-10 text-sm': size === 'md',
            'size-16 text-xl': size === 'lg',
        }"
        aria-hidden="true"
    >
        <template v-if="initials">{{ initials }}</template>
        <User v-else class="size-1/2 text-muted-foreground" />
    </span>
</template>
