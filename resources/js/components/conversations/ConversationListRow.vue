<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ConversationAvatar from '@/components/conversations/ConversationAvatar.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { show } from '@/routes/conversations';
import type { Conversation } from '@/types';

defineProps<{
    conversation: Conversation;
    time: string | null;
}>();

const { conversationTitle, formatListTime } = useConversationDisplay();
</script>

<template>
    <Link
        :href="show(conversation.id)"
        class="flex items-center gap-3 px-4 py-3 text-sm transition-colors hover:bg-muted"
    >
        <ConversationAvatar />
        <div class="min-w-0 flex-1">
            <div class="flex items-baseline justify-between gap-3">
                <p class="truncate font-medium text-foreground">
                    {{ conversationTitle(conversation) }}
                </p>
                <span class="shrink-0 text-xs text-muted-foreground">
                    {{ formatListTime(time) }}
                </span>
            </div>
            <slot />
        </div>
    </Link>
</template>
