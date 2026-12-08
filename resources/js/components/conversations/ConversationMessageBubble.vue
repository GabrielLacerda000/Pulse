<script setup lang="ts">
import { computed } from 'vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { MESSAGE_AUTHOR_LABELS } from '@/constants/messageAuthor';
import type { Message } from '@/types';

const props = defineProps<{
    message: Message;
}>();

const { formatMessageTime } = useConversationDisplay();

const isOutbound = computed(() => props.message.direction === 'outbound');

const footer = computed(() => {
    const time = formatMessageTime(props.message.sent_at);

    return props.message.author
        ? `${MESSAGE_AUTHOR_LABELS[props.message.author]} · ${time}`
        : time;
});
</script>

<template>
    <div class="flex" :class="isOutbound ? 'justify-end' : 'justify-start'">
        <div
            class="max-w-[80%] rounded-xl border border-border px-4 py-2 text-sm"
            :class="isOutbound ? 'bg-primary/15' : 'bg-muted'"
        >
            <p
                v-if="props.message.media_label"
                class="text-muted-foreground italic"
            >
                {{ props.message.media_label }}
            </p>
            <p
                v-if="props.message.content"
                class="break-words whitespace-pre-wrap text-foreground"
            >
                {{ props.message.content }}
            </p>
            <p class="mt-1 text-right text-xs text-muted-foreground">
                {{ footer }}
            </p>
        </div>
    </div>
</template>
