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
import { toQueryParams, useLeadFilters } from '@/composables/useLeadFilters';
import { LEAD_STATUS_ORDER } from '@/constants/leadStatus';
import { dashboard } from '@/routes';
import { update as updateLeadStatus } from '@/routes/leads/status';
import { index as pipelineIndex } from '@/routes/pipeline';
import type { Lead, LeadFilterOptions, LeadFilters, LeadStatus } from '@/types';

const props = defineProps<{
    leads: Lead[];
    totals: Record<LeadStatus, number>;
    filters: LeadFilters;
    filterOptions: LeadFilterOptions;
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

const COLUMN_SIZE = 20;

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

// The moved card goes to the top of its new column, and both totals follow it.
function moveOnBoard(
    leads: Lead[],
    totals: Record<LeadStatus, number>,
    id: number,
    status: LeadStatus,
): { leads: Lead[]; totals: Record<LeadStatus, number> } | undefined {
    const moved = leads.find((lead) => lead.id === id);

    if (!moved || moved.status === status) {
        return;
    }

    return {
        leads: [
            { ...moved, status },
            ...leads.filter((lead) => lead.id !== id),
        ],
        totals: {
            ...totals,
            [moved.status]: totals[moved.status] - 1,
            [status]: totals[status] + 1,
        },
    };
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
const REFRESH_FAILED_MESSAGE =
    'Não foi possível atualizar o pipeline. Recarregue a página.';

// How many cards each column has been grown to. Sent with every request that
// answers with the board, so that the answer drops none of them. It only grows
// while the filters stay the same, and a column starts again with them.
let loadedByStatus: Partial<Record<LeadStatus, number>> = {};

let pendingMoves = 0;
let isStale = false;
let cancelRefresh: (() => void) | null = null;

function loadedHeaders(): Record<string, string> {
    return { 'X-Pipeline-Loaded': JSON.stringify(loadedByStatus) };
}

function cardCount(status: LeadStatus): number {
    return props.leads.filter((lead) => lead.status === status).length;
}

function growColumn(status: LeadStatus, size: number): void {
    loadedByStatus[status] = Math.max(loadedByStatus[status] ?? 0, size);
}

// Asks for the board as the filters and the loaded columns now stand. Only the
// latest request matters, so it replaces any still in flight.
function refreshBoard(): void {
    cancelRefresh?.();

    router.get(pipelineIndex().url, toQueryParams(filters), {
        only: ['leads', 'totals'],
        headers: loadedHeaders(),
        async: true,
        replace: true,
        preserveScroll: true,
        preserveState: true,
        onCancelToken: (token) => {
            cancelRefresh = token.cancel;
        },
        onHttpException: () => {
            toast.error(REFRESH_FAILED_MESSAGE);

            return false;
        },
        onNetworkError: () => {
            toast.error(REFRESH_FAILED_MESSAGE);

            return false;
        },
        onFinish: () => {
            cancelRefresh = null;
        },
    });
}

watch(
    () => JSON.stringify(toQueryParams(filters)),
    () => {
        loadedByStatus = {};
        cancelRefresh?.();

        // The answer to a move still being saved carries the earlier filters.
        isStale ||= pendingMoves > 0;
    },
);

function handleLoadMore(status: LeadStatus): void {
    growColumn(status, cardCount(status) + COLUMN_SIZE);

    // While a move is being saved, Inertia keeps the cards on screen over any
    // other answer, so the board is asked for once the moves are done.
    if (pendingMoves > 0) {
        isStale = true;

        return;
    }

    refreshBoard();
}

function reportFailedMove(): false {
    toast.error(MOVE_FAILED_MESSAGE);

    // Keeps Inertia from opening its error modal or page.
    return false;
}

function moveLead(leadId: number, newStatus: LeadStatus): void {
    LEAD_STATUS_ORDER.forEach((status) =>
        growColumn(status, cardCount(status)),
    );
    growColumn(newStatus, cardCount(newStatus) + 1);

    // Overlapping moves can be answered out of order, a request still in flight
    // would answer with what was stored before this move, and filters not yet
    // answered mean this move's answer carries the earlier ones.
    isStale ||=
        pendingMoves > 0 ||
        cancelRefresh !== null ||
        JSON.stringify(toQueryParams(props.filters)) !==
            JSON.stringify(toQueryParams(filters));
    cancelRefresh?.();
    pendingMoves++;

    router.patch(
        updateLeadStatus(leadId).url,
        { status: newStatus },
        {
            only: ['leads', 'totals'],
            headers: loadedHeaders(),
            preserveScroll: true,
            preserveState: true,
            optimistic: (page) =>
                moveOnBoard(
                    page.leads as Lead[],
                    page.totals as Record<LeadStatus, number>,
                    leadId,
                    newStatus,
                ),
            onError: reportFailedMove,
            onHttpException: reportFailedMove,
            onNetworkError: reportFailedMove,
            onFinish: () => {
                pendingMoves--;

                if (pendingMoves === 0 && isStale) {
                    isStale = false;
                    refreshBoard();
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
                :total="totals[status]"
                @load-more="handleLoadMore(status)"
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
