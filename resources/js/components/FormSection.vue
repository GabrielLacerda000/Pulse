<script setup lang="ts">
/**
 * One subject of a form: title and help on the left, fields on the right
 * (stacked on small screens). Put several inside a card, followed by a
 * footer bar (`bg-secondary`, right-aligned) for the actions.
 */
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <section
        class="grid gap-4 border-b px-4 py-5 last:border-b-0 md:grid-cols-[220px_1fr] md:gap-6 md:px-6"
    >
        <div>
            <h3 class="text-lg leading-6 font-[650] tracking-tight">
                {{ title }}
            </h3>
            <p v-if="description" class="text-sm text-muted-foreground">
                {{ description }}
            </p>
        </div>
        <div class="flex min-w-0 flex-col gap-4">
            <slot />
        </div>
    </section>
</template>
