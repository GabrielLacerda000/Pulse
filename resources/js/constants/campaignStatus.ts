import {
    CircleAlert,
    CircleCheck,
    CircleX,
    PencilLine,
    Send,
} from '@lucide/vue';
import type { Component } from 'vue';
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
    running: 'Enviando',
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

export const CAMPAIGN_STATUS_ICONS: Record<CampaignStatus, Component> = {
    draft: PencilLine,
    running: Send,
    completed: CircleCheck,
    partial: CircleAlert,
    failed: CircleX,
};
