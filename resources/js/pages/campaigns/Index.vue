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
import { Button } from '@/components/ui/button';
import { useCampaignFilters } from '@/composables/useCampaignFilters';
import { dashboard } from '@/routes';
import { create, edit, index, show } from '@/routes/campaigns';
import type { Campaign, CampaignFilters, Paginated } from '@/types';

const props = defineProps<{
    campaigns: Paginated<Campaign>;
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
    { key: 'name', label: 'Nome', class: 'font-semibold' },
    { key: 'status', label: 'Status' },
    { key: 'recipients_count', label: 'Leads', class: 'text-muted-foreground' },
    { key: 'sent_count', label: 'Enviadas', class: 'text-muted-foreground' },
    { key: 'failed_count', label: 'Falhas', class: 'text-muted-foreground' },
    { key: 'actions', label: 'Ações', srOnlyLabel: true, class: 'w-40' },
];

const { filters, goToPage } = useCampaignFilters(props.filters);
</script>

<template>
    <Head title="Campanhas" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Campanhas"
        description="Gerencie suas campanhas de disparo em massa pelo WhatsApp"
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
        />

        <DataTable
            caption="Campanhas"
            :columns="columns"
            :rows="props.campaigns.data"
            row-key="id"
        >
            <template #cell-status="{ row }">
                <CampaignStatusPill :status="row.status" />
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <template v-if="row.status === 'draft'">
                        <CampaignStartDialog
                            :campaign="row"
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
                    Nenhuma campanha cadastrada.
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
