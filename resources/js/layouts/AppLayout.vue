<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItem } from '@/types';

const { breadcrumbs = [], panels = false } = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
    panels?: boolean;
}>();
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs" :panels="panels">
        <slot />
    </AppLayout>
</template>
