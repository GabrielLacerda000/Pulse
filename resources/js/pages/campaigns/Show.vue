<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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
import { usePhoneMask } from '@/composables/usePhoneMask';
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
    { key: 'actions', label: 'Ações', srOnlyLabel: true, class: 'w-32' },
];

const currentStatus = ref(props.campaign.status);
const liveProgress = ref<CampaignProgress>(props.progress);

watch(
    () => props.campaign.status,
    (status) => {
        currentStatus.value = status;
    },
);
watch(
    () => props.progress,
    (progress) => {
        liveProgress.value = progress;
    },
);

const { filters, goToPage } = useCampaignRecipientFilters(
    show.url({ campaign: props.campaign.id }),
    props.filters,
);

const { formatPhoneDisplay } = usePhoneMask();

const successRate = computed(() => {
    if (liveProgress.value.total === 0) {
        return 0;
    }

    return Math.round(
        (liveProgress.value.sent / liveProgress.value.total) * 100,
    );
});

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

function handleProgressUpdate(data: CampaignProgress) {
    const wasRunning = currentStatus.value === 'running';
    liveProgress.value = data;
    currentStatus.value = data.status;

    if (data.status === 'running') {
        router.reload({ only: ['recipients'] });

        return;
    }

    if (wasRunning) {
        router.reload({ only: ['recipients', 'failedRecipients', 'campaign'] });
    }
}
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
            <CampaignStatusPill :status="currentStatus" />
        </template>

        <section
            class="flex flex-col gap-4 rounded-lg border bg-card p-5"
            aria-label="Resumo da campanha"
        >
            <CampaignProgressBar
                :campaign-id="props.campaign.id"
                :initial-progress="props.progress"
                @update="handleProgressUpdate"
            />

            <dl class="flex flex-wrap gap-x-12 gap-y-4">
                <div class="flex flex-col">
                    <dd class="text-[28px] leading-[34px] font-bold">
                        {{ liveProgress.total }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Destinatários</dt>
                </div>
                <div class="flex flex-col">
                    <dd class="text-[28px] leading-[34px] font-bold">
                        {{ liveProgress.sent }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Enviadas</dt>
                </div>
                <div class="flex flex-col">
                    <dd
                        class="text-[28px] leading-[34px] font-bold text-danger"
                    >
                        {{ liveProgress.failed }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Falharam</dt>
                </div>
                <div class="flex flex-col">
                    <dd
                        class="text-[28px] leading-[34px] font-bold text-muted-foreground"
                    >
                        {{ liveProgress.pending }}
                    </dd>
                    <dt class="text-sm text-muted-foreground">Pendentes</dt>
                </div>
                <div class="flex flex-col">
                    <dd class="text-[28px] leading-[34px] font-bold">
                        {{ successRate }}%
                    </dd>
                    <dt class="text-sm text-muted-foreground">
                        Taxa de sucesso
                    </dt>
                </div>
            </dl>

            <p v-if="executionDuration" class="text-sm text-muted-foreground">
                Tempo de execução: {{ executionDuration }}
            </p>
        </section>

        <section class="flex flex-col gap-3">
            <h2 class="text-lg leading-6 font-[650] tracking-tight">
                Destinatários
            </h2>

            <CampaignRecipientsFilterBar
                v-model:search="filters.search"
                v-model:status="filters.status"
            />

            <DataTable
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
                    <div class="flex flex-col items-start gap-1">
                        <CampaignRecipientStatusBadge :status="row.status" />
                        <span
                            v-if="row.status === 'failed' && row.error_code"
                            class="text-[13px] text-danger"
                        >
                            {{ PULSE_WPP_ERROR_CODE_LABELS[row.error_code] }}
                        </span>
                    </div>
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
