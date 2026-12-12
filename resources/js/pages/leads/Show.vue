<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Pencil } from '@lucide/vue';
import { computed } from 'vue';
import IconButton from '@/components/IconButton.vue';
import KeyValueRow from '@/components/KeyValueRow.vue';
import LeadCadencePanel from '@/components/leads/LeadCadencePanel.vue';
import LeadDeleteDialog from '@/components/leads/LeadDeleteDialog.vue';
import LeadMessageTemplateSelector from '@/components/leads/LeadMessageTemplateSelector.vue';
import LeadNotesForm from '@/components/leads/LeadNotesForm.vue';
import LeadOptOutPanel from '@/components/leads/LeadOptOutPanel.vue';
import LeadStatusBadge from '@/components/leads/LeadStatusBadge.vue';
import PageFrame from '@/components/PageFrame.vue';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { LOST_REASON_LABELS } from '@/constants/lostReason';
import { dashboard } from '@/routes';
import { edit as editLead, index } from '@/routes/leads';
import type { Lead, LeadCadence, RenderedMessageTemplate } from '@/types';

const props = defineProps<{
    lead: Lead;
    cadence: LeadCadence;
    isOptedOut: boolean;
    messageTemplates: RenderedMessageTemplate[];
}>();

defineOptions({
    layout: { panels: true },
});

const breadcrumbs = computed(() => [
    { title: 'Dashboard', href: dashboard() },
    { title: 'Leads', href: index() },
    { title: props.lead.company_name, href: '' },
]);

const location = computed(() => {
    if (props.lead.city && props.lead.state) {
        return `${props.lead.city} - ${props.lead.state}`;
    }

    return props.lead.city ?? props.lead.state ?? null;
});

const subtitle = computed(() =>
    [props.lead.category, location.value].filter(Boolean).join(' em '),
);

const links = computed(() =>
    [
        { label: 'Site', href: props.lead.website },
        { label: 'Instagram', href: props.lead.instagram },
        { label: 'Facebook', href: props.lead.facebook },
    ].filter((link) => link.href),
);

const { formatPhoneDisplay } = usePhoneMask();

const cardClass = 'flex flex-col gap-3 rounded-lg border bg-card p-5';
const cardTitleClass = 'text-lg leading-6 font-[650] tracking-tight';
</script>

<template>
    <Head :title="lead.company_name" />

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-6xl">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex min-w-0 flex-col gap-1">
                <div class="flex flex-wrap items-center gap-3">
                    <h1
                        class="text-2xl leading-[30px] font-[650] tracking-tight break-words"
                    >
                        {{ lead.company_name }}
                    </h1>
                    <LeadStatusBadge :status="lead.status" />
                </div>
                <p v-if="subtitle" class="text-sm text-muted-foreground">
                    {{ subtitle }}
                </p>
                <p
                    v-if="lead.lost_reason"
                    class="text-sm text-muted-foreground"
                >
                    Motivo: {{ LOST_REASON_LABELS[lead.lost_reason] }}
                </p>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <LeadMessageTemplateSelector
                    :whatsapp-phone="lead.whatsapp_phone"
                    :message-templates="messageTemplates"
                />
                <IconButton as-child label="Editar" variant="outline">
                    <Link :href="editLead(lead.id)">
                        <Pencil />
                    </Link>
                </IconButton>
                <LeadDeleteDialog :lead="lead" />
            </div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-[1.7fr_1fr]">
            <div class="flex min-w-0 flex-col gap-4">
                <LeadCadencePanel :lead-id="lead.id" :cadence="cadence" />

                <section v-if="lead.summary" :class="cardClass">
                    <h2 :class="cardTitleClass">Resumo</h2>
                    <p class="text-sm whitespace-pre-line">
                        {{ lead.summary }}
                    </p>
                </section>

                <section :class="cardClass">
                    <h2 :class="cardTitleClass">Notas</h2>
                    <LeadNotesForm :lead="lead" />
                </section>
            </div>

            <div class="flex min-w-0 flex-col gap-4">
                <section :class="cardClass">
                    <h3 :class="cardTitleClass">Contato</h3>
                    <dl class="flex flex-col">
                        <KeyValueRow
                            label="Telefone"
                            :value="
                                lead.phone
                                    ? formatPhoneDisplay(lead.phone)
                                    : null
                            "
                        />
                        <KeyValueRow label="E-mail" :value="lead.email" />
                        <KeyValueRow label="Local" :value="location" />
                        <KeyValueRow
                            v-for="link in links"
                            :key="link.label"
                            :label="link.label"
                        >
                            <a
                                :href="link.href!"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="break-all text-action-text underline-offset-4 hover:underline"
                            >
                                {{ link.href }}
                            </a>
                        </KeyValueRow>
                    </dl>
                </section>

                <section :class="cardClass">
                    <h3 :class="cardTitleClass">Presença digital</h3>
                    <dl class="flex flex-col">
                        <KeyValueRow
                            label="Site"
                            :value="lead.has_website ? 'Sim' : 'Não'"
                        />
                        <KeyValueRow
                            label="Instagram"
                            :value="lead.has_instagram ? 'Sim' : 'Não'"
                        />
                        <KeyValueRow label="Score" :value="lead.score" />
                        <KeyValueRow v-if="lead.rating" label="Google">
                            {{ lead.rating }}
                            <span
                                v-if="lead.reviews_count"
                                class="font-normal text-muted-foreground"
                                >({{ lead.reviews_count }} avaliações)</span
                            >
                        </KeyValueRow>
                    </dl>
                </section>

                <LeadOptOutPanel
                    v-if="lead.whatsapp_phone"
                    :lead-id="lead.id"
                    :is-opted-out="isOptedOut"
                />
            </div>
        </div>
    </PageFrame>
</template>
