<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Eye, Globe, Pencil, Plus, Upload } from '@lucide/vue';
import { ref } from 'vue';
import DataTable from '@/components/DataTable.vue';
import type { DataTableColumn } from '@/components/DataTable.vue';
import IconButton from '@/components/IconButton.vue';
import LeadDeleteDialog from '@/components/leads/LeadDeleteDialog.vue';
import LeadMessageTemplateSelector from '@/components/leads/LeadMessageTemplateSelector.vue';
import LeadsBulkActionsBar from '@/components/leads/LeadsBulkActionsBar.vue';
import LeadsBulkDeleteDialog from '@/components/leads/LeadsBulkDeleteDialog.vue';
import LeadsFilterBar from '@/components/leads/LeadsFilterBar.vue';
import LeadSortableHeader from '@/components/leads/LeadSortableHeader.vue';
import LeadStatusBadge from '@/components/leads/LeadStatusBadge.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { useLeadFilters } from '@/composables/useLeadFilters';
import { useLeadSelection } from '@/composables/useLeadSelection';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { dashboard } from '@/routes';
import { create, edit as editLead, index, show } from '@/routes/leads';
import { create as createImport } from '@/routes/leads/import';
import type { Lead, LeadFilterOptions, LeadFilters, Paginated } from '@/types';

const props = defineProps<{
    leads: Paginated<Lead>;
    filters: LeadFilters;
    filterOptions: LeadFilterOptions;
}>();

const { formatPhoneDisplay } = usePhoneMask();
const { filters, toggleSort, goToPage } = useLeadFilters(props.filters);

const bulkDeleteDialogOpen = ref(false);

const {
    selectedIds,
    headerCheckboxState,
    toggleAll,
    toggleRow,
    clearSelection,
} = useLeadSelection(() => props.leads.data.map((lead) => lead.id));

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Leads', href: index() },
];

const columns: DataTableColumn[] = [
    { key: 'select', label: 'Seleção', class: 'w-11', srOnlyLabel: true },
    { key: 'company_name', label: 'Empresa', class: 'min-w-56' },
    { key: 'phone', label: 'Telefone', class: 'whitespace-nowrap' },
    { key: 'city', label: 'Cidade', class: 'whitespace-nowrap' },
    { key: 'website', label: 'Site', class: 'text-center' },
    { key: 'score', label: 'Score' },
    { key: 'status', label: 'Status' },
    {
        key: 'actions',
        label: 'Ações',
        class: 'text-right whitespace-nowrap',
    },
];

defineOptions({
    layout: { panels: true },
});
</script>

<template>
    <Head title="Leads" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Leads"
        description="Gerencie os leads captados e cadastrados manualmente"
    >
        <template #actions>
            <Button as-child variant="outline">
                <Link :href="createImport()">
                    <Upload class="size-4" />
                    Importar
                </Link>
            </Button>
            <Button as-child>
                <Link :href="create()">
                    <Plus class="size-4" />
                    Novo lead
                </Link>
            </Button>
        </template>

        <Transition
            mode="out-in"
            enter-active-class="animate-in fade-in-0 slide-in-from-top-2 duration-200"
            leave-active-class="animate-out fade-out-0 slide-out-to-top-2 duration-150"
        >
            <LeadsBulkActionsBar
                v-if="selectedIds.size > 0"
                key="bulk-bar"
                :count="selectedIds.size"
                @delete="bulkDeleteDialogOpen = true"
                @clear="clearSelection"
            />
            <LeadsFilterBar
                v-else
                key="filter-bar"
                v-model:search="filters.search"
                v-model:status="filters.status"
                v-model:category="filters.category"
                v-model:city="filters.city"
                v-model:phone="filters.phone"
                :filter-options="filterOptions"
            />
        </Transition>

        <LeadsBulkDeleteDialog
            v-model:open="bulkDeleteDialogOpen"
            :ids="Array.from(selectedIds)"
            @deleted="clearSelection"
        />

        <DataTable
            :columns="columns"
            :rows="leads.data"
            row-key="id"
            caption="Leads"
        >
            <template #head-select>
                <Checkbox
                    :model-value="headerCheckboxState"
                    aria-label="Selecionar todos os leads da página"
                    @update:model-value="toggleAll"
                />
            </template>
            <template #head-company_name>
                <LeadSortableHeader
                    column="company_name"
                    :filters="filters"
                    @sort="toggleSort"
                >
                    Empresa
                </LeadSortableHeader>
            </template>
            <template #head-score>
                <LeadSortableHeader
                    column="score"
                    :filters="filters"
                    @sort="toggleSort"
                >
                    Score
                </LeadSortableHeader>
            </template>
            <template #head-status>
                <LeadSortableHeader
                    column="status"
                    :filters="filters"
                    @sort="toggleSort"
                >
                    Status
                </LeadSortableHeader>
            </template>

            <template #cell-select="{ row: lead }">
                <Checkbox
                    :model-value="selectedIds.has(lead.id)"
                    :aria-label="`Selecionar ${lead.company_name}`"
                    @update:model-value="
                        (checked) => toggleRow(lead.id, checked)
                    "
                />
            </template>
            <template #cell-company_name="{ row: lead }">
                <div
                    class="max-w-72 truncate font-semibold"
                    :title="lead.company_name"
                >
                    {{ lead.company_name }}
                </div>
                <div
                    v-if="lead.category || lead.type"
                    class="truncate text-xs text-muted-foreground"
                >
                    {{ [lead.category, lead.type].filter(Boolean).join(' · ') }}
                </div>
            </template>
            <template #cell-phone="{ row: lead }">
                <span class="whitespace-nowrap">
                    {{ lead.phone ? formatPhoneDisplay(lead.phone) : '—' }}
                </span>
            </template>
            <template #cell-city="{ row: lead }">
                {{ lead.city ?? '—' }}
            </template>
            <template #cell-website="{ row: lead }">
                <a
                    v-if="lead.website"
                    :href="lead.website"
                    target="_blank"
                    rel="noopener noreferrer"
                    title="Tem site — abrir"
                    aria-label="Tem site — abrir"
                    class="inline-flex text-success hover:text-success/80"
                >
                    <Globe class="size-4" />
                </a>
                <span
                    v-else-if="lead.has_website"
                    class="inline-flex text-success"
                    title="Tem site"
                    role="img"
                    aria-label="Tem site"
                >
                    <Globe class="size-4" />
                </span>
                <span v-else class="text-muted-foreground" title="Sem site">
                    —
                </span>
            </template>
            <template #cell-score="{ row: lead }">
                {{ lead.score ?? '—' }}
            </template>
            <template #cell-status="{ row: lead }">
                <LeadStatusBadge :status="lead.status" />
            </template>
            <template #cell-actions="{ row: lead }">
                <div class="flex items-center justify-end">
                    <LeadMessageTemplateSelector
                        :whatsapp-phone="lead.whatsapp_phone"
                        :message-templates="lead.message_templates ?? []"
                        icon-only
                    />
                    <IconButton as-child label="Visualizar">
                        <Link :href="show(lead.id)">
                            <Eye class="size-5" />
                        </Link>
                    </IconButton>
                    <IconButton as-child label="Editar">
                        <Link :href="editLead(lead.id)">
                            <Pencil class="size-5" />
                        </Link>
                    </IconButton>
                    <LeadDeleteDialog :lead="lead" />
                </div>
            </template>
            <template #empty>
                <p class="text-center text-muted-foreground">
                    Nenhum lead encontrado.
                </p>
            </template>
        </DataTable>

        <LeadsPagination
            :current-page="leads.current_page"
            :last-page="leads.last_page"
            @change="goToPage"
        />
    </PageFrame>
</template>
