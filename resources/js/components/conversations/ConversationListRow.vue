<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ConversationAvatar from '@/components/conversations/ConversationAvatar.vue';
import { useConversationDisplay } from '@/composables/useConversationDisplay';
import { show } from '@/routes/conversations';
import type { Conversation } from '@/types';

withDefaults(
    defineProps<{
        conversation: Conversation;
        time: string | null;
        /** The Conversation open beside the list. */
        active?: boolean;
        query?: Record<string, number>;
    }>(),
    { active: false, query: () => ({}) },
);

const { conversationTitle, formatListTime } = useConversationDisplay();
</script>

<template>
    <Link
        :href="show(conversation.id, { query })"
        class="flex items-start gap-2.5 px-3 py-2.5 text-sm transition-colors"
        :class="active ? 'bg-accent' : 'hover:bg-muted'"
        :aria-current="active ? 'page' : undefined"
    >
        <ConversationAvatar :name="conversation.lead?.company_name" size="sm" />
        <div class="min-w-0 flex-1">
            <div class="flex items-baseline justify-between gap-3">
                <p class="truncate font-semibold text-foreground">
                    {{ conversationTitle(conversation) }}
                </p>
                <span class="shrink-0 text-[13px] text-muted-foreground">
                    {{ formatListTime(time) }}
                </span>
            </div>
            <slot />
        </div>
    </Link>
</template>
