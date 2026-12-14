<script setup lang="ts">
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, watch } from 'vue';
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

// The query parameter that holds the page of each paginated list.
const pageNames = {
    attentionRequests: 'attention_page',
    suggestions: 'suggestions_page',
    stalledConversations: 'stalled_page',
} as const;

type PaginatedList = keyof typeof pageNames;

const paginatedLists = Object.keys(pageNames) as PaginatedList[];

// Pages asked for and not yet shown, by query parameter.
let turningPages: Record<string, number> = {};

/**
 * A refresh that is in flight, or starts before the URL has changed, asks for
 * the old page and would bring it back, so none runs while a page turns. That
 * cancels an unanswered turn too, which the next one therefore carries along.
 */
function turnPage(list: PaginatedList, number: number) {
    turningPages[pageNames[list]] = number;

    router.cancelAll({ sync: false, prefetch: false });
    poll.stop();

    router.reload({
        data: turningPages,
        only: paginatedLists,
        onFinish: (visit) => {
            // Shown or failed, the turn is over. Only a cancelled one is carried.
            if (!visit.cancelled && !visit.interrupted) {
                turningPages = {};
            }

            // Leaving the dashboard must not start the poll again.
            if (isOnScreen) {
                poll.start();
            }
        },
    });
}

let isOnScreen = true;

onUnmounted(() => {
    isOnScreen = false;
});

/**
 * The server answers with the last page when the one in the URL has emptied.
 * The URL follows, or a refresh would move the User once items arrive again.
 */
function keepUrlOnShownPages() {
    const url = new URL(page.url, window.location.origin);
    const staleLists = paginatedLists.filter((list) => {
        const asked = url.searchParams.get(pageNames[list]);

        return asked !== null && Number(asked) !== props[list].current_page;
    });

    if (staleLists.length === 0) {
        return;
    }

    for (const list of staleLists) {
        url.searchParams.set(pageNames[list], String(props[list].current_page));
    }

    router.replace({
        url: url.pathname + url.search,
        preserveScroll: true,
        preserveState: true,
    });
}

onMounted(keepUrlOnShownPages);
watch(
    () => paginatedLists.map((list) => props[list].current_page),
    keepUrlOnShownPages,
);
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
                @change="turnPage('attentionRequests', $event)"
            />
            <DashboardPendingSuggestions
                :suggestions="suggestions"
                @change="turnPage('suggestions', $event)"
            />
            <DashboardFollowUps :follow-ups="followUps" />
            <DashboardFailedFollowUps :follow-ups="failedFollowUps" />
            <DashboardStalledConversations
                :conversations="stalledConversations"
                :after-days="stalledAfterDays"
                @change="turnPage('stalledConversations', $event)"
            />
        </div>
    </PageFrame>
</template>
