<script setup lang="ts">
import { computed, useId } from 'vue';
import type { Component } from 'vue';
import { Label } from '@/components/ui/label';

/**
 * Label above, optional hint, error under the control. The control reads
 * `id`, `invalid` and `describedBy` from the default slot so the label, the
 * danger border and the screen-reader description stay wired together:
 * `<FormField v-slot="{ id, invalid, describedBy }"> <Input :id="id" :aria-invalid="invalid" :aria-describedby="describedBy" /> </FormField>`
 */
const props = defineProps<{
    label: string;
    /** Control id; generated when omitted. */
    for?: string;
    hint?: string;
    error?: string;
    /** Drawn inside the control, on the left. For single-line inputs. */
    icon?: Component;
}>();

const generatedId = useId();
const id = computed(() => props.for ?? generatedId);
const hintId = computed(() => `${id.value}-hint`);
const errorId = computed(() => `${id.value}-error`);
const invalid = computed(() => Boolean(props.error));
const describedBy = computed(
    () =>
        [props.hint ? hintId.value : null, props.error ? errorId.value : null]
            .filter(Boolean)
            .join(' ') || undefined,
);
</script>

<template>
    <div class="flex flex-col gap-1.5">
        <Label :for="id" class="text-sm font-semibold">{{ label }}</Label>
        <div v-if="icon" class="relative [&_input]:pl-10">
            <component
                :is="icon"
                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <slot :id="id" :invalid="invalid" :described-by="describedBy" />
        </div>
        <slot v-else :id="id" :invalid="invalid" :described-by="describedBy" />
        <p
            v-if="hint"
            :id="hintId"
            class="text-[13px] font-medium text-muted-foreground"
        >
            {{ hint }}
        </p>
        <p
            v-if="error"
            :id="errorId"
            class="text-[13px] font-semibold text-destructive"
        >
            {{ error }}
        </p>
    </div>
</template>
