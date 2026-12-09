<script setup lang="ts">
import { computed } from 'vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { MESSAGE_AUTHOR_LABELS } from '@/constants/messageAuthor';
import { PULSE_WPP_ERROR_CODE_LABELS } from '@/constants/pulseWppErrorCode';
import type { Message } from '@/types';

const props = defineProps<{
    message: Message;
}>();

const { formatBubbleTime } = useConversationDisplay();

const isOutbound = computed(() => props.message.direction === 'outbound');

const footer = computed(() => {
    const time = formatBubbleTime(props.message.sent_at);

    return props.message.author
        ? `${MESSAGE_AUTHOR_LABELS[props.message.author]} · ${time}`
        : time;
});

const failureNotice = computed(() => {
    if (props.message.status !== 'failed') {
        return null;
    }

    return props.message.error_code
        ? `Falha no envio: ${PULSE_WPP_ERROR_CODE_LABELS[props.message.error_code]}`
        : 'Falha no envio';
});
</script>

<template>
    <div class="flex" :class="isOutbound ? 'justify-end' : 'justify-start'">
        <div
            class="max-w-[80%] rounded-2xl px-3.5 py-2 text-sm shadow-xs"
            :class="[
                isOutbound
                    ? 'rounded-br-sm bg-primary/15'
                    : 'rounded-bl-sm bg-muted',
                failureNotice ? 'ring-1 ring-destructive' : '',
            ]"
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
            <p
                v-if="failureNotice"
                class="mt-1 text-right text-xs font-medium text-destructive"
            >
                {{ failureNotice }}
            </p>
            <p class="mt-1 text-right text-[11px] text-muted-foreground">
                {{ footer }}
            </p>
            <slot />
        </div>
    </div>
</template>
