<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { onMounted, useTemplateRef, watch } from 'vue';
import ConversationMessageBubble from '@/components/conversations/ConversationMessageBubble.vue';
import ConversationReplyForm from '@/components/conversations/ConversationReplyForm.vue';
import Heading from '@/components/Heading.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { dashboard } from '@/routes';
import { index } from '@/routes/conversations';
import { show as showLead } from '@/routes/leads';
import type { Conversation, Message } from '@/types';

const props = defineProps<{
    conversation: Conversation;
    messages: Message[];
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

usePoll(5000, { only: ['conversation', 'messages'] });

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
        <div class="flex items-center justify-between gap-4">
            <Heading
                :title="conversationTitle(props.conversation)"
                :description="formatPhoneDisplay(props.conversation.phone)"
            />
            <Link
                v-if="props.conversation.lead"
                :href="showLead(props.conversation.lead.id)"
                class="text-sm text-info hover:underline"
            >
                Ver lead
            </Link>
        </div>

        <div
            ref="history"
            class="flex max-h-[65vh] flex-col gap-3 overflow-y-auto rounded-xl border border-border p-4"
        >
            <ConversationMessageBubble
                v-for="message in props.messages"
                :key="message.id"
                :message="message"
            />
        </div>

        <ConversationReplyForm
            :key="props.conversation.id"
            :conversation-id="props.conversation.id"
        />
    </div>
</template>
