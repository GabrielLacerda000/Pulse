<script setup lang="ts">
import LeadsPagination from '@/components/LeadsPagination.vue';
import { Badge } from '@/components/ui/badge';

defineProps<{
    title: string;
    count: number;
    emptyMessage: string;
    currentPage?: number;
    lastPage?: number;
}>();

defineEmits<{
    change: [page: number];
}>();
</script>

<template>
    <section class="flex flex-col overflow-hidden rounded-lg border bg-card">
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3"
        >
            <div class="flex items-center gap-2">
                <h2 class="text-base font-semibold">{{ title }}</h2>
                <Badge variant="secondary">{{ count }}</Badge>
            </div>
            <slot name="action" />
        </header>

        <p
            v-if="count === 0"
            class="px-4 py-8 text-center text-sm text-muted-foreground"
        >
            {{ emptyMessage }}
        </p>
        <!-- Keyed by page, so a new one starts scrolled to the top. -->
        <ul v-else :key="currentPage" class="max-h-96 divide-y overflow-y-auto">
            <slot />
        </ul>

        <LeadsPagination
            v-if="currentPage && lastPage && lastPage > 1"
            class="border-t px-4 py-3"
            :current-page="currentPage"
            :last-page="lastPage"
            @change="$emit('change', $event)"
        />
    </section>
</template>
