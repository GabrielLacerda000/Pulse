<script setup lang="ts">
import { Head, InfiniteScroll, usePoll } from '@inertiajs/vue3';
import { Bot, UserRound } from '@lucide/vue';
import { computed, ref, useTemplateRef, watch } from 'vue';
import ConversationAgentWait from '@/components/conversations/ConversationAgentWait.vue';
import ConversationAttentionAlert from '@/components/conversations/ConversationAttentionAlert.vue';
import ConversationAvatar from '@/components/conversations/ConversationAvatar.vue';
import ConversationGreetingToggle from '@/components/conversations/ConversationGreetingToggle.vue';
import ConversationLeadPanel from '@/components/conversations/ConversationLeadPanel.vue';
import ConversationMessageBubble from '@/components/conversations/ConversationMessageBubble.vue';
import ConversationReplyForm from '@/components/conversations/ConversationReplyForm.vue';
import ConversationResponseModeSelect from '@/components/conversations/ConversationResponseModeSelect.vue';
import ConversationSidePanel from '@/components/conversations/ConversationSidePanel.vue';
import ConversationSuggestion from '@/components/conversations/ConversationSuggestion.vue';
import LeadOptOutPanel from '@/components/leads/LeadOptOutPanel.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { useMessageHistory } from '@/composables/useMessageHistory';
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
    /** The latest page, newest first; older ones arrive on scrolling up. */
    messages: { data: Message[] };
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

const { conversationTitle, formatDayHeading, formatPhoneDisplay } =
    useConversationDisplay();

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

const { messages, patchMessage } = useMessageHistory(() => props.messages.data);

/** Messages in order, each flagged when it opens a new day. */
const timeline = computed(() =>
    messages.value.map((message, position) => {
        const previous = messages.value[position - 1];
        const startsDay =
            !previous ||
            new Date(previous.sent_at).toDateString() !==
                new Date(message.sent_at).toDateString();

        return {
            message,
            dayHeading: startsDay ? formatDayHeading(message.sent_at) : null,
        };
    }),
);

const isScrolling = ref(false);
let hideScrollbarTimer: ReturnType<typeof setTimeout> | undefined;

/** The scrollbar only shows while the history is being scrolled. */
function showScrollbar() {
    isScrolling.value = true;
    clearTimeout(hideScrollbarTimer);
    hideScrollbarTimer = setTimeout(() => (isScrolling.value = false), 800);
}

const history = useTemplateRef<HTMLDivElement>('history');

function scrollToLatest() {
    history.value?.scrollTo({ top: history.value.scrollHeight });
}

// Only a new message moves the view: loading older ones must not.
watch(() => messages.value.at(-1)?.id, scrollToLatest, { flush: 'post' });
</script>

<template>
    <Head :title="conversationTitle(props.conversation)" />

    <div class="p-4">
        <div
            class="mx-auto flex h-[calc(100svh-7rem)] min-h-96 max-w-4xl flex-col overflow-hidden rounded-xl border border-border"
        >
            <header
                class="flex items-center gap-3 border-b border-border px-4 py-3"
            >
                <ConversationAvatar />
                <div class="min-w-0 flex-1">
                    <h1 class="truncate font-semibold text-foreground">
                        {{ conversationTitle(props.conversation) }}
                    </h1>
                    <p class="truncate text-xs text-muted-foreground">
                        {{ formatPhoneDisplay(props.conversation.phone) }}
                    </p>
                </div>

                <ConversationSidePanel
                    title="Quem responde"
                    description="Escolha se o agente ou você responde esta conversa."
                    :icon="Bot"
                >
                    <ConversationResponseModeSelect
                        :key="props.conversation.id"
                        :conversation="props.conversation"
                        :response-mode="props.responseMode"
                    />
                </ConversationSidePanel>

                <ConversationSidePanel
                    title="Contato"
                    description="Dados do contato e preferências de mensagem."
                    :icon="UserRound"
                >
                    <ConversationLeadPanel :conversation="props.conversation" />

                    <LeadOptOutPanel
                        v-if="props.conversation.lead?.whatsapp_phone"
                        :lead-id="props.conversation.lead.id"
                        :is-opted-out="props.isOptedOut"
                    />
                </ConversationSidePanel>
            </header>

            <ConversationAttentionAlert
                v-if="props.conversation.attention_request"
                class="m-3 w-auto"
                :conversation-id="props.conversation.id"
                :attention-request="props.conversation.attention_request"
            />

            <div
                ref="history"
                class="scrollbar-subtle flex-1 overflow-y-auto bg-muted/30 p-4"
                :class="{ 'is-scrolling': isScrolling }"
                @scroll.passive="showScrollbar"
            >
                <InfiniteScroll
                    :key="props.conversation.id"
                    data="messages"
                    class="flex flex-col gap-2"
                    reverse
                    only-next
                    preserve-url
                >
                    <template #loading>
                        <p
                            class="py-2 text-center text-xs text-muted-foreground"
                        >
                            Carregando mensagens anteriores…
                        </p>
                    </template>

                    <!--
                        One element per message: InfiniteScroll anchors the scroll
                        on it, and a day heading comes and goes as older ones load.
                    -->
                    <div
                        v-for="{ message, dayHeading } in timeline"
                        :key="message.id"
                        class="flex flex-col gap-2"
                    >
                        <p
                            v-if="dayHeading"
                            class="mx-auto my-2 rounded-full bg-background px-3 py-1 text-xs text-muted-foreground capitalize shadow-xs"
                        >
                            {{ dayHeading }}
                        </p>
                        <ConversationMessageBubble :message="message">
                            <!-- Only a Lead has a Cadence for a greeting to spare. -->
                            <ConversationGreetingToggle
                                v-if="
                                    props.conversation.lead &&
                                    message.direction === 'inbound'
                                "
                                :conversation-id="props.conversation.id"
                                :message="message"
                                @toggled="
                                    patchMessage(message.id, {
                                        is_automated_greeting: $event,
                                    })
                                "
                            />
                        </ConversationMessageBubble>
                    </div>
                </InfiniteScroll>
            </div>

            <div class="flex flex-col gap-3 border-t border-border p-3">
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
        </div>
    </div>
</template>
