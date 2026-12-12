<script setup lang="ts">
import CampaignLeadsField from '@/components/campaigns/CampaignLeadsField.vue';
import CampaignMessagesField from '@/components/campaigns/CampaignMessagesField.vue';
import FormField from '@/components/FormField.vue';
import FormSection from '@/components/FormSection.vue';
import { Input } from '@/components/ui/input';
import type {
    CampaignForEdit,
    Lead,
    LeadFilterOptions,
    MessageTemplate,
} from '@/types';

withDefaults(
    defineProps<{
        campaign?: Partial<CampaignForEdit>;
        leads: Lead[];
        filterOptions: LeadFilterOptions;
        excludedLeadsCount: number;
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
</script>

<template>
    <div class="[&>section:last-child]:border-b">
        <FormSection title="Nome" description="Só você vê.">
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
        </FormSection>

        <FormSection
            title="Quem recebe"
            description="Filtre os contatos da campanha."
        >
            <CampaignLeadsField
                v-model="selectedLeadIds"
                :leads="leads"
                :filter-options="filterOptions"
                :excluded-count="excludedLeadsCount"
                :error="errors.lead_ids"
            />
        </FormSection>

        <FormSection
            title="Mensagem"
            description="Cada envio usa uma das mensagens. Use {nome} e {cidade} para personalizar. A prévia usa dados fictícios."
        >
            <CampaignMessagesField
                v-model="messages"
                :message-templates="messageTemplates"
                :error="errors.messages"
            />
        </FormSection>

        <FormSection
            title="Envio"
            description="O intervalo espaça os envios e reduz o risco de bloqueio do número."
        >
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
    </div>
</template>
