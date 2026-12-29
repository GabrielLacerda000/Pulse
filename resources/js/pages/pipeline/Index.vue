<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import type { SortableEvent } from 'vue-draggable-plus';
import { toast } from 'vue-sonner';
import CloseCadenceDialog from '@/components/cadence/CloseCadenceDialog.vue';
import LeadsFilterBar from '@/components/leads/LeadsFilterBar.vue';
import PageFrame from '@/components/PageFrame.vue';
import PipelineColumn from '@/components/pipeline/PipelineColumn.vue';
import { useCadenceClosingConfirmation } from '@/composables/useCadenceClosingConfirmation';
import { useLeadFilters } from '@/composables/useLeadFilters';
import { LEAD_STATUS_ORDER } from '@/constants/leadStatus';
import { dashboard } from '@/routes';
import { update as updateLeadStatus } from '@/routes/leads/status';
import { index as pipelineIndex } from '@/routes/pipeline';
import type { Lead, LeadFilterOptions, LeadFilters, LeadStatus } from '@/types';

const props = defineProps<{
    leads: Lead[];
    filters: LeadFilters;
    filterOptions: LeadFilterOptions;
}>();

const { filters } = useLeadFilters(props.filters, {
    url: pipelineIndex().url,
    only: ['leads', 'filters'],
});

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Pipeline', href: pipelineIndex() },
];

defineOptions({
    layout: { panels: true },
});

function groupLeadsByStatus(leads: Lead[]): Record<LeadStatus, Lead[]> {
    return Object.fromEntries(
        LEAD_STATUS_ORDER.map((status) => [
            status,
            leads.filter((lead) => lead.status === status),
        ]),
    ) as Record<LeadStatus, Lead[]>;
}

const leadsByStatus = reactive<Record<LeadStatus, Lead[]>>(
    groupLeadsByStatus(props.leads),
);

watch(
    () => props.leads,
    (leads) => {
        Object.assign(leadsByStatus, groupLeadsByStatus(leads));
    },
);

function moveToTop(leads: Lead[], id: number, status: LeadStatus): Lead[] {
    const moved = leads.find((lead) => lead.id === id);

    if (!moved) {
        return leads;
    }

    return [{ ...moved, status }, ...leads.filter((lead) => lead.id !== id)];
}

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

const MOVE_FAILED_MESSAGE = 'Não foi possível mover o lead. Tente novamente.';
const RESYNC_FAILED_MESSAGE =
    'Não foi possível atualizar o pipeline. Recarregue a página.';

let pendingMoves = 0;
let movesOverlapped = false;
let cancelResync: (() => void) | null = null;

// Overlapping moves can be answered out of order, so an older answer may be the
// last one applied. Once they all finish, ask the server what it really stored.
function resyncLeads(): void {
    router.reload({
        only: ['leads'],
        onCancelToken: (token) => {
            cancelResync = token.cancel;
        },
        onHttpException: () => {
            toast.error(RESYNC_FAILED_MESSAGE);

            return false;
        },
        onNetworkError: () => {
            toast.error(RESYNC_FAILED_MESSAGE);

            return false;
        },
        onFinish: () => {
            cancelResync = null;
        },
    });
}

function reportFailedMove(): false {
    toast.error(MOVE_FAILED_MESSAGE);

    // Keeps Inertia from opening its error modal or page.
    return false;
}

function moveLead(leadId: number, newStatus: LeadStatus): void {
    // A resync still in flight would answer with what was stored before this move.
    movesOverlapped ||= pendingMoves > 0 || cancelResync !== null;
    cancelResync?.();
    pendingMoves++;

    router.patch(
        updateLeadStatus(leadId).url,
        { status: newStatus },
        {
            only: ['leads'],
            preserveScroll: true,
            preserveState: true,
            optimistic: (page) => ({
                leads: moveToTop(page.leads as Lead[], leadId, newStatus),
            }),
            onError: reportFailedMove,
            onHttpException: reportFailedMove,
            onNetworkError: reportFailedMove,
            onFinish: () => {
                pendingMoves--;

                if (pendingMoves === 0 && movesOverlapped) {
                    movesOverlapped = false;
                    resyncLeads();
                }
            },
        },
    );
}

const { pendingMove, requestMove, confirmMove, cancelMove } =
    useCadenceClosingConfirmation({
        apply: moveLead,
        // The drag already moved the card, so put it back.
        discard: () =>
            Object.assign(leadsByStatus, groupLeadsByStatus(props.leads)),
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
