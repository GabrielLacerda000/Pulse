<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Pencil, Plus } from '@lucide/vue';
import CampaignDeleteDialog from '@/components/campaigns/CampaignDeleteDialog.vue';
import CampaignsFilterBar from '@/components/campaigns/CampaignsFilterBar.vue';
import CampaignStartDialog from '@/components/campaigns/CampaignStartDialog.vue';
import CampaignStatusPill from '@/components/campaigns/CampaignStatusPill.vue';
import type { DataTableColumn } from '@/components/DataTable.vue';
import DataTable from '@/components/DataTable.vue';
import IconButton from '@/components/IconButton.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import PageFrame from '@/components/PageFrame.vue';
import ProgressMeter from '@/components/ProgressMeter.vue';
import { Button } from '@/components/ui/button';
import { useCampaignFilters } from '@/composables/useCampaignFilters';
import { useContentEnter } from '@/composables/useContentEnter';
import { dashboard } from '@/routes';
import { create, edit, index, show } from '@/routes/campaigns';
import type {
    Campaign,
    CampaignFilters,
    CampaignStatus,
    Paginated,
} from '@/types';

const props = defineProps<{
    campaigns: Paginated<Campaign>;
    statusCounts: Partial<Record<CampaignStatus, number>>;
    filters: CampaignFilters;
    startBlockedReason: string | null;
}>();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Campanhas', href: index() },
];

defineOptions({
    layout: { panels: true },
});

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Campanha', class: 'font-semibold' },
    { key: 'status', label: 'Situação' },
    { key: 'progress', label: 'Progresso', class: 'w-56 min-w-44' },
    { key: 'sent_count', label: 'Enviadas', class: 'font-semibold' },
    {
        key: 'failed_count',
        label: 'Falhas',
        class: 'font-semibold text-danger',
    },
    { key: 'created_at', label: 'Criada', class: 'text-muted-foreground' },
    { key: 'actions', label: 'Ações', class: 'w-40 text-right' },
];

const dayMonthFormatter = new Intl.DateTimeFormat('pt-BR', {
    day: 'numeric',
    month: 'short',
});

function createdLabel(value: string): string {
    const created = new Date(value);
    const yesterday = new Date();
    yesterday.setDate(yesterday.getDate() - 1);

    if (created.toDateString() === new Date().toDateString()) {
        return 'Hoje';
    }

    if (created.toDateString() === yesterday.toDateString()) {
        return 'Ontem';
    }

    return dayMonthFormatter
        .format(created)
        .replace(' de ', ' ')
        .replace('.', '');
}

function percentOf(count: number, total: number): number {
    return total === 0 ? 0 : (count / total) * 100;
}

const { filters, goToPage } = useCampaignFilters(props.filters);

const { contentKey, contentClass } = useContentEnter(
    () =>
        `${props.filters.status}|${props.filters.search}|${props.campaigns.current_page}`,
);
</script>

<template>
    <Head title="Campanhas" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Campanhas"
        description="Envie uma mensagem para vários contatos de uma vez"
    >
        <template #actions>
            <Button as-child>
                <Link :href="create()">
                    <Plus class="size-4" />
                    Nova campanha
                </Link>
            </Button>
        </template>

        <CampaignsFilterBar
            v-model:search="filters.search"
            v-model:status="filters.status"
            :status-counts="statusCounts"
        />

        <DataTable
            :key="contentKey"
            :class="contentClass"
            caption="Campanhas"
            :columns="columns"
            :rows="props.campaigns.data"
            row-key="id"
        >
            <template #cell-status="{ row }">
                <CampaignStatusPill :status="row.status" />
            </template>
            <template #cell-progress="{ row }">
                <ProgressMeter
                    :value="
                        percentOf(
                            row.sent_count + row.unconfirmed_count,
                            row.recipients_count,
                        )
                    "
                    :failed-value="
                        percentOf(row.failed_count, row.recipients_count)
                    "
                    :label="`Progresso de ${row.name}`"
                />
                <span
                    class="mt-1 block text-[13px] font-medium text-muted-foreground"
                >
                    {{
                        row.sent_count +
                        row.failed_count +
                        row.unconfirmed_count
                    }}
                    de {{ row.recipients_count }} mensagens<template
                        v-if="row.unconfirmed_count"
                        >, {{ row.unconfirmed_count }} não confirmadas</template
                    >
                </span>
            </template>
            <template #cell-created_at="{ row }">
                <span class="whitespace-nowrap">{{
                    createdLabel(row.created_at)
                }}</span>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <template v-if="row.status === 'draft'">
                        <CampaignStartDialog
                            :campaign="row"
                            :contacts-count="row.recipients_count"
                            :blocked-reason="startBlockedReason"
                        />
                        <IconButton label="Editar" as-child>
                            <Link :href="edit(row.id)">
                                <Pencil class="size-5" />
                            </Link>
                        </IconButton>
                        <CampaignDeleteDialog :campaign="row" />
                    </template>
                    <template v-else>
                        <IconButton label="Ver progresso" as-child>
                            <Link :href="show(row.id)">
                                <Eye class="size-5" />
                            </Link>
                        </IconButton>
                        <CampaignDeleteDialog
                            v-if="row.status !== 'running'"
                            :campaign="row"
                        />
                    </template>
                </div>
            </template>
            <template #empty>
                <p class="text-center text-muted-foreground">
                    {{
                        filters.search || filters.status
                            ? 'Nenhuma campanha encontrada.'
                            : 'Nenhuma campanha cadastrada.'
                    }}
                </p>
            </template>
        </DataTable>

        <LeadsPagination
            :current-page="props.campaigns.current_page"
            :last-page="props.campaigns.last_page"
            @change="goToPage"
        />
    </PageFrame>
</template>
