<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import CloseCadenceDialog from '@/components/cadence/CloseCadenceDialog.vue';
import ConversationAvatar from '@/components/conversations/ConversationAvatar.vue';
import LeadNotesForm from '@/components/leads/LeadNotesForm.vue';
import LeadStatusBadge from '@/components/leads/LeadStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useCadenceClosingConfirmation } from '@/composables/useCadenceClosingConfirmation';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { LEAD_STATUS_LABELS, LEAD_STATUS_ORDER } from '@/constants/leadStatus';
import { create as createLead } from '@/routes/conversations/lead';
import { show as showLead } from '@/routes/leads';
import { update as updateStatus } from '@/routes/leads/status';
import type { ConversationDetail, LeadStatus } from '@/types';

const props = defineProps<{
    conversation: ConversationDetail;
}>();

const { formatPhoneDisplay } = usePhoneMask();

const details = computed(() => {
    const lead = props.conversation.lead;

    if (!lead) {
        return [];
    }

    return [
        { label: 'Telefone', value: formatPhoneDisplay(lead.phone) },
        {
            label: 'Cidade',
            value: [lead.city, lead.state].filter(Boolean).join(', '),
        },
        { label: 'Categoria', value: lead.category },
        { label: 'E-mail', value: lead.email },
        { label: 'Site', value: lead.website },
        { label: 'Instagram', value: lead.instagram },
    ].filter((detail) => detail.value);
});

const { pendingMove, requestMove, confirmMove, cancelMove } =
    useCadenceClosingConfirmation({
        apply: (leadId, status) =>
            router.patch(
                updateStatus(leadId).url,
                { status },
                { preserveScroll: true, preserveState: true },
            ),
    });

function changeStatus(value: unknown) {
    if (props.conversation.lead) {
        requestMove(props.conversation.lead, value as LeadStatus);
    }
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <template v-if="props.conversation.lead">
            <div class="flex flex-col items-center gap-2 text-center">
                <ConversationAvatar
                    :name="props.conversation.lead.company_name"
                    size="lg"
                />
                <h2 class="text-h2 break-words text-foreground">
                    {{ props.conversation.lead.company_name }}
                </h2>
                <LeadStatusBadge :status="props.conversation.lead.status" />
                <Link
                    :href="showLead(props.conversation.lead.id)"
                    class="text-sm font-semibold text-action-text hover:underline"
                >
                    Ver contato
                </Link>
            </div>

            <dl class="flex flex-col gap-3 text-sm">
                <div
                    v-for="detail in details"
                    :key="detail.label"
                    class="flex items-baseline justify-between gap-4"
                >
                    <dt class="shrink-0 text-muted-foreground">
                        {{ detail.label }}
                    </dt>
                    <dd
                        class="min-w-0 text-right font-semibold break-words text-foreground"
                    >
                        {{ detail.value }}
                    </dd>
                </div>
            </dl>

            <div class="flex flex-col gap-1">
                <Label for="lead_status" class="text-muted-foreground">
                    Etapa
                </Label>
                <Select
                    :model-value="props.conversation.lead.status"
                    @update:model-value="changeStatus"
                >
                    <SelectTrigger id="lead_status" class="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="status in LEAD_STATUS_ORDER"
                            :key="status"
                            :value="status"
                        >
                            {{ LEAD_STATUS_LABELS[status] }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <CloseCadenceDialog
                    :move="pendingMove"
                    @confirm="confirmMove"
                    @cancel="cancelMove"
                />
            </div>

            <div class="flex flex-col gap-1">
                <Label for="notes" class="text-muted-foreground">
                    Anotações
                </Label>
                <LeadNotesForm
                    :key="props.conversation.lead.id"
                    :lead="props.conversation.lead"
                />
            </div>
        </template>

        <template v-else>
            <div class="flex flex-col items-center gap-2 text-center">
                <ConversationAvatar size="lg" />
                <h2 class="text-h3 text-foreground">
                    {{ formatPhoneDisplay(props.conversation.phone) }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    Este número ainda não é um contato.
                </p>
            </div>
            <Button as-child>
                <Link :href="createLead(props.conversation.id)">
                    Criar contato
                </Link>
            </Button>
        </template>
    </div>
</template>
