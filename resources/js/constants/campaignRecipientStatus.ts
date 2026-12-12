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
