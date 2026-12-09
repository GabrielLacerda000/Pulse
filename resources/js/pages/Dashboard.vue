<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import DashboardAttentionRequests from '@/components/dashboard/DashboardAttentionRequests.vue';
import DashboardFailedFollowUps from '@/components/dashboard/DashboardFailedFollowUps.vue';
import DashboardFollowUps from '@/components/dashboard/DashboardFollowUps.vue';
import DashboardPendingSuggestions from '@/components/dashboard/DashboardPendingSuggestions.vue';
import DashboardRunningSend from '@/components/dashboard/DashboardRunningSend.vue';
import DashboardStalledConversations from '@/components/dashboard/DashboardStalledConversations.vue';
import DashboardWhatsAppStatus from '@/components/dashboard/DashboardWhatsAppStatus.vue';
import Heading from '@/components/Heading.vue';
import { dashboard } from '@/routes';
import type {
    ConversationListItem,
    DueFollowUp,
    FailedFollowUp,
    PendingSuggestion,
    RunningSend,
    WhatsAppStatus,
} from '@/types';

defineProps<{
    attentionRequests: ConversationListItem[];
    suggestions: PendingSuggestion[];
    followUps: DueFollowUp[];
    failedFollowUps: FailedFollowUp[];
    stalledConversations: ConversationListItem[];
    stalledAfterDays: number;
    runningSend: RunningSend | null;
    whatsapp?: WhatsAppStatus | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard',
                href: dashboard(),
            },
        ],
    },
});

usePoll(10000, {
    only: [
        'attentionRequests',
        'suggestions',
        'followUps',
        'failedFollowUps',
        'stalledConversations',
        'runningSend',
        'whatsapp',
    ],
});
</script>

<template>
    <div class="flex flex-col gap-6 p-6">
        <Head title="Dashboard" />

        <Heading title="Dashboard" description="O que precisa de você agora" />

        <div class="grid gap-4 md:grid-cols-2">
            <DashboardWhatsAppStatus :whatsapp="whatsapp" />
            <DashboardRunningSend :running-send="runningSend" />
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <DashboardAttentionRequests :conversations="attentionRequests" />
            <DashboardPendingSuggestions :suggestions="suggestions" />
            <DashboardFollowUps :follow-ups="followUps" />
            <DashboardFailedFollowUps :follow-ups="failedFollowUps" />
            <DashboardStalledConversations
                :conversations="stalledConversations"
                :after-days="stalledAfterDays"
            />
        </div>
    </div>
</template>
