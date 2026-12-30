import type {
    CampaignRecipientSkipReason,
    CampaignRecipientStatus,
} from '@/types';

export const CAMPAIGN_RECIPIENT_STATUS_LABELS: Record<
    CampaignRecipientStatus,
    string
> = {
    pending: 'Pendente',
    processing: 'Enviando',
    sent: 'Enviada',
    failed: 'Falhou',
    unconfirmed: 'Não confirmada',
    skipped: 'Ignorada',
};

export const CAMPAIGN_RECIPIENT_SKIP_REASON_LABELS: Record<
    CampaignRecipientSkipReason,
    string
> = {
    opt_out: 'opt-out',
    repeated_number: 'número repetido',
    phone_changed: 'número alterado',
};
