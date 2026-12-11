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

export type CampaignStatusTone =
    'success' | 'attention' | 'danger' | 'action' | 'neutral';

export const CAMPAIGN_STATUS_TONES: Record<CampaignStatus, CampaignStatusTone> =
    {
        draft: 'neutral',
        running: 'action',
        completed: 'success',
        partial: 'attention',
        failed: 'danger',
    };
