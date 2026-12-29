import { shallowRef } from 'vue';
import { isClosedStatus } from '@/constants/leadStatus';
import type { Lead, LeadStatus } from '@/types';

export type StatusMove = {
    leadId: number;
    companyName: string;
    status: LeadStatus;
};

type MovedLead = Pick<
    Lead,
    'id' | 'company_name' | 'status' | 'has_active_cadence'
>;

/**
 * Holds a move that would end an active Cadence until the User confirms it.
 * Any other move is applied at once.
 */
export function useCadenceClosingConfirmation({
    apply,
    discard,
}: {
    apply: (leadId: number, status: LeadStatus) => void;
    discard?: () => void;
}) {
    const pendingMove = shallowRef<StatusMove | null>(null);

    function requestMove(lead: MovedLead, status: LeadStatus): void {
        if (!isClosedStatus(status) || !lead.has_active_cadence) {
            apply(lead.id, status);

            return;
        }

        pendingMove.value = {
            leadId: lead.id,
            companyName: lead.company_name,
            status,
        };
    }

    function confirmMove(): void {
        const move = pendingMove.value;
        pendingMove.value = null;

        if (move) {
            apply(move.leadId, move.status);
        }
    }

    function cancelMove(): void {
        pendingMove.value = null;
        discard?.();
    }

    return { pendingMove, requestMove, confirmMove, cancelMove };
}
