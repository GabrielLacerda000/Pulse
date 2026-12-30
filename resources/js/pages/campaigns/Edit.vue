<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampaignFormFields from '@/components/campaigns/CampaignFormFields.vue';
import CardFooterBar from '@/components/CardFooterBar.vue';
import FormCard from '@/components/FormCard.vue';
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

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-[944px]">
        <FormCard
            title="Editar campanha"
            :description="`Atualize os dados de ${campaign.name}.`"
            :close-href="index()"
        >
            <Form
                v-bind="update.form(campaign.id)"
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

                <CardFooterBar class="justify-between">
                    <Button as-child variant="outline">
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                    <Button
                        type="submit"
                        :disabled="processing || selectedLeadIds.length === 0"
                    >
                        Salvar alterações
                    </Button>
                </CardFooterBar>
            </Form>
        </FormCard>
    </PageFrame>
</template>
