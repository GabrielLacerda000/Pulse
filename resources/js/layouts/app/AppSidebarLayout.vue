<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { Toaster } from '@/components/ui/sonner';
import type { BreadcrumbItem } from '@/types';

type Props = {
    breadcrumbs?: BreadcrumbItem[];
    /** The page draws its own panels over the background, without a header. */
    panels?: boolean;
};

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    panels: false,
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent
            variant="sidebar"
            :class="
                panels
                    ? 'h-svh min-w-0 overflow-hidden bg-transparent! p-2 md:h-[calc(100svh-1rem)] md:border-0! md:p-0'
                    : 'overflow-x-hidden'
            "
        >
            <AppSidebarHeader v-if="!panels" :breadcrumbs="breadcrumbs" />
            <slot />
        </AppContent>
        <Toaster />
    </AppShell>
</template>
