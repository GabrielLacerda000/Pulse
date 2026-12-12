<script setup lang="ts">
import { Ban, Check, Clock, Send, X } from '@lucide/vue';
import type { Component } from 'vue';
import { CAMPAIGN_RECIPIENT_STATUS_LABELS } from '@/constants/campaignRecipientStatus';
import type { CampaignRecipientStatus } from '@/types';

defineProps<{
    status: CampaignRecipientStatus;
}>();

const STATUS_STYLES: Record<
    CampaignRecipientStatus,
    { icon: Component; class: string }
> = {
    pending: { icon: Clock, class: 'text-muted-foreground' },
    processing: { icon: Send, class: 'text-action-text' },
    sent: { icon: Check, class: 'text-success' },
    failed: { icon: X, class: 'text-danger' },
    skipped: { icon: Ban, class: 'text-attention' },
};
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 whitespace-nowrap"
        :class="STATUS_STYLES[status].class"
    >
        <component
            :is="STATUS_STYLES[status].icon"
            class="size-4"
            aria-hidden="true"
        />
        {{ CAMPAIGN_RECIPIENT_STATUS_LABELS[status] }}
    </span>
</template>
