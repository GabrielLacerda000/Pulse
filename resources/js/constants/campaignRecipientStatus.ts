import type { StatusPillTone } from '@/components/StatusPill.vue';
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

export const CAMPAIGN_RECIPIENT_STATUS_TONES: Record<
    CampaignRecipientStatus,
    StatusPillTone
> = {
    pending: 'neutral',
    processing: 'action',
    sent: 'success',
    failed: 'danger',
    skipped: 'attention',
};
