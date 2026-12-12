<script setup lang="ts">
import CardFooterBar from '@/components/CardFooterBar.vue';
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

        <CardFooterBar v-if="$slots.footer">
            <slot name="footer" />
        </CardFooterBar>
    </div>
</template>
