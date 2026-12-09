import { computed, toValue } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import {
    CADENCE_NOT_ENTERED_LABEL,
    CADENCE_STATUS_LABELS,
} from '@/constants/cadenceStatus';
import type { LeadCadence } from '@/types';

function formatInstant(value: string | null, timeZone: string): string {
    return value
        ? new Intl.DateTimeFormat('pt-BR', { timeZone }).format(new Date(value))
        : '—';
}

/** A calendar day, so it is not shifted by any time zone. */
export function formatDay(value: string | null): string {
    return value ? value.split('-').reverse().join('/') : '—';
}

export function useCadenceSummary(cadence: MaybeRefOrGetter<LeadCadence>) {
    return computed(() => {
        const state = toValue(cadence);

        return [
            {
                label: 'Situação',
                value: state.status
                    ? CADENCE_STATUS_LABELS[state.status]
                    : CADENCE_NOT_ENTERED_LABEL,
            },
            {
                label: 'Etapa atual',
                value: state.current_step
                    ? `${state.current_step} de ${state.total_steps}`
                    : '—',
            },
            {
                label: 'Primeiro contato',
                value: formatInstant(state.first_contact_at, state.timezone),
            },
            {
                label: 'Último contato',
                value: formatInstant(state.last_contact_at, state.timezone),
            },
            {
                label: 'Próximo follow-up',
                value: formatDay(state.next_follow_up_on),
            },
        ];
    });
}
