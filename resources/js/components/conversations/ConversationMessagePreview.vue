<script setup lang="ts">
import { useUnconfirmedState } from '@/composables/useUnconfirmedState';
import { MESSAGE_AUTHOR_LABELS } from '@/constants/messageAuthor';
import type { Message } from '@/types';

const props = defineProps<{
    message: Message | null;
}>();

const unconfirmedState = useUnconfirmedState(() => props.message);
</script>

<template>
    <p class="truncate text-muted-foreground">
        <span
            v-if="message?.status === 'failed'"
            class="font-medium text-destructive"
        >
            Falha no envio ·
        </span>
        <span v-if="unconfirmedState === 'sending'" class="font-medium">
            Enviando… ·
        </span>
        <span
            v-else-if="unconfirmedState === 'unconfirmed'"
            class="font-medium text-attention"
        >
            Envio não confirmado ·
        </span>
        <!-- Inbound messages have no author: they are the contact's. -->
        <span v-if="message?.author">
            {{ MESSAGE_AUTHOR_LABELS[message.author] }}:
        </span>
        {{ message?.media_label ?? message?.content }}
    </p>
</template>
