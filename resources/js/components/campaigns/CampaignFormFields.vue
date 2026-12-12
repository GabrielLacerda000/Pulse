<script setup lang="ts">
import { computed, reactive } from 'vue';
import CampaignLeadsField from '@/components/campaigns/CampaignLeadsField.vue';
import CampaignMessagesField from '@/components/campaigns/CampaignMessagesField.vue';
import FormField from '@/components/FormField.vue';
import FormSection from '@/components/FormSection.vue';
import LeadsFilterBar from '@/components/leads/LeadsFilterBar.vue';
import { Input } from '@/components/ui/input';
import { usePhoneMask } from '@/composables/usePhoneMask';
import type {
    CampaignForEdit,
    Lead,
    LeadFilterOptions,
    LeadFilters,
    MessageTemplate,
} from '@/types';

const props = withDefaults(
    defineProps<{
        campaign?: Partial<CampaignForEdit>;
        leads: Lead[];
        filterOptions: LeadFilterOptions;
        messageTemplates: MessageTemplate[];
        errors?: Partial<
            Record<
                | 'name'
                | 'delay_min_seconds'
                | 'delay_max_seconds'
                | 'lead_ids'
                | 'messages',
                string
            >
        >;
    }>(),
    {
        campaign: () => ({}),
        errors: () => ({}),
    },
);

const selectedLeadIds = defineModel<number[]>('selectedLeadIds', {
    default: () => [],
});
const messages = defineModel<string[]>('messages', { default: () => [''] });

const { stripPhoneDigits } = usePhoneMask();

const leadFilters = reactive<
    Pick<LeadFilters, 'search' | 'status' | 'category' | 'city' | 'phone'>
>({
    search: '',
    status: '',
    category: '',
    city: '',
    phone: '',
});

const filteredLeads = computed(() =>
    props.leads.filter((lead) => {
        if (
            leadFilters.search &&
            !lead.company_name
                .toLowerCase()
                .includes(leadFilters.search.toLowerCase())
        ) {
            return false;
        }

        if (leadFilters.status && lead.status !== leadFilters.status) {
            return false;
        }

        if (leadFilters.category && lead.category !== leadFilters.category) {
            return false;
        }

        if (leadFilters.city && lead.city !== leadFilters.city) {
            return false;
        }

        if (
            leadFilters.phone &&
            !stripPhoneDigits(lead.phone).includes(
                stripPhoneDigits(leadFilters.phone),
            )
        ) {
            return false;
        }

        return true;
    }),
);
</script>

<template>
    <div class="[&>section:last-child]:border-b">
        <FormSection
            title="Campanha"
            description="O nome é só para você; o intervalo espaça os envios para reduzir o risco de bloqueio."
        >
            <FormField
                v-slot="{ id, invalid, describedBy }"
                label="Nome da campanha"
                for="name"
                :error="errors.name"
            >
                <Input
                    :id="id"
                    name="name"
                    :default-value="campaign.name ?? ''"
                    required
                    placeholder="Prospecção agosto"
                    :aria-invalid="invalid"
                    :aria-describedby="describedBy"
                />
            </FormField>

            <div class="grid gap-4 sm:grid-cols-2">
                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Intervalo mínimo (segundos)"
                    for="delay_min_seconds"
                    :error="errors.delay_min_seconds"
                >
                    <Input
                        :id="id"
                        name="delay_min_seconds"
                        type="number"
                        min="30"
                        required
                        :default-value="campaign.delay_min_seconds ?? 30"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>

                <FormField
                    v-slot="{ id, invalid, describedBy }"
                    label="Intervalo máximo (segundos)"
                    for="delay_max_seconds"
                    :error="errors.delay_max_seconds"
                >
                    <Input
                        :id="id"
                        name="delay_max_seconds"
                        type="number"
                        min="30"
                        required
                        :default-value="campaign.delay_max_seconds ?? 90"
                        :aria-invalid="invalid"
                        :aria-describedby="describedBy"
                    />
                </FormField>
            </div>
        </FormSection>

        <FormSection
            title="Destinatários"
            description="Filtre e marque os leads que vão receber a campanha."
        >
            <LeadsFilterBar
                v-model:search="leadFilters.search"
                v-model:status="leadFilters.status"
                v-model:category="leadFilters.category"
                v-model:city="leadFilters.city"
                v-model:phone="leadFilters.phone"
                :filter-options="filterOptions"
            />

            <CampaignLeadsField
                v-model="selectedLeadIds"
                :leads="filteredLeads"
                :error="errors.lead_ids"
            />
        </FormSection>

        <FormSection
            title="Mensagens"
            description="Cada envio usa uma das mensagens. Use {nome} e {cidade} para personalizar."
        >
            <CampaignMessagesField
                v-model="messages"
                :message-templates="messageTemplates"
                :error="errors.messages"
            />
        </FormSection>
    </div>
</template>
