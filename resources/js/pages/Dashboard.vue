<script setup lang="ts">
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed } from 'vue';
import DashboardAttentionRequests from '@/components/dashboard/DashboardAttentionRequests.vue';
import DashboardFailedFollowUps from '@/components/dashboard/DashboardFailedFollowUps.vue';
import DashboardFollowUps from '@/components/dashboard/DashboardFollowUps.vue';
import DashboardPendingSuggestions from '@/components/dashboard/DashboardPendingSuggestions.vue';
import DashboardRunningSend from '@/components/dashboard/DashboardRunningSend.vue';
import DashboardStalledConversations from '@/components/dashboard/DashboardStalledConversations.vue';
import DashboardWhatsAppStatus from '@/components/dashboard/DashboardWhatsAppStatus.vue';
import PageFrame from '@/components/PageFrame.vue';
import { dashboard } from '@/routes';
import type {
    ConversationListItem,
    DueFollowUp,
    FailedFollowUp,
    Paginated,
    PendingSuggestion,
    RunningSend,
    WhatsAppStatus,
} from '@/types';

const props = defineProps<{
    attentionRequests: Paginated<ConversationListItem>;
    suggestions: Paginated<PendingSuggestion>;
    followUps: DueFollowUp[];
    failedFollowUps: FailedFollowUp[];
    stalledConversations: Paginated<ConversationListItem>;
    stalledAfterDays: number;
    runningSend: RunningSend | null;
    whatsapp?: WhatsAppStatus | null;
}>();

const page = usePage();

const breadcrumbs = [{ title: 'Dashboard', href: dashboard() }];

const summary = computed(() => [
    {
        label: 'Precisam de você',
        value: props.attentionRequests.total,
        attention: props.attentionRequests.total > 0,
    },
    { label: 'Sugestões para aprovar', value: props.suggestions.total },
    { label: 'Follow-ups de hoje', value: props.followUps.length },
    {
        label: 'Follow-ups com falha',
        value: props.failedFollowUps.length,
        danger: props.failedFollowUps.length > 0,
    },
]);

defineOptions({
    layout: { panels: true },
});

const poll = usePoll(10000, {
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

// Pages asked for and not yet shown, by query parameter.
let turningPages: Record<string, number> = {};

/**
 * A refresh that is in flight, or starts before the URL has changed, asks for
 * the old page and would bring it back, so none runs while a page turns. That
 * cancels an unanswered turn too, which the next one therefore carries along.
 */
function turnPage(pageName: string, number: number) {
    turningPages[pageName] = number;

    router.cancelAll({ sync: false, prefetch: false });
    poll.stop();

    router.reload({
        data: turningPages,
        only: ['attentionRequests', 'suggestions', 'stalledConversations'],
        onSuccess: () => {
            turningPages = {};
        },
        onFinish: () => poll.start(),
    });
}
</script>

<template>
    <Head title="Dashboard" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Dashboard"
        description="O que precisa de você agora"
    >
        <dl
            class="grid grid-cols-2 gap-y-4 border-y py-4 lg:grid-cols-4"
            aria-label="Resumo"
        >
            <div
                v-for="item in summary"
                :key="item.label"
                class="flex flex-col gap-0.5 pr-4"
            >
                <dt class="text-sm text-muted-foreground">{{ item.label }}</dt>
                <dd
                    :class="[
                        'text-[40px] leading-[46px] font-bold tracking-tight',
                        item.attention && 'text-attention',
                        item.danger && 'text-danger',
                    ]"
                >
                    {{ item.value }}
                </dd>
            </div>
        </dl>

        <div class="grid gap-4 md:grid-cols-2">
            <DashboardWhatsAppStatus
                v-if="page.props.ownsWhatsAppConnection"
                :whatsapp="whatsapp"
            />
            <DashboardRunningSend :running-send="runningSend" />
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <DashboardAttentionRequests
                :conversations="attentionRequests"
                @change="turnPage('attention_page', $event)"
            />
            <DashboardPendingSuggestions
                :suggestions="suggestions"
                @change="turnPage('suggestions_page', $event)"
            />
            <DashboardFollowUps :follow-ups="followUps" />
            <DashboardFailedFollowUps :follow-ups="failedFollowUps" />
            <DashboardStalledConversations
                :conversations="stalledConversations"
                :after-days="stalledAfterDays"
                @change="turnPage('stalled_page', $event)"
            />
        </div>
    </PageFrame>
</template>
