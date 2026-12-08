import { computed, ref, toValue } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import type { DueFollowUp } from '@/types';

/**
 * Every due Follow-up starts selected. What is kept is the unchecked ones, so
 * a reload of the list preserves the user's choice.
 */
export function useFollowUpSelection(
    followUps: MaybeRefOrGetter<DueFollowUp[]>,
) {
    const unchecked = ref(new Set<number>());

    const selectedIds = computed(() =>
        toValue(followUps)
            .map((followUp) => followUp.lead_id)
            .filter((leadId) => !unchecked.value.has(leadId)),
    );

    const allSelected = computed(
        () => selectedIds.value.length === toValue(followUps).length,
    );

    function isSelected(leadId: number): boolean {
        return !unchecked.value.has(leadId);
    }

    function toggle(leadId: number, checked: boolean) {
        if (checked) {
            unchecked.value.delete(leadId);
        } else {
            unchecked.value.add(leadId);
        }
    }

    function toggleAll() {
        unchecked.value = new Set(
            allSelected.value
                ? toValue(followUps).map((followUp) => followUp.lead_id)
                : [],
        );
    }

    return { selectedIds, allSelected, isSelected, toggle, toggleAll };
}
