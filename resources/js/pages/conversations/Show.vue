<script setup lang="ts">
import { Head, usePoll } from '@inertiajs/vue3';
import { onMounted, useTemplateRef, watch } from 'vue';
import ConversationAgentWait from '@/components/conversations/ConversationAgentWait.vue';
import ConversationAttentionAlert from '@/components/conversations/ConversationAttentionAlert.vue';
import ConversationGreetingToggle from '@/components/conversations/ConversationGreetingToggle.vue';
import ConversationLeadPanel from '@/components/conversations/ConversationLeadPanel.vue';
import ConversationMessageBubble from '@/components/conversations/ConversationMessageBubble.vue';
import ConversationReplyForm from '@/components/conversations/ConversationReplyForm.vue';
import ConversationResponseModeSelect from '@/components/conversations/ConversationResponseModeSelect.vue';
import ConversationSuggestion from '@/components/conversations/ConversationSuggestion.vue';
import Heading from '@/components/Heading.vue';
import LeadOptOutPanel from '@/components/leads/LeadOptOutPanel.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { dashboard } from '@/routes';
import { index } from '@/routes/conversations';
import type {
    AgentWait,
    ConversationDetail,
    ConversationResponseMode,
    Message,
    Suggestion,
} from '@/types';

const props = defineProps<{
    agentWait: AgentWait | null;
    conversation: ConversationDetail;
    messages: Message[];
    suggestion: Suggestion | null;
    isOptedOut: boolean;
    responseMode: ConversationResponseMode;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: dashboard() },
            { title: 'Conversas', href: index() },
            { title: 'Conversa', href: '' },
        ],
    },
});

const { conversationTitle, formatPhoneDisplay } = useConversationDisplay();

usePoll(5000, {
    only: [
        'agentWait',
        'conversation',
        'messages',
        'suggestion',
        'isOptedOut',
        'responseMode',
    ],
});

const history = useTemplateRef<HTMLDivElement>('history');

function scrollToLatest() {
    history.value?.scrollTo({ top: history.value.scrollHeight });
}

onMounted(scrollToLatest);

watch(() => props.messages.length, scrollToLatest, { flush: 'post' });
</script>

<template>
    <Head :title="conversationTitle(props.conversation)" />

    <div class="flex flex-col gap-6 p-6">
        <Heading
            :title="conversationTitle(props.conversation)"
            :description="formatPhoneDisplay(props.conversation.phone)"
        />

        <ConversationAttentionAlert
            v-if="props.conversation.attention_request"
            :conversation-id="props.conversation.id"
            :attention-request="props.conversation.attention_request"
        />

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="flex flex-col gap-3">
                <div
                    ref="history"
                    class="flex max-h-[65vh] flex-col gap-3 overflow-y-auto rounded-xl border border-border p-4"
                >
                    <ConversationMessageBubble
                        v-for="message in props.messages"
                        :key="message.id"
                        :message="message"
                    >
                        <!-- Only a Lead has a Cadence for a greeting to spare. -->
                        <ConversationGreetingToggle
                            v-if="
                                props.conversation.lead &&
                                message.direction === 'inbound'
                            "
                            :conversation-id="props.conversation.id"
                            :message="message"
                        />
                    </ConversationMessageBubble>
                </div>

                <ConversationAgentWait
                    v-if="props.agentWait"
                    :wait="props.agentWait"
                />

                <ConversationSuggestion
                    v-if="props.suggestion"
                    :key="props.suggestion.id"
                    :suggestion="props.suggestion"
                />

                <ConversationReplyForm
                    :key="props.conversation.id"
                    :conversation-id="props.conversation.id"
                />
            </div>

            <div class="flex flex-col gap-6">
                <ConversationResponseModeSelect
                    :key="props.conversation.id"
                    :conversation="props.conversation"
                    :response-mode="props.responseMode"
                />

                <ConversationLeadPanel :conversation="props.conversation" />

                <LeadOptOutPanel
                    v-if="props.conversation.lead?.whatsapp_phone"
                    :lead-id="props.conversation.lead.id"
                    :is-opted-out="props.isOptedOut"
                />
            </div>
        </div>
    </div>
</template>
