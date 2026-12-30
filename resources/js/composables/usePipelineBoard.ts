import { router } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';
import { toast } from 'vue-sonner';
import { toQueryParams } from '@/composables/useLeadFilters';
import { LEAD_STATUS_ORDER } from '@/constants/leadStatus';
import { update as updateLeadStatus } from '@/routes/leads/status';
import { index as pipelineIndex } from '@/routes/pipeline';
import type { Lead, LeadFilters, LeadStatus } from '@/types';

const MOVE_FAILED_MESSAGE = 'Não foi possível mover o lead. Tente novamente.';
const REFRESH_FAILED_MESSAGE =
    'Não foi possível atualizar o pipeline. Recarregue a página.';

function groupLeadsByStatus(leads: Lead[]): Record<LeadStatus, Lead[]> {
    return Object.fromEntries(
        LEAD_STATUS_ORDER.map((status) => [
            status,
            leads.filter((lead) => lead.status === status),
        ]),
    ) as Record<LeadStatus, Lead[]>;
}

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

// Keeps Inertia from opening its error modal or page.
function reportFailure(message: string): () => false {
    return () => {
        toast.error(message);

        return false;
    };
}

/**
 * Keeps the board's columns in step with the server while cards are moved, more
 * of them are loaded and the filters change.
 */
export function usePipelineBoard({
    leads,
    filters,
    appliedFilters,
    columnSize,
}: {
    leads: () => Lead[];
    /** As the filter bar now stands. */
    filters: LeadFilters;
    /** As the board on screen was answered. */
    appliedFilters: () => LeadFilters;
    columnSize: number;
}) {
    const leadsByStatus = reactive<Record<LeadStatus, Lead[]>>(
        groupLeadsByStatus(leads()),
    );

    /** Puts every card back where the server last said it is. */
    function resetColumns(): void {
        Object.assign(leadsByStatus, groupLeadsByStatus(leads()));
    }

    watch(leads, resetColumns);

    // How many cards each column has been grown to. Sent with every request that
    // answers with the board, so that the answer drops none of them. It only
    // grows while the filters stay the same, and a column starts again with them.
    let loadedByStatus: Partial<Record<LeadStatus, number>> = {};

    let pendingMoves = 0;
    let isStale = false;
    let cancelRefresh: (() => void) | null = null;

    const filterQuery = (value: LeadFilters) =>
        JSON.stringify(toQueryParams(value));

    function loadedHeaders(): Record<string, string> {
        return { 'X-Pipeline-Loaded': JSON.stringify(loadedByStatus) };
    }

    function cardCount(status: LeadStatus): number {
        return leads().filter((lead) => lead.status === status).length;
    }

    function growColumn(status: LeadStatus, size: number): void {
        loadedByStatus[status] = Math.max(loadedByStatus[status] ?? 0, size);
    }

    // Asks for the board as the filters and the loaded columns now stand. Only
    // the latest request matters, so it replaces any still in flight.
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
            onHttpException: reportFailure(REFRESH_FAILED_MESSAGE),
            onNetworkError: reportFailure(REFRESH_FAILED_MESSAGE),
            onFinish: () => {
                cancelRefresh = null;
            },
        });
    }

    watch(
        () => filterQuery(filters),
        () => {
            loadedByStatus = {};
            cancelRefresh?.();

            // The answer to a move still being saved carries the earlier filters.
            isStale ||= pendingMoves > 0;
        },
    );

    function loadMore(status: LeadStatus): void {
        growColumn(status, cardCount(status) + columnSize);

        // While a move is being saved, Inertia keeps the cards on screen over
        // any other answer, so the board is asked for once the moves are done.
        if (pendingMoves > 0) {
            isStale = true;

            return;
        }

        refreshBoard();
    }

    function moveLead(leadId: number, newStatus: LeadStatus): void {
        LEAD_STATUS_ORDER.forEach((status) =>
            growColumn(status, cardCount(status)),
        );
        growColumn(newStatus, cardCount(newStatus) + 1);

        // Overlapping moves can be answered out of order, a request still in
        // flight would answer with what was stored before this move, and filters
        // not yet answered mean this move's answer carries the earlier ones.
        isStale ||=
            pendingMoves > 0 ||
            cancelRefresh !== null ||
            filterQuery(appliedFilters()) !== filterQuery(filters);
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
                onError: reportFailure(MOVE_FAILED_MESSAGE),
                onHttpException: reportFailure(MOVE_FAILED_MESSAGE),
                onNetworkError: reportFailure(MOVE_FAILED_MESSAGE),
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

    return { leadsByStatus, resetColumns, loadMore, moveLead };
}
