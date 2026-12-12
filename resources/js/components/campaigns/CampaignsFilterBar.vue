<script setup lang="ts">
import { Search } from '@lucide/vue';
import { computed } from 'vue';
import { Input } from '@/components/ui/input';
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

const TABS: { value: CampaignStatus; label: string; optional?: boolean }[] = [
    { value: 'running', label: 'Em andamento' },
    { value: 'draft', label: 'Rascunhos' },
    { value: 'completed', label: 'Concluídas' },
    { value: 'partial', label: 'Parciais', optional: true },
    { value: 'failed', label: 'Com falha', optional: true },
];

// Rare outcomes only get a segment once a campaign has ended that way.
const tabs = computed(() =>
    TABS.filter(
        (tab) =>
            !tab.optional ||
            props.statusCounts[tab.value] ||
            status.value === tab.value,
    ),
);

function segmentClass(active: boolean): string {
    return active
        ? 'bg-card text-foreground ring-1 ring-input'
        : 'text-muted-foreground hover:text-foreground';
}
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div
            role="group"
            aria-label="Filtrar por situação"
            class="flex max-w-full gap-0.5 overflow-x-auto rounded-md bg-secondary p-[3px]"
        >
            <button
                type="button"
                class="min-h-10 rounded-sm px-3 text-sm font-semibold whitespace-nowrap"
                :class="segmentClass(!status)"
                :aria-pressed="!status"
                @click="status = ''"
            >
                Todas
            </button>
            <button
                v-for="tab in tabs"
                :key="tab.value"
                type="button"
                class="min-h-10 rounded-sm px-3 text-sm font-semibold whitespace-nowrap"
                :class="segmentClass(status === tab.value)"
                :aria-pressed="status === tab.value"
                @click="status = tab.value"
            >
                {{ tab.label }} {{ statusCounts[tab.value] ?? 0 }}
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
