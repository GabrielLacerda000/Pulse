<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampaignFormFields from '@/components/campaigns/CampaignFormFields.vue';
import CampaignSelectedLeadsPanel from '@/components/campaigns/CampaignSelectedLeadsPanel.vue';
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
    >
        <Form
            v-bind="update.form(campaign.id)"
            class="flex flex-col gap-4 lg:grid lg:grid-cols-[1fr_300px] lg:items-start"
            v-slot="{ errors, processing }"
        >
            <div class="overflow-hidden rounded-lg border bg-card">
                <CampaignFormFields
                    v-model:selected-lead-ids="selectedLeadIds"
                    v-model:messages="messages"
                    :campaign="campaign"
                    :leads="leads"
                    :filter-options="filterOptions"
                    :message-templates="messageTemplates"
                    :errors="errors"
                />

                <div
                    class="flex justify-end gap-2 bg-secondary px-4 py-3.5 md:px-6"
                >
                    <Button as-child variant="outline">
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                    <Button
                        type="submit"
                        :disabled="processing || selectedLeadIds.length === 0"
                    >
                        Salvar alterações
                    </Button>
                </div>
            </div>

            <CampaignSelectedLeadsPanel
                v-model:selected-lead-ids="selectedLeadIds"
                :leads="leads"
                class="lg:sticky lg:top-0"
            />
        </Form>
    </PageFrame>
</template>
