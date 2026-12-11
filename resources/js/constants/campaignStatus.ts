import type { StatusPillTone } from '@/components/StatusPill.vue';
import type { CampaignStatus } from '@/types';

export const CAMPAIGN_STATUS_ORDER: CampaignStatus[] = [
    'draft',
    'running',
    'completed',
    'partial',
    'failed',
];

export const CAMPAIGN_STATUS_LABELS: Record<CampaignStatus, string> = {
    draft: 'Rascunho',
    running: 'Em andamento',
    completed: 'Concluída',
    partial: 'Sucesso parcial',
    failed: 'Falhou',
};

export const CAMPAIGN_STATUS_TONES: Record<CampaignStatus, StatusPillTone> = {
    draft: 'neutral',
    running: 'action',
    completed: 'success',
    partial: 'attention',
    failed: 'danger',
};
