import type { BadgeVariants } from '@/components/ui/badge';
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

export const CAMPAIGN_STATUS_VARIANTS: Record<
    CampaignStatus,
    NonNullable<BadgeVariants['variant']>
> = {
    draft: 'secondary',
    running: 'outline',
    completed: 'default',
    partial: 'outline',
    failed: 'destructive',
};

export const CAMPAIGN_STATUS_CLASSES: Partial<Record<CampaignStatus, string>> =
    {
        completed: 'border-transparent bg-success-soft text-success',
        partial: 'border-transparent bg-attention-soft text-attention',
    };
