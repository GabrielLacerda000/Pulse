<script setup lang="ts">
import { Head, InfiniteScroll, Link, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, PanelRight } from '@lucide/vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import ConversationAgentWait from '@/components/conversations/ConversationAgentWait.vue';
import ConversationAttentionAlert from '@/components/conversations/ConversationAttentionAlert.vue';
import ConversationAvatar from '@/components/conversations/ConversationAvatar.vue';
import ConversationDetails from '@/components/conversations/ConversationDetails.vue';
import ConversationGreetingToggle from '@/components/conversations/ConversationGreetingToggle.vue';
import ConversationLeadPanel from '@/components/conversations/ConversationLeadPanel.vue';
import ConversationListPanel from '@/components/conversations/ConversationListPanel.vue';
import ConversationMessageBubble from '@/components/conversations/ConversationMessageBubble.vue';
import ConversationReplyForm from '@/components/conversations/ConversationReplyForm.vue';
import ConversationResponseModeSelect from '@/components/conversations/ConversationResponseModeSelect.vue';
import ConversationSidePanel from '@/components/conversations/ConversationSidePanel.vue';
import ConversationSuggestion from '@/components/conversations/ConversationSuggestion.vue';
import LeadOptOutPanel from '@/components/leads/LeadOptOutPanel.vue';
import LeadStatusBadge from '@/components/leads/LeadStatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { useMessageHistory } from '@/composables/useMessageHistory';
import { index } from '@/routes/conversations';
import type {
    AgentWait,
    ConversationDetail,
    ConversationListItem,
    ConversationResponseMode,
    Message,
    Paginated,
    Suggestion,
} from '@/types';

const props = defineProps<{
    agentWait: AgentWait | null;
    conversation: ConversationDetail;
    conversations: Paginated<ConversationListItem>;
    filters: { attention: boolean; unread: boolean };
    unreadCount: number;
    /** The latest page, newest first; older ones arrive on scrolling up. */
    messages: { data: Message[] };
    suggestion: Suggestion | null;
    isOptedOut: boolean;
    responseMode: ConversationResponseMode;
}>();

defineOptions({
    layout: { panels: true },
});

/** Wide enough for the details to sit beside the messages. */
const hasDetailsColumn = useMediaQuery('(min-width: 1200px)');

const { conversationTitle, formatDayHeading, formatPhoneDisplay } =
    useConversationDisplay();

usePoll(5000, () => ({
    only: [
        'agentWait',
        'conversation',
        'conversations',
        'unreadCount',
        'messages',
        'suggestion',
        'isOptedOut',
        'responseMode',
    ],
    // So that a poll in a background tab does not mark the messages as read.
    headers: { 'X-Tab-Hidden': document.hidden ? '1' : '0' },
}));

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

/** How far from the end still counts as following the Conversation. */
const NEAR_END_PX = 100;

/**
 * Updated on scrolling only, so a panel that shrinks the history, such as a
 * suggestion, does not count as the User moving away from the end.
 */
let isNearEnd = true;

function handleScroll() {
    const element = history.value!;

    isNearEnd =
        element.scrollHeight - element.scrollTop - element.clientHeight <=
        NEAR_END_PX;
    showScrollbar();
}

function scrollToLatest() {
    history.value?.scrollTo({ top: history.value.scrollHeight });
}

// Only a new message moves the view, and only when the User was following the
// end or wrote it: loading older ones, or reading them, must not.
watch(
    () => messages.value.at(-1)?.id,
    async (_, previousId) => {
        // One update can bring theirs after the User's own.
        const previousAt = messages.value.findIndex(
            (message) => message.id === previousId,
        );
        const added = messages.value.slice(
            previousAt === -1 ? -1 : previousAt + 1,
        );

        if (isNearEnd || added.some((message) => message.author === 'user')) {
            await nextTick();
            scrollToLatest();
        }
    },
);
</script>

<template>
    <Head :title="conversationTitle(props.conversation)" />

    <div class="flex min-h-0 flex-1 gap-2">
        <!-- Below 900px one column shows at a time: here, the messages. -->
        <ConversationListPanel
            class="hidden w-[330px] shrink-0 min-[900px]:flex"
            :conversations="props.conversations"
            :filters="props.filters"
            :unread-count="props.unreadCount"
            :active-id="props.conversation.id"
        />

        <section
            class="flex min-w-0 flex-1 flex-col overflow-hidden rounded-lg border border-border bg-card"
        >
            <header
                class="flex min-h-[57px] items-center gap-2.5 border-b border-border px-4 py-2"
            >
                <Button
                    as-child
                    variant="ghost"
                    size="icon"
                    class="-ml-2 min-[900px]:hidden"
                >
                    <Link :href="index()" aria-label="Voltar para conversas">
                        <ArrowLeft />
                    </Link>
                </Button>
                <ConversationAvatar
                    :name="props.conversation.lead?.company_name"
                    size="sm"
                />
                <div class="min-w-0 flex-1">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <h2 class="truncate font-semibold text-foreground">
                            {{ conversationTitle(props.conversation) }}
                        </h2>
                        <LeadStatusBadge
                            v-if="props.conversation.lead"
                            :status="props.conversation.lead.status"
                        />
                    </div>
                    <p
                        v-if="props.conversation.lead"
                        class="truncate text-[13px] leading-[18px] text-muted-foreground"
                    >
                        {{ formatPhoneDisplay(props.conversation.phone) }}
                    </p>
                </div>

                <ConversationSidePanel
                    v-if="!hasDetailsColumn"
                    title="Contato"
                    description="Dados do contato e preferências de mensagem."
                    :icon="PanelRight"
                >
                    <div
                        class="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-4"
                    >
                        <ConversationLeadPanel
                            :conversation="props.conversation"
                        />
                        <LeadOptOutPanel
                            v-if="props.conversation.lead?.whatsapp_phone"
                            :lead-id="props.conversation.lead.id"
                            :is-opted-out="props.isOptedOut"
                            variant="footer"
                        />
                    </div>
                </ConversationSidePanel>
            </header>

            <ConversationAttentionAlert
                v-if="props.conversation.attention_request"
                class="m-3 w-auto"
                :conversation-id="props.conversation.id"
                :attention-request="props.conversation.attention_request"
                :has-lead="props.conversation.lead !== null"
                :is-opted-out="props.isOptedOut"
            />

            <div
                ref="history"
                class="scrollbar-subtle min-h-0 flex-1 overflow-y-auto p-4"
                :class="{ 'is-scrolling': isScrolling }"
                @scroll.passive="handleScroll"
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
                            class="mx-auto my-2 text-[13px] font-medium text-muted-foreground first-letter:uppercase"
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

            <div class="flex flex-col gap-3 p-3">
                <ConversationAgentWait
                    v-if="props.agentWait"
                    :wait="props.agentWait"
                />

                <!-- Never hidden: without the column, it sits by the composer. -->
                <ConversationSuggestion
                    v-if="props.suggestion && !hasDetailsColumn"
                    :key="props.suggestion.id"
                    :suggestion="props.suggestion"
                    @send="scrollToLatest"
                />

                <div
                    class="flex flex-col gap-2.5 rounded-lg border border-input px-3 py-2.5"
                >
                    <ConversationResponseModeSelect
                        :key="props.conversation.id"
                        :conversation="props.conversation"
                        :response-mode="props.responseMode"
                    />
                    <ConversationReplyForm
                        :key="props.conversation.id"
                        :conversation-id="props.conversation.id"
                    />
                </div>
            </div>
        </section>

        <aside
            v-if="hasDetailsColumn"
            class="flex w-[336px] shrink-0 flex-col overflow-hidden rounded-lg border border-border bg-card"
            aria-label="Detalhes da conversa"
        >
            <ConversationDetails :key="props.conversation.id">
                <template #agent>
                    <ConversationSuggestion
                        v-if="props.suggestion"
                        :key="props.suggestion.id"
                        :suggestion="props.suggestion"
                        @send="scrollToLatest"
                    />
                    <p v-else class="text-sm text-muted-foreground">
                        Nenhuma resposta sugerida agora. Quando o Agente
                        preparar uma, ela aparece aqui para você aprovar.
                    </p>
                </template>
                <template #contact>
                    <ConversationLeadPanel :conversation="props.conversation" />
                    <LeadOptOutPanel
                        v-if="props.conversation.lead?.whatsapp_phone"
                        :lead-id="props.conversation.lead.id"
                        :is-opted-out="props.isOptedOut"
                        variant="footer"
                    />
                </template>
            </ConversationDetails>
        </aside>
    </div>
</template>
