<script setup lang="ts">
import { Badge } from '@/components/ui/badge';

defineProps<{
    title: string;
    count: number;
    emptyMessage: string;
}>();
</script>

<template>
    <section class="flex flex-col rounded-xl border border-border">
        <header
            class="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 px-4 py-3"
        >
            <div class="flex items-center gap-2">
                <h2 class="text-sm font-semibold">{{ title }}</h2>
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
        <ul v-else class="max-h-96 divide-y divide-border/60 overflow-y-auto">
            <slot />
        </ul>
    </section>
</template>
