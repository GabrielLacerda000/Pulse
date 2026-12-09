<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import LeadStatusBadge from '@/components/leads/LeadStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { usePhoneMask } from '@/composables/usePhoneMask';
import { create as createLead } from '@/routes/conversations/lead';
import { show as showLead } from '@/routes/leads';
import type { ConversationDetail } from '@/types';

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
        { label: 'Categoria', value: lead.category },
        { label: 'Telefone', value: formatPhoneDisplay(lead.phone) },
        { label: 'E-mail', value: lead.email },
        { label: 'Site', value: lead.website },
        { label: 'Instagram', value: lead.instagram },
        {
            label: 'Local',
            value: [lead.city, lead.state].filter(Boolean).join(' - '),
        },
        { label: 'Resumo', value: lead.summary },
        { label: 'Notas', value: lead.notes },
    ].filter((detail) => detail.value);
});
</script>

<template>
    <aside class="flex flex-col gap-4 rounded-xl border border-border p-4">
        <template v-if="props.conversation.lead">
            <div class="flex flex-col gap-2">
                <h2 class="font-semibold break-words text-foreground">
                    {{ props.conversation.lead.company_name }}
                </h2>
                <LeadStatusBadge :status="props.conversation.lead.status" />
            </div>

            <dl class="flex flex-col gap-3 text-sm">
                <div v-for="detail in details" :key="detail.label">
                    <dt class="text-muted-foreground">{{ detail.label }}</dt>
                    <dd class="break-words whitespace-pre-line text-foreground">
                        {{ detail.value }}
                    </dd>
                </div>
            </dl>

            <Link
                :href="showLead(props.conversation.lead.id)"
                class="text-sm text-info hover:underline"
            >
                Ver contato
            </Link>
        </template>

        <template v-else>
            <p class="text-sm text-muted-foreground">
                Este número ainda não é um contato.
            </p>
            <Button as-child class="rounded-full">
                <Link :href="createLead(props.conversation.id)">
                    Criar contato
                </Link>
            </Button>
        </template>
    </aside>
</template>
