<script setup lang="ts">
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

/**
 * Content panel of a page: breadcrumb bar on top, then a scrollable body on
 * the `page` colour. Pages using it set `layout: { panels: true }` so the app
 * layout does not draw its own header.
 */
withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
        title?: string;
        description?: string;
        /** Constrains the body width, e.g. `max-w-3xl` for forms. */
        bodyClass?: string;
    }>(),
    {
        breadcrumbs: () => [],
        bodyClass: 'max-w-6xl',
    },
);
</script>

<template>
    <div
        class="flex h-full min-h-0 min-w-0 flex-col overflow-hidden rounded-lg border bg-background"
    >
        <div
            class="flex min-h-[52px] shrink-0 items-center gap-2 border-b bg-card px-4 md:px-6"
        >
            <SidebarTrigger class="-ml-1" />
            <Breadcrumbs v-if="breadcrumbs.length" :breadcrumbs="breadcrumbs" />
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto">
            <div
                :class="[
                    'mx-auto flex w-full flex-col gap-4 px-4 py-6 md:px-8',
                    bodyClass,
                ]"
            >
                <div
                    v-if="title || $slots.actions"
                    class="flex flex-wrap items-center justify-between gap-4"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-3">
                            <h1
                                v-if="title"
                                class="text-2xl leading-[30px] font-[650] tracking-tight"
                            >
                                {{ title }}
                            </h1>
                            <slot name="title-badge" />
                        </div>
                        <p
                            v-if="description"
                            class="text-sm text-muted-foreground"
                        >
                            {{ description }}
                        </p>
                    </div>
                    <div
                        v-if="$slots.actions"
                        class="flex flex-wrap items-center gap-2"
                    >
                        <slot name="actions" />
                    </div>
                </div>

                <slot />
            </div>
        </div>
    </div>
</template>
