<script setup lang="ts">
import type { Component } from 'vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import { Badge } from '@/components/ui/badge';

defineProps<{
    title: string;
    description: string;
    icon: Component;
    /** Colours the icon while the list has something in it. */
    tone?: 'attention' | 'danger';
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
    <section class="flex flex-col gap-3 rounded-lg border bg-card p-4">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex min-w-0 items-center gap-3">
                <span
                    :class="[
                        'flex size-9 shrink-0 items-center justify-center rounded-full',
                        count > 0 && tone === 'attention'
                            ? 'bg-attention-soft text-attention'
                            : count > 0 && tone === 'danger'
                              ? 'bg-danger-soft text-danger'
                              : 'bg-accent text-action-text',
                    ]"
                >
                    <component
                        :is="icon"
                        class="size-[18px]"
                        :stroke-width="1.75"
                        aria-hidden="true"
                    />
                </span>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-semibold">{{ title }}</h3>
                        <Badge variant="secondary">{{ count }}</Badge>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
            </div>
            <slot name="action" />
        </header>

        <p
            v-if="count === 0"
            class="flex min-h-24 flex-1 items-center justify-center rounded-lg bg-muted px-4 py-6 text-center text-sm text-muted-foreground"
        >
            {{ emptyMessage }}
        </p>
        <!-- Keyed by page, so a new one starts scrolled to the top. -->
        <ul
            v-else
            :key="currentPage"
            class="flex max-h-96 flex-col gap-2 overflow-y-auto *:shrink-0 *:overflow-hidden *:rounded-lg *:border"
        >
            <slot />
        </ul>

        <LeadsPagination
            v-if="currentPage && lastPage && lastPage > 1"
            class="mt-auto"
            :current-page="currentPage"
            :last-page="lastPage"
            @change="$emit('change', $event)"
        />
    </section>
</template>
