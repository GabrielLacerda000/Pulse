import type { CadenceStatus } from '@/types';

export const CADENCE_STATUS_LABELS: Record<CadenceStatus, string> = {
    active: 'Em andamento',
    replied: 'Encerrada: o lead respondeu',
    removed: 'Removido por você',
    closed: 'Encerrada: lead ganho ou perdido',
};

export const CADENCE_NOT_ENTERED_LABEL = 'Fora da cadência';
