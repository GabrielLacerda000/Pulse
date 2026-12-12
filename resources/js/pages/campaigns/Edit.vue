<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampaignFormFields from '@/components/campaigns/CampaignFormFields.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, update } from '@/routes/campaigns';
import type {
    CampaignForEdit,
    Lead,
    LeadFilterOptions,
    MessageTemplate,
} from '@/types';

const props = defineProps<{
    campaign: CampaignForEdit;
    leads: Lead[];
    excludedLeadsCount: number;
    filterOptions: LeadFilterOptions;
    messageTemplates: MessageTemplate[];
}>();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Campanhas', href: index() },
    { title: 'Editar campanha', href: '' },
];

defineOptions({
    layout: { panels: true },
});

const selectedLeadIds = ref<number[]>([...props.campaign.lead_ids]);
const messages = ref<string[]>([...props.campaign.messages]);
</script>

<template>
    <Head :title="`Editar ${campaign.name}`" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Editar campanha"
        :description="`Atualize os dados de ${campaign.name}`"
        body-class="max-w-[880px]"
    >
        <Form
            v-bind="update.form(campaign.id)"
            class="overflow-hidden rounded-lg border bg-card"
            v-slot="{ errors, processing }"
        >
            <CampaignFormFields
                v-model:selected-lead-ids="selectedLeadIds"
                v-model:messages="messages"
                :campaign="campaign"
                :leads="leads"
                :filter-options="filterOptions"
                :excluded-leads-count="excludedLeadsCount"
                :message-templates="messageTemplates"
                :errors="errors"
            />

            <div
                class="flex flex-wrap items-center justify-between gap-3 bg-secondary px-4 py-3.5 md:px-6"
            >
                <Button as-child variant="link">
                    <Link :href="index()">Cancelar</Link>
                </Button>
                <Button
                    type="submit"
                    :disabled="processing || selectedLeadIds.length === 0"
                >
                    Salvar alterações
                </Button>
            </div>
        </Form>
    </PageFrame>
</template>
