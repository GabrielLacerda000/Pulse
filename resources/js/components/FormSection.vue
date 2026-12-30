<script setup lang="ts">
/**
 * One subject of a form: title and help above its fields. Put several inside a
 * card, followed by a `CardFooterBar` for the actions.
 */
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <section class="flex flex-col gap-4 border-b px-6 py-5 last:border-b-0">
        <div class="flex flex-col gap-1">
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
