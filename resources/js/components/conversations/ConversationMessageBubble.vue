<script setup lang="ts">
import { computed } from 'vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { useUnconfirmedState } from '@/composables/useUnconfirmedState';
import { MESSAGE_AUTHOR_LABELS } from '@/constants/messageAuthor';
import { PULSE_WPP_ERROR_CODE_LABELS } from '@/constants/pulseWppErrorCode';
import type { Message } from '@/types';

const props = defineProps<{
    message: Message;
}>();

const { formatBubbleTime } = useConversationDisplay();

const isOutbound = computed(() => props.message.direction === 'outbound');

/** Messages the person typed get the dark bubble; automated ones, the Agent's. */
const isFromUser = computed(
    () => isOutbound.value && props.message.author === 'user',
);

const bubbleClass = computed(() => {
    if (!isOutbound.value) {
        return 'rounded-bl-[4px] bg-surface-sunken text-text';
    }

    return isFromUser.value
        ? 'rounded-br-[4px] bg-bubble-user text-on-bubble-user'
        : 'rounded-br-[4px] bg-bubble-agent text-text';
});

const metaClass = computed(() =>
    isFromUser.value ? 'text-on-bubble-user/80' : 'text-text-muted',
);

/** Inbound messages have no author: they are the contact's. */
const authorLabel = computed(() =>
    props.message.author ? MESSAGE_AUTHOR_LABELS[props.message.author] : null,
);

const unconfirmedState = useUnconfirmedState(() => props.message);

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
            class="max-w-[74%] rounded-lg px-3 py-2 text-[15px] leading-[22px]"
            :class="[
                bubbleClass,
                failureNotice ? 'ring-1 ring-destructive' : '',
            ]"
        >
            <p v-if="authorLabel" class="text-[13px] leading-[18px] font-bold">
                {{ authorLabel }}
            </p>
            <p
                v-if="props.message.media_label"
                class="italic"
                :class="metaClass"
            >
                {{ props.message.media_label }}
            </p>
            <p
                v-if="props.message.content"
                class="break-words whitespace-pre-wrap"
            >
                {{ props.message.content }}
            </p>
            <p
                v-if="failureNotice"
                class="mt-1 rounded-sm bg-danger-soft px-1.5 text-right text-xs font-medium text-danger"
            >
                {{ failureNotice }}
            </p>
            <p
                v-if="unconfirmedState === 'sending'"
                class="mt-1 text-right text-xs font-medium"
                :class="metaClass"
                role="status"
            >
                Enviando…
            </p>
            <p
                v-else-if="unconfirmedState === 'unconfirmed'"
                class="mt-1 rounded-sm bg-attention-soft px-1.5 text-xs font-medium text-attention"
                role="status"
            >
                Pode ter sido entregue. Confira no WhatsApp antes de reenviar.
            </p>
            <p class="mt-1 text-right text-xs" :class="metaClass">
                {{ formatBubbleTime(props.message.sent_at) }}
            </p>
            <slot />
        </div>
    </div>
</template>
