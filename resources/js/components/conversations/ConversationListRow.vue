<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { show } from '@/routes/conversations';
import type { Conversation } from '@/types';

defineProps<{
    conversation: Conversation;
    time: string | null;
}>();

const { conversationTitle, formatMessageTime } = useConversationDisplay();
</script>

<template>
    <Link
        :href="show(conversation.id)"
        class="flex items-center justify-between gap-4 px-4 py-3 text-sm hover:bg-muted"
    >
        <div class="min-w-0">
            <p class="truncate font-medium text-foreground">
                {{ conversationTitle(conversation) }}
            </p>
            <slot />
        </div>
        <span class="shrink-0 text-xs text-muted-foreground">
            {{ formatMessageTime(time) }}
        </span>
    </Link>
</template>
