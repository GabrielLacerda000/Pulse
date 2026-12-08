import { computed, toValue } from 'vue';
import type { MaybeRefOrGetter } from 'vue';
import {
    CADENCE_NOT_ENTERED_LABEL,
    CADENCE_STATUS_LABELS,
} from '@/constants/cadenceStatus';
import type { LeadCadence } from '@/types';

const BUSINESS_TIMEZONE = 'America/Sao_Paulo';

const instantFormatter = new Intl.DateTimeFormat('pt-BR', {
    timeZone: BUSINESS_TIMEZONE,
});

function formatInstant(value: string | null): string {
    return value ? instantFormatter.format(new Date(value)) : '—';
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
                value: formatInstant(state.first_contact_at),
            },
            {
                label: 'Último contato',
                value: formatInstant(state.last_contact_at),
            },
            {
                label: 'Próximo follow-up',
                value: formatDay(state.next_follow_up_on),
            },
        ];
    });
}
