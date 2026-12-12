<script setup lang="ts">
import StatusPill from '@/components/StatusPill.vue';
import {
    CAMPAIGN_STATUS_ICONS,
    CAMPAIGN_STATUS_LABELS,
    CAMPAIGN_STATUS_TONES,
} from '@/constants/campaignStatus';
import type { CampaignStatus } from '@/types';

defineProps<{
    status: CampaignStatus;
}>();
</script>

<template>
    <StatusPill
        :tone="CAMPAIGN_STATUS_TONES[status]"
        :icon="CAMPAIGN_STATUS_ICONS[status]"
    >
        {{ CAMPAIGN_STATUS_LABELS[status] }}
    </StatusPill>
</template>
