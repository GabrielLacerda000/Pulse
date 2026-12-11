<script setup lang="ts">
/** Muted label on the left, semibold value on the right (or the default slot). */
defineProps<{
    label: string;
    value?: string | number | null;
}>();
</script>

<template>
    <div class="flex justify-between gap-4 py-1.5 text-sm">
        <dt class="text-muted-foreground">{{ label }}</dt>
        <dd class="min-w-0 text-right font-semibold break-words">
            <slot>{{ value ?? '—' }}</slot>
        </dd>
    </div>
</template>
