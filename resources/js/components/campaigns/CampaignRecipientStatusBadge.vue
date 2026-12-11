<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import {
    CAMPAIGN_RECIPIENT_STATUS_LABELS,
    CAMPAIGN_RECIPIENT_STATUS_TONES,
} from '@/constants/campaignRecipientStatus';
import type { CampaignRecipientStatus } from '@/types';

defineProps<{
    status: CampaignRecipientStatus;
}>();
</script>

<template>
    <StatusPill :tone="CAMPAIGN_RECIPIENT_STATUS_TONES[status]">
        {{ CAMPAIGN_RECIPIENT_STATUS_LABELS[status] }}
    </StatusPill>
</template>
