<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { SortableEvent } from 'vue-draggable-plus';
import CloseCadenceDialog from '@/components/cadence/CloseCadenceDialog.vue';
import LeadsFilterBar from '@/components/leads/LeadsFilterBar.vue';
import PageFrame from '@/components/PageFrame.vue';
import PipelineColumn from '@/components/pipeline/PipelineColumn.vue';
import { useCadenceClosingConfirmation } from '@/composables/useCadenceClosingConfirmation';
import { useLeadFilters } from '@/composables/useLeadFilters';
import { usePipelineBoard } from '@/composables/usePipelineBoard';
import { LEAD_STATUS_ORDER } from '@/constants/leadStatus';
import { dashboard } from '@/routes';
import { index as pipelineIndex } from '@/routes/pipeline';
import type { Lead, LeadFilterOptions, LeadFilters, LeadStatus } from '@/types';

const props = defineProps<{
    leads: Lead[];
    totals: Record<LeadStatus, number>;
    filters: LeadFilters;
    filterOptions: LeadFilterOptions;
    columnSize: number;
}>();

const { filters } = useLeadFilters(props.filters, {
    url: pipelineIndex().url,
    only: ['leads', 'totals', 'filters'],
});

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Pipeline', href: pipelineIndex() },
];

defineOptions({
    layout: { panels: true },
});

const scrollContainer = ref<HTMLElement | null>(null);
const isDragScrolling = ref(false);
let dragStartX = 0;
let dragStartScrollLeft = 0;

function startDragScroll(event: MouseEvent): void {
    if (!scrollContainer.value || event.button !== 0) {
        return;
    }

    if ((event.target as HTMLElement).closest('[data-lead-id]')) {
        return;
    }

    isDragScrolling.value = true;
    dragStartX = event.clientX;
    dragStartScrollLeft = scrollContainer.value.scrollLeft;
}

function handleDragScroll(event: MouseEvent): void {
    if (!isDragScrolling.value || !scrollContainer.value) {
        return;
    }

    event.preventDefault();
    scrollContainer.value.scrollLeft =
        dragStartScrollLeft - (event.clientX - dragStartX);
}

function endDragScroll(): void {
    isDragScrolling.value = false;
}

const { leadsByStatus, resetColumns, loadMore, moveLead } = usePipelineBoard({
    leads: () => props.leads,
    filters,
    appliedFilters: () => props.filters,
    columnSize: props.columnSize,
});

const { pendingMove, requestMove, confirmMove, cancelMove } =
    useCadenceClosingConfirmation({
        apply: moveLead,
        // The drag already moved the card, so put it back.
        discard: resetColumns,
    });

function handleLeadDropped(newStatus: LeadStatus, event: SortableEvent): void {
    const leadId = Number(event.item.dataset.leadId);
    const lead = props.leads.find((candidate) => candidate.id === leadId);

    if (lead) {
        requestMove(lead, newStatus);
    }
}
</script>

<template>
    <Head title="Pipeline" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Pipeline"
        description="Arraste os leads entre as etapas para atualizar o status comercial"
        body-class="max-w-none"
    >
        <LeadsFilterBar
            v-model:search="filters.search"
            v-model:status="filters.status"
            v-model:category="filters.category"
            v-model:city="filters.city"
            v-model:phone="filters.phone"
            :filter-options="filterOptions"
        />

        <div
            ref="scrollContainer"
            :class="[
                'scrollbar-hide flex cursor-grab gap-4 overflow-x-auto pb-2',
                isDragScrolling && 'cursor-grabbing select-none',
            ]"
            @mousedown="startDragScroll"
            @mousemove="handleDragScroll"
            @mouseup="endDragScroll"
            @mouseleave="endDragScroll"
        >
            <PipelineColumn
                v-for="status in LEAD_STATUS_ORDER"
                :key="status"
                :status="status"
                v-model="leadsByStatus[status]"
                :total="totals[status]"
                @load-more="loadMore(status)"
                @lead-dropped="(event) => handleLeadDropped(status, event)"
            />
        </div>

        <CloseCadenceDialog
            :move="pendingMove"
            @confirm="confirmMove"
            @cancel="cancelMove"
        />
    </PageFrame>
</template>
