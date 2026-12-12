<script setup lang="ts">
import { Check } from '@lucide/vue';

/** Horizontal steps of a short flow; `current` is the zero-based active step. */
defineProps<{
    steps: string[];
    current: number;
}>();
</script>

<template>
    <ol aria-label="Etapas" class="flex">
        <li
            v-for="(step, index) in steps"
            :key="step"
            :aria-current="index === current ? 'step' : undefined"
            :class="[
                'flex min-w-0 flex-1 items-center gap-2.5 border-b-[3px] py-2.5 text-[15px] font-[650]',
                index === current
                    ? 'border-primary text-action-text dark:text-primary'
                    : index < current
                      ? 'border-foreground text-foreground'
                      : 'text-muted-foreground',
            ]"
        >
            <span
                aria-hidden="true"
                :class="[
                    'grid size-7 shrink-0 place-items-center rounded-full border-2 border-current text-sm',
                    index < current && 'border-foreground bg-foreground',
                ]"
            >
                <Check
                    v-if="index < current"
                    class="size-5 text-card"
                    :stroke-width="1.75"
                />
                <template v-else>{{ index + 1 }}</template>
            </span>
            <span>{{ step }}</span>
            <span v-if="index < current" class="sr-only">(concluída)</span>
        </li>
    </ol>
</template>
