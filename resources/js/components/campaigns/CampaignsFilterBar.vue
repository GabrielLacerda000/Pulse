<script setup lang="ts">
import { LayoutList, Search } from '@lucide/vue';
import { useResizeObserver } from '@vueuse/core';
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue';
import type { Component } from 'vue';
import { Input } from '@/components/ui/input';
import { CAMPAIGN_STATUS_ICONS } from '@/constants/campaignStatus';
import type { CampaignFilters, CampaignStatus } from '@/types';

const props = defineProps<{
    statusCounts: Partial<Record<CampaignStatus, number>>;
}>();

const search = defineModel<CampaignFilters['search']>('search', {
    default: '',
});
const status = defineModel<CampaignFilters['status']>('status', {
    default: '',
});

const STATUS_TABS: {
    value: CampaignStatus;
    label: string;
    optional?: boolean;
}[] = [
    { value: 'running', label: 'Em andamento' },
    { value: 'draft', label: 'Rascunhos' },
    { value: 'completed', label: 'Concluídas' },
    { value: 'partial', label: 'Parciais', optional: true },
    { value: 'failed', label: 'Com falha', optional: true },
];

// Rare outcomes only get a segment once a campaign has ended that way.
const tabs = computed<
    { value: CampaignStatus | ''; label: string; icon: Component }[]
>(() => [
    { value: '', label: 'Todas', icon: LayoutList },
    ...STATUS_TABS.filter(
        (tab) =>
            !tab.optional ||
            props.statusCounts[tab.value] ||
            status.value === tab.value,
    ).map((tab) => ({
        value: tab.value,
        label: `${tab.label} ${props.statusCounts[tab.value] ?? 0}`,
        icon: CAMPAIGN_STATUS_ICONS[tab.value],
    })),
]);

const group = useTemplateRef('group');
/** Where the highlight sits; it slides from one segment to the next. */
const highlight = ref<{ left: number; width: number } | null>(null);
/** Off for the first placement, so the highlight does not slide in. */
const slides = ref(false);

function measure() {
    const active = group.value?.querySelector<HTMLElement>(
        '[aria-pressed="true"]',
    );

    highlight.value = active
        ? { left: active.offsetLeft, width: active.offsetWidth }
        : null;
}

watch([status, tabs], measure, { flush: 'post' });
useResizeObserver(group, measure);

onMounted(() => {
    measure();
    requestAnimationFrame(() => (slides.value = true));
});
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div
            ref="group"
            role="group"
            aria-label="Filtrar por situação"
            class="relative flex max-w-full gap-0.5 overflow-x-auto overflow-y-hidden"
        >
            <span
                v-if="highlight"
                aria-hidden="true"
                class="absolute inset-y-0 left-0 rounded-md bg-foreground/10"
                :class="
                    slides &&
                    'transition-[translate,width] duration-300 ease-out motion-reduce:transition-none'
                "
                :style="{
                    translate: `${highlight.left}px`,
                    width: `${highlight.width}px`,
                }"
            />
            <button
                v-for="tab in tabs"
                :key="tab.value"
                type="button"
                class="relative inline-flex min-h-10 items-center gap-2 rounded-md px-3 text-sm font-semibold whitespace-nowrap transition-colors duration-200 outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset"
                :class="
                    (status || '') === tab.value
                        ? ['text-foreground', !highlight && 'bg-foreground/10']
                        : 'text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="(status || '') === tab.value"
                @click="status = tab.value"
            >
                <component :is="tab.icon" class="size-4" aria-hidden="true" />
                {{ tab.label }}
            </button>
        </div>

        <div class="relative w-full sm:w-64">
            <Search
                class="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <Input
                v-model="search"
                type="search"
                placeholder="Buscar campanha"
                aria-label="Buscar campanha"
                class="pl-9"
            />
        </div>
    </div>
</template>
