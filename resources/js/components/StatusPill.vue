<script lang="ts">
export type StatusPillTone =
    'success' | 'attention' | 'danger' | 'action' | 'neutral';
</script>

<script setup lang="ts">
import { computed } from 'vue';

type Tone = StatusPillTone;

/**
 * Rounded status label with a dot. The text always carries the meaning; the
 * tone only reinforces it. For lead stages use `LeadStatusBadge`.
 */
const props = withDefaults(
    defineProps<{
        tone?: Tone;
    }>(),
    { tone: 'neutral' },
);

const toneClasses: Record<Tone, string> = {
    success: 'bg-success-soft text-foreground',
    attention: 'bg-attention-soft text-attention',
    danger: 'bg-danger-soft text-danger',
    action: 'bg-accent text-action-text',
    neutral: 'bg-secondary text-foreground',
};
const dotClasses: Record<Tone, string> = {
    success: 'bg-success',
    attention: 'bg-attention',
    danger: 'bg-danger',
    action: 'bg-primary',
    neutral: 'bg-muted-foreground',
};

const toneClass = computed(() => toneClasses[props.tone]);
const dotClass = computed(() => dotClasses[props.tone]);
</script>

<template>
    <span
        :class="[
            'inline-flex min-h-7 w-fit items-center gap-2 rounded-full border px-3 text-[13px] font-semibold whitespace-nowrap',
            toneClass,
        ]"
    >
        <span :class="['size-2 rounded-full', dotClass]" aria-hidden="true" />
        <slot />
    </span>
</template>
