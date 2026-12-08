<script setup lang="ts">
import { MESSAGE_AUTHOR_LABELS } from '@/constants/messageAuthor';
import type { Message } from '@/types';

defineProps<{
    message: Message | null;
}>();
</script>

<template>
    <p class="truncate text-muted-foreground">
        <span
            v-if="message?.status === 'failed'"
            class="font-medium text-destructive"
        >
            Falha no envio ·
        </span>
        <!-- Inbound messages have no author: they are the contact's. -->
        <span v-if="message?.author">
            {{ MESSAGE_AUTHOR_LABELS[message.author] }}:
        </span>
        {{ message?.media_label ?? message?.content }}
    </p>
</template>
