import type { ResponseMode } from '@/types';

export const RESPONSE_MODE_ORDER: ResponseMode[] = [
    'automatic',
    'suggestion',
    'manual',
];

export const RESPONSE_MODE_LABELS: Record<ResponseMode, string> = {
    automatic: 'Automático (o agente envia)',
    suggestion: 'Sugestão (você aprova antes de enviar)',
    manual: 'Manual (você escreve)',
};
