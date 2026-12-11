<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';
import type { DataTableColumn } from '@/components/DataTable.vue';
import DataTable from '@/components/DataTable.vue';
import IconButton from '@/components/IconButton.vue';
import LeadsPagination from '@/components/LeadsPagination.vue';
import MessageTemplateDeleteDialog from '@/components/message-templates/MessageTemplateDeleteDialog.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { create, edit, index } from '@/routes/message-templates';
import type { MessageTemplate, Paginated } from '@/types';

const props = defineProps<{
    messageTemplates: Paginated<MessageTemplate>;
}>();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Modelos de mensagem', href: index() },
];

defineOptions({
    layout: { panels: true },
});

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Nome', class: 'w-56 font-semibold' },
    { key: 'content', label: 'Mensagem', class: 'max-w-md' },
    { key: 'actions', label: 'Ações', srOnlyLabel: true, class: 'w-28' },
];

function goToPage(page: number) {
    router.get(
        index.url(),
        { page },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
</script>

<template>
    <Head title="Modelos de mensagem" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Modelos de mensagem"
        description="Gerencie seus modelos de mensagem de WhatsApp"
    >
        <template #actions>
            <Button as-child>
                <Link :href="create()">
                    <Plus class="size-4" />
                    Novo modelo
                </Link>
            </Button>
        </template>

        <DataTable
            caption="Modelos de mensagem"
            :columns="columns"
            :rows="props.messageTemplates.data"
            row-key="id"
        >
            <template #cell-content="{ row }">
                <p class="line-clamp-2 text-muted-foreground">
                    {{ row.content }}
                </p>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <IconButton label="Editar" as-child>
                        <Link :href="edit(row.id)">
                            <Pencil class="size-5" />
                        </Link>
                    </IconButton>
                    <MessageTemplateDeleteDialog :message-template="row" />
                </div>
            </template>
            <template #empty>
                <p class="text-center text-muted-foreground">
                    Nenhum modelo de mensagem cadastrado.
                </p>
            </template>
        </DataTable>

        <div class="flex items-center justify-between gap-4">
            <p class="text-sm text-muted-foreground">
                {{ props.messageTemplates.total }}
                {{ props.messageTemplates.total === 1 ? 'modelo' : 'modelos' }}
            </p>
            <LeadsPagination
                class="grow"
                :current-page="props.messageTemplates.current_page"
                :last-page="props.messageTemplates.last_page"
                @change="goToPage"
            />
        </div>
    </PageFrame>
</template>
