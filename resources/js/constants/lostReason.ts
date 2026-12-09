import type { LostReason } from '@/types';

export const LOST_REASON_LABELS: Record<LostReason, string> = {
    no_reply: 'Sem resposta',
    opt_out: 'Pediu para não receber mensagens',
};
