<script setup lang="ts">
import type { FormComponentRef } from '@inertiajs/core';
import { Form, Head, Link } from '@inertiajs/vue3';
import { Send } from '@lucide/vue';
import { computed, ref, useTemplateRef } from 'vue';
import CampaignFormFields from '@/components/campaigns/CampaignFormFields.vue';
import CardFooterBar from '@/components/CardFooterBar.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FormCard from '@/components/FormCard.vue';
import KeyValueRow from '@/components/KeyValueRow.vue';
import PageFrame from '@/components/PageFrame.vue';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index, store } from '@/routes/campaigns';
import type { Lead, LeadFilterOptions, MessageTemplate } from '@/types';

const props = defineProps<{
    leads: Lead[];
    excludedLeadsCount: number;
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

const form = useTemplateRef<FormComponentRef & { $el: HTMLFormElement }>(
    'form',
);
const confirmOpen = ref(false);
/** Set only while the confirmed "Iniciar campanha" submit is in flight. */
const startNow = ref(false);
const summary = ref({ name: '', delayMin: 0, delayMax: 0 });

const contactsLabel = computed(
    () =>
        `${selectedLeadIds.value.length} ${selectedLeadIds.value.length === 1 ? 'contato' : 'contatos'}`,
);

const durationLabel = computed(() => {
    const seconds =
        (selectedLeadIds.value.length - 1) *
        ((summary.value.delayMin + summary.value.delayMax) / 2);
    const minutes = Math.max(1, Math.round(seconds / 60));
    const hours = Math.floor(minutes / 60);

    if (hours === 0) {
        return `cerca de ${minutes} min`;
    }

    return `cerca de ${hours}h ${minutes % 60}min`;
});

function askToStart() {
    const element = form.value!.$el;

    if (!element.reportValidity()) {
        return;
    }

    const data = new FormData(element);
    summary.value = {
        name: String(data.get('name')),
        delayMin: Number(data.get('delay_min_seconds')),
        delayMax: Number(data.get('delay_max_seconds')),
    };
    confirmOpen.value = true;
}

function confirmStart() {
    startNow.value = true;
    confirmOpen.value = false;
    form.value!.submit();
}
</script>

<template>
    <Head title="Nova campanha" />

    <PageFrame :breadcrumbs="breadcrumbs" body-class="max-w-[944px]">
        <FormCard
            title="Nova campanha"
            description="Escolha quem recebe, a mensagem e quando enviar."
            :close-href="index()"
        >
            <Form
                ref="form"
                v-bind="store.form()"
                :transform="(data) => ({ ...data, start: startNow })"
                :on-finish="() => (startNow = false)"
                v-slot="{ errors, processing }"
            >
                <CampaignFormFields
                    v-model:selected-lead-ids="selectedLeadIds"
                    v-model:messages="messages"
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
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="submit"
                            variant="outline"
                            :disabled="
                                processing || selectedLeadIds.length === 0
                            "
                        >
                            Salvar rascunho
                        </Button>
                        <Button
                            type="button"
                            :disabled="
                                processing || selectedLeadIds.length === 0
                            "
                            @click="askToStart"
                        >
                            <Send class="size-4" />
                            Iniciar campanha
                        </Button>
                    </div>
                </CardFooterBar>
            </Form>
        </FormCard>

        <ConfirmDialog
            v-model:open="confirmOpen"
            title="Iniciar a campanha agora?"
            confirm-label="Iniciar campanha"
            cancel-label="Voltar"
            :destructive="false"
            @confirm="confirmStart"
        >
            <span class="font-semibold text-foreground">{{
                summary.name
            }}</span>
            vai enviar a mensagem para
            <span class="font-semibold text-foreground">{{
                contactsLabel
            }}</span
            >.
            <template #body>
                <dl class="border-t pt-1.5">
                    <KeyValueRow label="Começa" value="Agora" />
                    <KeyValueRow
                        label="Intervalo entre mensagens"
                        :value="`${summary.delayMin} a ${summary.delayMax} segundos`"
                    />
                    <KeyValueRow label="Duração" :value="durationLabel" />
                </dl>
                <p class="text-sm text-muted-foreground">
                    O envio é real e não pode ser desfeito.
                </p>
            </template>
        </ConfirmDialog>
    </PageFrame>
</template>
