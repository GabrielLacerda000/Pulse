<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import CampaignFormFields from '@/components/campaigns/CampaignFormFields.vue';
import CampaignSelectedLeadsPanel from '@/components/campaigns/CampaignSelectedLeadsPanel.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, store } from '@/routes/campaigns';
import type { Lead, LeadFilterOptions, MessageTemplate } from '@/types';

const props = defineProps<{
    leads: Lead[];
    filterOptions: LeadFilterOptions;
    messageTemplates: MessageTemplate[];
    preselectedLeadIds: number[];
}>();

const breadcrumbs = [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Campanhas', href: index() },
    { title: 'Nova campanha', href: store() },
];

defineOptions({
    layout: { panels: true },
});

const selectedLeadIds = ref<number[]>([...props.preselectedLeadIds]);
const messages = ref<string[]>(['']);
</script>

<template>
    <Head title="Nova campanha" />

    <PageFrame
        :breadcrumbs="breadcrumbs"
        title="Nova campanha"
        description="Monte uma campanha de disparo em massa pelo WhatsApp."
    >
        <Form
            v-bind="store.form()"
            class="flex flex-col gap-4 lg:grid lg:grid-cols-[1fr_300px] lg:items-start"
            v-slot="{ errors, processing }"
        >
            <div class="overflow-hidden rounded-lg border bg-card">
                <CampaignFormFields
                    v-model:selected-lead-ids="selectedLeadIds"
                    v-model:messages="messages"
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
                        Criar campanha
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
