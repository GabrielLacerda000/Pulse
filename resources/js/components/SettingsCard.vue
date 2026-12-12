<script setup lang="ts">
import FormSection from '@/components/FormSection.vue';

/**
 * One section of a settings page: a form card with title and help, the content,
 * and an optional footer bar for the actions. To submit, wrap the card in the
 * `<Form>` so the footer button stays inside it.
 */
defineProps<{
    title: string;
    description?: string;
}>();
</script>

<template>
    <div class="overflow-hidden rounded-lg border bg-card">
        <FormSection :title="title" :description="description">
            <slot />
        </FormSection>

        <div
            v-if="$slots.footer"
            class="flex flex-wrap justify-end gap-2 border-t bg-secondary px-4 py-3.5 md:px-6"
        >
            <slot name="footer" />
        </div>
    </div>
</template>
