import type { LeadStatus } from '@/types';

export const LEAD_STATUS_ORDER: LeadStatus[] = [
    'new',
    'contacted',
    'conversation',
    'meeting',
    'proposal',
    'won',
    'lost',
];

/** Winning or losing a Lead closes it, which ends its Cadence. */
export function isClosedStatus(status: LeadStatus): boolean {
    return status === 'won' || status === 'lost';
}

export const LEAD_STATUS_LABELS: Record<LeadStatus, string> = {
    new: 'Novo',
    contacted: 'Contatado',
    conversation: 'Em conversa',
    meeting: 'Reunião',
    proposal: 'Proposta',
    won: 'Ganho',
    lost: 'Perdido',
};

export const LEAD_STATUS_BADGE_CLASSES: Record<LeadStatus, string> = {
    new: 'bg-stage-novo-soft text-stage-novo',
    contacted: 'bg-stage-contatado-soft text-stage-contatado',
    conversation: 'bg-stage-conversa-soft text-stage-conversa',
    meeting: 'bg-stage-reuniao-soft text-stage-reuniao',
    proposal: 'bg-stage-proposta-soft text-stage-proposta',
    won: 'bg-stage-ganho-soft text-stage-ganho',
    lost: 'bg-stage-perdido-soft text-stage-perdido',
};

/** Pipeline column header: stage-coloured label over a 3px stage rule. */
export const LEAD_STATUS_COLUMN_CLASSES: Record<LeadStatus, string> = {
    new: 'border-stage-novo text-stage-novo',
    contacted: 'border-stage-contatado text-stage-contatado',
    conversation: 'border-stage-conversa text-stage-conversa',
    meeting: 'border-stage-reuniao text-stage-reuniao',
    proposal: 'border-stage-proposta text-stage-proposta',
    won: 'border-stage-ganho text-stage-ganho',
    lost: 'border-stage-perdido text-stage-perdido',
};
