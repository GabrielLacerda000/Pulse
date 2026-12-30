<script setup lang="ts">
import type {
    ActiveVisit,
    ReloadOptions,
    RequestPayload,
} from '@inertiajs/core';
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import {
    BellRing,
    CalendarClock,
    Plus,
    Sparkles,
    TriangleAlert,
} from '@lucide/vue';
import { computed } from 'vue';
import DashboardAttentionRequests from '@/components/dashboard/DashboardAttentionRequests.vue';
import DashboardFailedFollowUps from '@/components/dashboard/DashboardFailedFollowUps.vue';
import DashboardFollowUps from '@/components/dashboard/DashboardFollowUps.vue';
import DashboardFunnel from '@/components/dashboard/DashboardFunnel.vue';
import DashboardLeadChart from '@/components/dashboard/DashboardLeadChart.vue';
import DashboardMetrics from '@/components/dashboard/DashboardMetrics.vue';
import DashboardPendingSuggestions from '@/components/dashboard/DashboardPendingSuggestions.vue';
import DashboardPipeline from '@/components/dashboard/DashboardPipeline.vue';
import DashboardRecentActivity from '@/components/dashboard/DashboardRecentActivity.vue';
import DashboardRunningSend from '@/components/dashboard/DashboardRunningSend.vue';
import DashboardStalledConversations from '@/components/dashboard/DashboardStalledConversations.vue';
import DashboardWhatsAppStatus from '@/components/dashboard/DashboardWhatsAppStatus.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { create as createLead } from '@/routes/leads';
import type {
    ConversationListItem,
    DashboardActivity,
    DashboardOverview,
    DashboardPipelineColumn,
    DueFollowUp,
    FailedFollowUp,
    Paginated,
    PendingSuggestion,
    RunningSend,
    WhatsAppStatus,
} from '@/types';

const props = defineProps<{
    period: number;
    overview: DashboardOverview;
    recentActivity: DashboardActivity[];
    pipeline: DashboardPipelineColumn[];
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

const periods = [7, 30, 90];

const breadcrumbs = [{ title: 'Dashboard', href: dashboard() }];

const summary = computed(() => [
    {
        label: 'Precisam de você',
        icon: BellRing,
        value: props.attentionRequests.total,
        attention: props.attentionRequests.total > 0,
    },
    {
        label: 'Sugestões para aprovar',
        icon: Sparkles,
        value: props.suggestions.total,
    },
    {
        label: 'Follow-ups de hoje',
        icon: CalendarClock,
        value: props.followUps.length,
    },
    {
        label: 'Follow-ups com falha',
        icon: TriangleAlert,
        value: props.failedFollowUps.length,
        danger: props.failedFollowUps.length > 0,
    },
]);

defineOptions({
    layout: { panels: true },
});

// The query parameter that holds the page of each paginated list.
const pageNames = {
    attentionRequests: 'attention_page',
    suggestions: 'suggestions_page',
    stalledConversations: 'stalled_page',
} as const;

type PaginatedList = keyof typeof pageNames;

const paginatedLists = Object.keys(pageNames) as PaginatedList[];

// What the period and the lists are refreshed and turned with.
const reloadedProps = [
    ...paginatedLists,
    'period',
    'overview',
    'recentActivity',
    'pipeline',
];

// Pages and period asked for and not yet shown, by query parameter.
let turning: Record<string, number> = {};

// Cancels each refresh and page turn still unanswered.
const unanswered = new Set<() => void>();

/**
 * The period and pages on screen, and over them those being turned to. Every
 * request names them, so none depends on the URL, which a late WhatsApp status
 * can set back.
 */
function pagesAsked(): RequestPayload {
    return {
        period: props.period,
        ...Object.fromEntries(
            paginatedLists.map((list) => [
                pageNames[list],
                props[list].current_page,
            ]),
        ),
        ...turning,
    };
}

/** Lets the next page turn cancel this request, and only the ones made so. */
function cancellable(onFinish?: (visit: ActiveVisit) => void) {
    let cancel: () => void;

    return {
        onCancelToken: (token: { cancel: () => void }) => {
            cancel = token.cancel;
            unanswered.add(cancel);
        },
        onFinish: (visit: ActiveVisit) => {
            unanswered.delete(cancel);
            onFinish?.(visit);
        },
    };
}

usePoll(10000, (): ReloadOptions => ({
    only: [
        'period',
        'overview',
        'recentActivity',
        'pipeline',
        'attentionRequests',
        'suggestions',
        'followUps',
        'failedFollowUps',
        'stalledConversations',
        'runningSend',
        'whatsapp',
    ],
    data: pagesAsked(),
    ...cancellable(),
}));

/**
 * A request still unanswered asks for the old page or period and would bring it
 * back, so refreshes and turns are cancelled. A cancelled turn is carried by
 * this one. The deferred WhatsApp status is left to arrive.
 */
function turnTo(parameter: string, value: number) {
    turning[parameter] = value;

    unanswered.forEach((cancel) => cancel());

    router.reload<RequestPayload>({
        data: pagesAsked(),
        only: reloadedProps,
        ...cancellable((visit) => {
            // Shown or failed, the turn is over. Only a cancelled one is carried.
            if (!visit.cancelled && !visit.interrupted) {
                turning = {};
            }
        }),
    });
}

function turnPage(list: PaginatedList, number: number) {
    turnTo(pageNames[list], number);
}
</script>

<template>
    <Head title="Dashboard" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Visão geral"
        description="Acompanhe o desempenho comercial da sua empresa"
        body-class="max-w-[1400px]"
    >
        <template #actions>
            <div
                class="flex rounded-full border bg-card p-1"
                role="group"
                aria-label="Período"
            >
                <Button
                    v-for="days in periods"
                    :key="days"
                    size="sm"
                    :variant="days === period ? 'default' : 'ghost'"
                    :aria-pressed="days === period"
                    @click="turnTo('period', days)"
                >
                    {{ days }} dias
                </Button>
            </div>
            <Button as-child>
                <Link :href="createLead()">
                    <Plus aria-hidden="true" />
                    Novo lead
                </Link>
            </Button>
        </template>

        <a
            v-if="attentionRequests.total > 0"
            href="#precisa-de-voce"
            class="flex items-center gap-2.5 rounded-md bg-attention-soft px-3.5 py-3 text-sm font-semibold text-attention hover:underline"
        >
            <BellRing class="size-5 shrink-0" aria-hidden="true" />
            {{
                attentionRequests.total === 1
                    ? '1 conversa precisa de você'
                    : `${attentionRequests.total} conversas precisam de você`
            }}
        </a>

        <DashboardMetrics :metrics="overview.metrics" :period="period" />

        <div class="grid gap-2 lg:grid-cols-2 xl:grid-cols-4">
            <section
                class="flex flex-col gap-3 rounded-lg border bg-card p-4 lg:col-span-2"
            >
                <header>
                    <h2 class="text-base font-semibold">Evolução de leads</h2>
                    <p class="text-sm text-muted-foreground">
                        Novos leads e primeiros contatos por dia
                    </p>
                </header>
                <DashboardLeadChart :series="overview.series" />
            </section>

            <section class="flex flex-col gap-4 rounded-lg border bg-card p-4">
                <header>
                    <h2 class="text-base font-semibold">Resumo de conversão</h2>
                    <p class="text-sm text-muted-foreground">Situação atual</p>
                </header>
                <DashboardFunnel :funnel="overview.funnel" />
            </section>

            <section class="flex flex-col gap-4 rounded-lg border bg-card p-4">
                <h2 class="text-base font-semibold">Atividade recente</h2>
                <DashboardRecentActivity :activities="recentActivity" />
            </section>
        </div>

        <DashboardPipeline :columns="pipeline" />

        <section
            id="precisa-de-voce"
            class="mt-4 flex scroll-mt-4 flex-col gap-2"
            aria-labelledby="precisa-de-voce-title"
        >
            <header class="mb-2">
                <h2 id="precisa-de-voce-title" class="text-lg font-semibold">
                    O que precisa de você
                </h2>
                <p class="text-sm text-muted-foreground">
                    Pendências e envios de agora
                </p>
            </header>

            <dl
                class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4"
                aria-label="Resumo"
            >
                <div
                    v-for="item in summary"
                    :key="item.label"
                    class="flex flex-col gap-2 rounded-lg border bg-card p-4"
                >
                    <dt
                        class="flex items-center justify-between gap-2 text-sm text-muted-foreground"
                    >
                        {{ item.label }}
                        <component
                            :is="item.icon"
                            class="size-5"
                            :stroke-width="1.75"
                            aria-hidden="true"
                        />
                    </dt>
                    <dd
                        :class="[
                            'text-[32px] leading-9 font-bold tracking-tight',
                            item.attention && 'text-attention',
                            item.danger && 'text-danger',
                        ]"
                    >
                        {{ item.value }}
                    </dd>
                </div>
            </dl>

            <div class="grid gap-2 lg:auto-cols-fr lg:grid-flow-col">
                <DashboardWhatsAppStatus
                    v-if="page.props.ownsWhatsAppConnection"
                    :whatsapp="whatsapp"
                />
                <DashboardRunningSend :running-send="runningSend" />
            </div>

            <div class="grid gap-2 lg:grid-cols-2">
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
                    class="lg:col-span-2"
                    :conversations="stalledConversations"
                    :after-days="stalledAfterDays"
                    @change="turnPage('stalledConversations', $event)"
                />
            </div>
        </section>
    </PageFrame>
</template>
