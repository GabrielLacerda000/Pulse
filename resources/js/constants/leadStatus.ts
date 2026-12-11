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
