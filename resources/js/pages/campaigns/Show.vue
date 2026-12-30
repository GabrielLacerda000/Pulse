<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CampaignProgressBar from '@/components/campaigns/CampaignProgressBar.vue';
import CampaignRecipientMessageDialog from '@/components/campaigns/CampaignRecipientMessageDialog.vue';
import CampaignRecipientsFilterBar from '@/components/campaigns/CampaignRecipientsFilterBar.vue';
import CampaignRecipientStatusBadge from '@/components/campaigns/CampaignRecipientStatusBadge.vue';
import CampaignStartDialog from '@/components/campaigns/CampaignStartDialog.vue';
import CampaignStatusPill from '@/components/campaigns/CampaignStatusPill.vue';
import type { DataTableColumn } from '@/components/DataTable.vue';
import DataTable from '@/components/DataTable.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { useCampaignRecipientFilters } from '@/composables/useCampaignRecipientFilters';
import { useContentEnter } from '@/composables/useContentEnter';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { usePollWhile } from '@/composables/usePollWhile';
import { PULSE_WPP_ERROR_CODE_LABELS } from '@/constants/pulseWppErrorCode';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/campaigns';
import type {
    CampaignProgress,
    CampaignRecipient,
    CampaignRecipientFilters,
    FailedCampaignRecipient,
    Paginated,
} from '@/types';

const props = defineProps<{
    campaign: {
        id: number;
        name: string;
        status: CampaignProgress['status'];
        can_retry_failed: boolean;
        started_at: string | null;
        completed_at: string | null;
    };
    progress: CampaignProgress;
    recipients: Paginated<CampaignRecipient>;
    filters: CampaignRecipientFilters;
    failedRecipients: FailedCampaignRecipient[];
    startBlockedReason: string | null;
}>();

const retryLeadIds = computed(() =>
    props.failedRecipients
        .map((recipient) => recipient.lead_id)
        .filter((leadId): leadId is number => leadId !== null),
);

const wasInterrupted = computed(() =>
    props.failedRecipients.some(
        (recipient) => recipient.error_code === 'SEND_INTERRUPTED',
    ),
);

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Campanhas', href: index() },
    { title: 'Progresso da campanha', href: '' },
];

defineOptions({
    layout: { panels: true },
});

const recipientColumns: DataTableColumn[] = [
    { key: 'company_name', label: 'Contato', class: 'font-semibold' },
    { key: 'phone', label: 'Telefone', class: 'text-muted-foreground' },
    {
        key: 'rendered_content',
        label: 'Mensagem',
        class: 'max-w-xs text-muted-foreground',
    },
    { key: 'status', label: 'Situação' },
    { key: 'error_code', label: 'Detalhe', class: 'text-muted-foreground' },
    { key: 'actions', label: 'Ações', srOnlyLabel: true, class: 'w-32' },
];

const { filters, goToPage } = useCampaignRecipientFilters(
    show.url({ campaign: props.campaign.id }),
    props.filters,
);

const { formatPhoneDisplay } = usePhoneMask();

const { contentKey, contentClass } = useContentEnter(
    () =>
        `${props.filters.status}|${props.filters.search}|${props.recipients.current_page}`,
);

const dateFormatter = new Intl.DateTimeFormat('pt-BR', {
    dateStyle: 'short',
    timeStyle: 'short',
});

function formatDate(value: string | null): string | null {
    return value ? dateFormatter.format(new Date(value)) : null;
}

function formatDuration(
    startedAt: string | null,
    completedAt: string | null,
): string | null {
    if (!startedAt || !completedAt) {
        return null;
    }

    const totalMinutes = Math.round(
        (new Date(completedAt).getTime() - new Date(startedAt).getTime()) /
            60000,
    );
    const hours = Math.floor(totalMinutes / 60);
    const minutes = totalMinutes % 60;

    if (hours === 0) {
        return `${minutes}min`;
    }

    return `${hours}h ${minutes}min`;
}

const startedAtLabel = computed(() => formatDate(props.campaign.started_at));
const executionDuration = computed(() =>
    formatDuration(props.campaign.started_at, props.campaign.completed_at),
);

usePollWhile(() => props.campaign.status === 'running', 3000, {
    only: ['progress', 'recipients', 'failedRecipients', 'campaign'],
    // A failed refresh keeps the page as it is until the next one: by
    // default an error response would cover it, or replace it altogether.
    onHttpException: () => false,
    onNetworkError: () => false,
});
</script>

<template>
    <Head :title="props.campaign.name" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        :title="props.campaign.name"
        :description="
            startedAtLabel
                ? `Executada em ${startedAtLabel}`
                : 'Progresso do disparo da campanha'
        "
    >
        <template #actions>
            <CampaignStartDialog
                v-if="props.campaign.status === 'draft'"
                :campaign="props.campaign"
                :contacts-count="progress.total"
                :blocked-reason="startBlockedReason"
                return-to="show"
                labeled
            />
            <Button
                v-if="props.campaign.can_retry_failed"
                as-child
                variant="outline"
            >
                <Link :href="create({ query: { lead_ids: retryLeadIds } })">
                    Tentar novamente com falhas
                </Link>
            </Button>
        </template>
        <template #title-badge>
            <CampaignStatusPill :status="props.campaign.status" />
        </template>

        <section
            class="flex flex-col gap-4 rounded-lg border bg-card p-5"
            aria-label="Resumo da campanha"
        >
            <CampaignProgressBar :progress="progress" />

            <dl class="flex flex-wrap gap-x-12 gap-y-4">
                <div class="flex flex-col">
                    <dd class="text-[28px] leading-[34px] font-bold">
                        {{ progress.sent }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Enviadas</dt>
                </div>
                <div class="flex flex-col">
                    <dd
                        class="text-[28px] leading-[34px] font-bold text-danger"
                    >
                        {{ progress.failed }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Falharam</dt>
                </div>
                <div v-if="progress.unconfirmed" class="flex flex-col">
                    <dd
                        class="text-[28px] leading-[34px] font-bold text-attention"
                    >
                        {{ progress.unconfirmed }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">
                        Não confirmadas
                    </dt>
                </div>
                <div class="flex flex-col">
                    <dd
                        class="text-[28px] leading-[34px] font-bold text-muted-foreground"
                    >
                        {{ progress.pending }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Pendentes</dt>
                </div>
            </dl>

            <p v-if="executionDuration" class="text-sm text-muted-foreground">
                Tempo de execução: {{ executionDuration }}
            </p>
        </section>

        <section class="flex flex-col gap-3">
            <p
                v-if="wasInterrupted"
                role="status"
                class="text-sm font-semibold"
            >
                O envio parou porque o WhatsApp deixou de confirmar as
                mensagens. Os destinatários não tentados podem ser reenviados.
            </p>

            <p
                v-if="progress.unconfirmed"
                class="text-sm text-muted-foreground"
            >
                As mensagens não confirmadas podem ter sido entregues. Confira
                no WhatsApp antes de enviar de novo.
            </p>

            <h2 class="text-lg leading-6 font-[650] tracking-tight">
                Destinatários
            </h2>

            <CampaignRecipientsFilterBar
                v-model:search="filters.search"
                v-model:status="filters.status"
            />

            <DataTable
                :key="contentKey"
                :class="contentClass"
                caption="Destinatários"
                :columns="recipientColumns"
                :rows="recipients.data"
                row-key="id"
            >
                <template #cell-phone="{ row }">
                    {{ formatPhoneDisplay(row.phone) }}
                </template>
                <template #cell-rendered_content="{ row }">
                    <p class="line-clamp-2">
                        {{ row.rendered_content || '—' }}
                    </p>
                </template>
                <template #cell-status="{ row }">
                    <CampaignRecipientStatusBadge
                        :status="row.status"
                        :skip-reason="row.skip_reason"
                    />
                </template>
                <template #cell-error_code="{ row }">
                    {{
                        row.status === 'failed' && row.error_code
                            ? PULSE_WPP_ERROR_CODE_LABELS[row.error_code]
                            : '—'
                    }}
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end">
                        <CampaignRecipientMessageDialog :recipient="row" />
                    </div>
                </template>
                <template #empty>
                    <p class="text-center text-muted-foreground">
                        Nenhum destinatário encontrado.
                    </p>
                </template>
            </DataTable>

            <LeadsPagination
                :current-page="recipients.current_page"
                :last-page="recipients.last_page"
                @change="goToPage"
            />
        </section>
    </PageFrame>
</template>
