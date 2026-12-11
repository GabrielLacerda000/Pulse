import type { CampaignRecipientStatus } from '@/types';

export const CAMPAIGN_RECIPIENT_STATUS_LABELS: Record<
    CampaignRecipientStatus,
    string
> = {
    pending: 'Pendente',
    processing: 'Enviando',
    sent: 'Enviada',
    failed: 'Falhou',
    skipped: 'Ignorada (opt-out)',
};

export const CAMPAIGN_RECIPIENT_STATUS_BADGE_CLASSES: Record<
    CampaignRecipientStatus,
    string
> = {
    pending: 'bg-stage-novo-soft text-stage-novo',
    processing: 'bg-stage-contatado-soft text-stage-contatado',
    sent: 'bg-success-soft text-success',
    failed: 'bg-danger-soft text-danger',
    skipped: 'bg-muted text-muted-foreground',
};
